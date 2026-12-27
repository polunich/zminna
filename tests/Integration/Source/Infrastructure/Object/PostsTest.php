<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Infrastructure\Object;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Source\Domain\Object\PostChange;
use Polunich\Zminna\Source\Infrastructure\Object\Posts;

final class PostsTest extends WordPressObjectsTestCase
{
    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function postsThatAVisitorSees(): iterable
    {
        yield 'a published post' => [[]];
        yield 'a published page' => [['post_type' => 'page']];
        yield 'a post with a password' => [['post_password' => 'secret']];
    }

    /**
     * @param array<string, mixed> $fields
     */
    #[Test]
    #[DataProvider('postsThatAVisitorSees')]
    public function seesAPostThatIsPubliclyViewable(array $fields): void
    {
        $post = self::post(self::factory()->post->create($fields));

        self::assertSame([$post->ID], self::publicIds(new Posts(), [$post]));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function postsThatAVisitorDoesNotSee(): iterable
    {
        yield 'a draft' => [['post_status' => 'draft']];
        yield 'a private post' => [['post_status' => 'private']];
        yield 'a scheduled post' => [
            [
                'post_status' => 'future',
                'post_date' => '2999-01-01 00:00:00',
            ],
        ];
        yield 'a post of a type that is not public' => [
            ['post_type' => 'zminna_note'],
        ];
    }

    /**
     * @param array<string, mixed> $fields
     */
    #[Test]
    #[DataProvider('postsThatAVisitorDoesNotSee')]
    public function seesNoPostThatIsNotPubliclyViewable(array $fields): void
    {
        register_post_type('zminna_note', ['public' => false]);
        $fields += ['post_status' => 'publish'];
        $post = self::post(self::factory()->post->create($fields));

        self::assertSame($fields['post_status'], $post->post_status);
        self::assertSame([], self::publicIds(new Posts(), [$post]));
    }

    /**
     * an attachment takes the status of its parent,
     * and an attachment without one counts as published
     */
    #[Test]
    public function seesAnAttachmentAsItsParent(): void
    {
        $publishedId = self::factory()->post->create();
        $draftId = self::factory()->post->create(['post_status' => 'draft']);
        $ofPublished = self::attachment($publishedId);
        $ofDraft = self::attachment($draftId);
        $alone = self::attachment(0);

        self::assertSame(
            [$ofPublished->ID, $alone->ID],
            self::publicIds(new Posts(), [$ofPublished, $ofDraft, $alone]),
        );
    }

    #[Test]
    public function readsTheAttachmentsOfPostsWithAQueryForTheirParents(): void
    {
        $attachments = [
            self::attachment(self::factory()->post->create()),
            self::attachment(self::factory()->post->create()),
        ];
        array_map(
            static fn(\WP_Post $attachment) => clean_post_cache(
                $attachment->post_parent,
            ),
            $attachments,
        );
        $queryCount = self::database()->num_queries;

        $ids = self::publicIds(new Posts(), $attachments);

        self::assertSame(1, self::database()->num_queries - $queryCount);
        self::assertCount(2, $ids);
    }

    #[Test]
    public function decidesTheSameForEveryReader(): void
    {
        $post = self::post(
            self::factory()->post->create(['post_status' => 'private']),
        );
        wp_set_current_user(
            self::factory()->user->create(['role' => 'administrator']),
        );

        self::assertSame([], self::publicIds(new Posts(), [$post]));
    }

    /**
     * the types whose fields the REST API fixes,
     * whatever features they declare,
     * each with the fields of its own beside those that all three show
     *
     * @return iterable<string, array{string, list<string>}>
     */
    public static function typesOfFixedFields(): iterable
    {
        yield 'a post' => ['post', []];
        yield 'a page' => ['page', ['menu_order', 'post_parent']];
        yield 'an attachment' => [
            'attachment',
            ['post_mime_type', 'post_parent'],
        ];
    }

    /**
     * @param list<string> $ownFields
     */
    #[Test]
    #[DataProvider('typesOfFixedFields')]
    public function showsTheFieldsThatTheRestApiShows(
        string $type,
        array $ownFields,
    ): void {
        $post = self::post(
            self::factory()->post->create(['post_type' => $type]),
        );
        $fields = [
            'ID',
            'comment_status',
            'guid',
            'ping_status',
            'post_author',
            'post_date',
            'post_date_gmt',
            'post_excerpt',
            'post_modified',
            'post_modified_gmt',
            'post_name',
            'post_status',
            'post_title',
            'post_type',
            ...$ownFields,
        ];
        sort($fields);

        self::assertSame($fields, self::shownFields(new Posts(), $post));
    }

    #[Test]
    public function showsTheFieldsOfTheFeaturesOfACustomPostType(): void
    {
        register_post_type('zminna_product', [
            'public' => true,
            'supports' => ['title'],
        ]);
        $post = self::post(
            self::factory()->post->create(['post_type' => 'zminna_product']),
        );

        $fields = self::shownFields(new Posts(), $post);

        self::assertContains('post_title', $fields);
        self::assertNotContains('post_excerpt', $fields);
        self::assertNotContains('post_author', $fields);
        self::assertNotContains('comment_status', $fields);
        self::assertNotContains('post_parent', $fields);
    }

    #[Test]
    public function showsNoExcerptOfAPostWithAPassword(): void
    {
        $post = self::post(self::factory()->post->create([
            'post_password' => 'secret',
            'post_excerpt' => 'an excerpt',
        ]));

        $data = rest_do_request("/wp/v2/posts/{$post->ID}")->get_data();

        self::assertIsArray($data);
        self::assertSame(
            ['rendered' => '', 'protected' => true],
            $data['excerpt'] ?? null,
        );
        self::assertNotContains(
            'post_excerpt',
            self::shownFields(new Posts(), $post),
        );
        self::assertContains(
            'post_title',
            self::shownFields(new Posts(), $post),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function fieldsThatTheRestApiShowsOnlyForEditing(): iterable
    {
        yield 'the content' => ['post_content'];
        yield 'the password' => ['post_password'];
        yield 'the filtered content' => ['post_content_filtered'];
        yield 'the addresses to ping' => ['to_ping'];
        yield 'the number of comments' => ['comment_count'];
    }

    #[Test]
    #[DataProvider('fieldsThatTheRestApiShowsOnlyForEditing')]
    public function showsNoFieldOfAPostThatTheRestApiKeepsForEditing(
        string $name,
    ): void {
        $post = self::post(self::factory()->post->create());

        self::assertNotContains(
            $name,
            self::shownFields(new Posts(), $post),
        );
    }

    #[Test]
    public function showsAMetaKeyRegisteredForTheSubtypeOfTheObject(): void
    {
        $page = self::post(
            self::factory()->post->create(['post_type' => 'page']),
        );
        $post = self::post(self::factory()->post->create());
        register_post_meta('page', 'zminna_shown', [
            'type' => 'string',
            'show_in_rest' => true,
        ]);
        $posts = new Posts();

        self::assertTrue($posts->showsMeta($page, 'zminna_shown'));
        self::assertFalse($posts->showsMeta($post, 'zminna_shown'));
    }

    /**
     * the options of a registered key,
     * and whether the REST API gives a visitor its stored value
     *
     * @return iterable<string, array{bool|array<string, mixed>, bool}>
     */
    public static function optionsOfAMetaKey(): iterable
    {
        yield 'the flag' => [true, true];
        yield 'no options' => [[], false];
        yield 'a schema without contexts' => [
            ['schema' => ['type' => 'string']],
            true,
        ];
        yield 'a schema for visitors' => [
            ['schema' => ['context' => ['view', 'edit']]],
            true,
        ];
        yield 'a schema for editing alone' => [
            ['schema' => ['context' => ['edit']]],
            false,
        ];
        yield 'a callback that masks the value' => [
            ['prepare_callback' => static fn(): string => '380***'],
            false,
        ];
        yield 'no callback at all' => [['prepare_callback' => null], true];
    }

    /**
     * the test registers a post type of its own,
     * since the REST API builds the schema of a type once in a process
     *
     * @param bool|array<string, mixed> $options
     */
    #[Test]
    #[DataProvider('optionsOfAMetaKey')]
    public function showsAMetaKeyWhoseStoredValueTheRestApiShows(
        bool|array $options,
        bool $isShown,
    ): void {
        register_post_type('zminna_pet', [
            'public' => true,
            'show_in_rest' => true,
            'supports' => ['custom-fields'],
        ]);
        register_post_meta('zminna_pet', 'zminna_phone', [
            'type' => 'string',
            'single' => true,
            'show_in_rest' => $options,
        ]);
        $post = self::post(
            self::factory()->post->create(['post_type' => 'zminna_pet']),
        );
        add_post_meta($post->ID, 'zminna_phone', '380671234567');

        $data = rest_do_request("/wp/v2/zminna_pet/{$post->ID}")->get_data();

        self::assertIsArray($data);
        self::assertIsArray($data['meta'] ?? null);
        self::assertSame(
            $isShown,
            ($data['meta']['zminna_phone'] ?? null) === '380671234567',
        );
        self::assertSame(
            $isShown,
            (new Posts())->showsMeta($post, 'zminna_phone'),
        );
    }

    /**
     * a post type, a meta key with its value,
     * the field of the REST API that shows it, and whether it does
     *
     * @return iterable<
     *     string,
     *     array{string, string, int|string, string, bool}
     * >
     */
    public static function metaKeysWithAFieldOfTheirOwn(): iterable
    {
        foreach (['post', 'page', 'attachment', 'zminna_pictured'] as $type) {
            yield "featured image of the type {$type}" => [
                $type,
                '_thumbnail_id',
                12,
                'featured_media',
                true,
            ];
        }

        yield 'featured image of a type without the feature' => [
            'zminna_bare',
            '_thumbnail_id',
            12,
            'featured_media',
            false,
        ];

        foreach (['post', 'page', 'attachment', 'zminna_bare'] as $type) {
            yield "template of the type {$type}" => [
                $type,
                '_wp_page_template',
                'wide.php',
                'template',
                true,
            ];
        }

        yield 'alternative text of an attachment' => [
            'attachment',
            '_wp_attachment_image_alt',
            'a cat',
            'alt_text',
            true,
        ];
        yield 'alternative text of another type' => [
            'post',
            '_wp_attachment_image_alt',
            'a cat',
            'alt_text',
            false,
        ];
    }

    /**
     * no one registers these keys, and the custom types have no custom fields
     */
    #[Test]
    #[DataProvider('metaKeysWithAFieldOfTheirOwn')]
    public function showsAMetaKeyThatTheRestApiShowsAsAField(
        string $type,
        string $key,
        int|string $value,
        string $field,
        bool $isShown,
    ): void {
        register_post_type('zminna_pictured', [
            'public' => true,
            'show_in_rest' => true,
            'supports' => ['thumbnail'],
        ]);
        register_post_type('zminna_bare', [
            'public' => true,
            'show_in_rest' => true,
            'supports' => ['title'],
        ]);
        $post = self::post(
            self::factory()->post->create(['post_type' => $type]),
        );
        add_post_meta($post->ID, $key, $value);

        $data = rest_do_request(rest_get_route_for_post($post))->get_data();

        self::assertIsArray($data);
        self::assertSame($post->ID, $data['id'] ?? null);
        self::assertSame($isShown, ($data[$field] ?? null) === $value);
        self::assertSame($isShown, (new Posts())->showsMeta($post, $key));
    }

    #[Test]
    public function showsNoRegisteredMetaOfAPostTypeWithoutCustomFields(): void
    {
        register_meta('post', 'zminna_shown', [
            'type' => 'string',
            'show_in_rest' => true,
        ]);
        register_post_type('zminna_plain', ['public' => true]);
        register_post_type('zminna_custom', [
            'public' => true,
            'supports' => ['title', 'custom-fields'],
        ]);
        $posts = new Posts();

        self::assertFalse($posts->showsMeta(
            self::post(self::factory()->post->create([
                'post_type' => 'zminna_plain',
            ])),
            'zminna_shown',
        ));
        self::assertTrue($posts->showsMeta(
            self::post(self::factory()->post->create([
                'post_type' => 'zminna_custom',
            ])),
            'zminna_shown',
        ));
    }

    /**
     * an attachment in the trash or a private one keeps its status,
     * but a deletion of its parent gives it another parent too
     */
    #[Test]
    public function dependsOnTheStatusOfAPostWithEachAttachment(): void
    {
        $postId = self::factory()->post->create();
        $otherId = self::factory()->post->create();
        $inheriting = self::attachment($postId);
        $private = self::attachment($postId);
        wp_update_post(['ID' => $private->ID, 'post_status' => 'private']);
        $trashed = self::attachment($postId);
        wp_update_post(['ID' => $trashed->ID, 'post_status' => 'trash']);
        self::attachment($otherId);
        self::factory()->post->create([
            'post_type' => 'page',
            'post_parent' => $postId,
        ]);

        self::assertEqualsCanonicalizing(
            [$inheriting->ID, $private->ID, $trashed->ID],
            [...(new Posts())->dependentIds(
                self::change($postId, 'post_status'),
            )],
        );
    }

    #[Test]
    public function dependsOnNoOtherFieldOfAPost(): void
    {
        $postId = self::factory()->post->create();
        self::attachment($postId);

        self::assertSame([], (new Posts())->dependentIds(self::change(
            $postId,
            'post_title',
            'post_type',
            'post_password',
            'post_author',
        )));
    }

    #[Test]
    public function dependsOnNoPostForAChangeOfNone(): void
    {
        self::attachment(0);

        self::assertSame(
            [],
            (new Posts())->dependentIds(PostChange::ofInheritedStatus([])),
        );
    }
}
