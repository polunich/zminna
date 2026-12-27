<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Replacement\Presentation\Hook;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Application\TranslationPlugin\Plugins;
use Polunich\Zminna\Locale\Application\TranslationPlugin\ShownValues;
use Polunich\Zminna\Replacement\Application\Edit\EditedTexts;
use Polunich\Zminna\Replacement\Application\Replacer\PlaceholderReplacer;
use Polunich\Zminna\Replacement\Application\Replacer\TagResolver;
use Polunich\Zminna\Replacement\Application\Replacer\WrittenCharacterReferences;
use Polunich\Zminna\Replacement\Application\Report\WrongUse;
use Polunich\Zminna\Replacement\Infrastructure\WordPressEditedPostTypes;
use Polunich\Zminna\Replacement\Infrastructure\WordPressFailureReports;
use Polunich\Zminna\Replacement\Infrastructure\WordPressHtmlEscaper;
use Polunich\Zminna\Replacement\Presentation\Hook\SavedPostCallbacks;
use Polunich\Zminna\Shared\Infrastructure\WordPressSites;
use Polunich\Zminna\Source\Application\Registry\Registry;
use Polunich\Zminna\Tests\Extensions;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;
use Polunich\Zminna\Tests\Integration\Source\Application\InMemorySource;
use Polunich\Zminna\Tests\Unit\Replacement\Application\Report\WrongUseReportsSpy;
use Polunich\Zminna\Tests\Unit\Replacement\Application\TagDisplay\ServedRequestStub;

/**
 * the posts that WordPress saves with a text
 * that a block or other code rendered, which may hold a placeholder:
 * a post of a type that authors edit keeps none
 */
final class SavedPostCallbacksTest extends WordPressTestCase
{
    /**
     * a post type whose posts no author edits
     */
    private const KEPT_POST_TYPE = 'zminna_test_kept';

    private ServedRequestStub $servedRequest;

    private WrongUseReportsSpy $wrongUseReports;

    protected function setUp(): void
    {
        parent::setUp();

        add_action(
            'zminna_register',
            static function (Registry $registry): void {
                $registry->registerSource(
                    new InMemorySource(['k' => 'Tom & Jerry']),
                );
            },
        );
        $this->servedRequest = new ServedRequestStub();
        $this->wrongUseReports = new WrongUseReportsSpy();
        $tagDisplayPolicy = self::currentRequest($this->servedRequest);
        $placeholders = self::placeholders();
        (new SavedPostCallbacks(
            new EditedTexts(
                $tagDisplayPolicy,
                self::openFrames($tagDisplayPolicy),
                $placeholders,
                new PlaceholderReplacer(
                    $placeholders,
                    self::textSinks(),
                    new TagResolver(
                        self::reader(),
                        new WordPressSites(),
                        self::replacementHooks(),
                        new WordPressHtmlEscaper(),
                        new ShownValues(new Plugins([], Extensions::calls())),
                    ),
                    new WordPressFailureReports(),
                    new WrittenCharacterReferences(),
                ),
            ),
            new WordPressEditedPostTypes(),
            $this->wrongUseReports,
        ))->addHooks();
    }

    protected function tearDown(): void
    {
        unregister_post_type(self::KEPT_POST_TYPE);

        parent::tearDown();
    }

    /**
     * one report tells of all the texts of the post
     */
    #[Test]
    public function givesTheTagsBackToAPostSavedBeforeInit(): void
    {
        self::rewindBeforeInit();

        $post = self::saved([
            'post_title' => 't ' . self::valuePlaceholder('k'),
            'post_content' => 'c ' . self::valuePlaceholder('k'),
        ]);

        self::assertSame('t ' . InMemorySource::tag('k'), $post->post_title);
        self::assertSame('c ' . InMemorySource::tag('k'), $post->post_content);
        self::assertSame(
            [[SavedPostCallbacks::class . '::finish', WrongUse::EarlyRead, []]],
            $this->wrongUseReports->wrongUses,
        );
    }

    /**
     * the block Navigation makes a menu of the titles of the pages
     * while an author edits a template
     */
    #[Test]
    public function givesTheTagsBackToAPostThatARequestForTheAdminSaves(): void
    {
        $this->servedRequest->isForTheAdmin = true;

        $post = self::saved([
            'post_title' => 't ' . self::valuePlaceholder('k'),
            'post_content' => '<p>c ' . self::valuePlaceholder('k') . '</p>',
            'post_excerpt' => 'e ' . self::valuePlaceholder('k'),
        ]);

        self::assertSame(
            [
                't ' . InMemorySource::tag('k'),
                '<p>c ' . InMemorySource::tag('k') . '</p>',
                'e ' . InMemorySource::tag('k'),
            ],
            [$post->post_title, $post->post_content, $post->post_excerpt],
        );
    }

    #[Test]
    public function putsTheValuesIntoAPostThatAnyOtherRequestSaves(): void
    {
        $post = self::saved([
            'post_title' => 't ' . self::valuePlaceholder('k'),
            'post_content' => '<p>c ' . self::valuePlaceholder('k') . '</p>',
        ]);

        self::assertSame(
            ['t Tom &amp; Jerry', '<p>c Tom &amp; Jerry</p>'],
            [$post->post_title, $post->post_content],
        );
    }

    /**
     * code keeps a text for itself in such a post, as in a cache,
     * and its placeholders are read where the text is shown
     */
    #[Test]
    public function keepsThePostOfATypeThatNoAuthorEdits(): void
    {
        register_post_type(self::KEPT_POST_TYPE, ['public' => false]);

        $post = self::saved([
            'post_type' => self::KEPT_POST_TYPE,
            'post_content' => 'c ' . self::valuePlaceholder('k'),
        ]);

        self::assertSame(
            'c ' . self::valuePlaceholder('k'),
            $post->post_content,
        );
    }

    /**
     * a callback of other code reads what is saved, as for a search index,
     * and may render a text into it
     *
     * @param \Closure(string): int $insert stores a post with the title
     */
    #[Test]
    #[DataProvider('inserts')]
    public function takesThePlaceholdersOutAroundTheCallbacksOfOtherCode(
        string $filter,
        \Closure $insert,
    ): void {
        $this->servedRequest->isForTheAdmin = true;
        $seen = null;
        add_filter(
            $filter,
            static function (array $data) use (&$seen): array {
                $seen = $data['post_title'] ?? null;
                $data['post_excerpt'] = 'e ' . self::valuePlaceholder('k');

                return $data;
            },
        );

        $post = get_post($insert('t ' . self::valuePlaceholder('k')));

        self::assertInstanceOf(\WP_Post::class, $post);
        self::assertSame('t ' . InMemorySource::tag('k'), $seen);
        self::assertSame(
            'e ' . InMemorySource::tag('k'),
            $post->post_excerpt,
        );
    }

    /**
     * @param \Closure(string): int $insert stores a post with the title
     */
    #[Test]
    #[DataProvider('inserts')]
    public function takesThePlaceholdersOutAfterACallbackThatRemovedItself(
        string $filter,
        \Closure $insert,
    ): void {
        $this->servedRequest->isForTheAdmin = true;
        add_filter(
            $filter,
            static function (array $data): array {
                $data['post_title'] = 't ' . self::valuePlaceholder('k');

                return $data;
            },
        );
        self::addCallbackThatRemovesItself($filter, PHP_INT_MAX - 1);

        $post = get_post($insert('t'));

        self::assertInstanceOf(\WP_Post::class, $post);
        self::assertSame('t ' . InMemorySource::tag('k'), $post->post_title);
    }

    /**
     * the filter of what WordPress saves and the function that saves
     *
     * @return iterable<string, array{string, \Closure(string): int}>
     */
    public static function inserts(): iterable
    {
        yield 'a post' => [
            'wp_insert_post_data',
            static fn(string $title): int => wp_insert_post([
                'post_title' => $title,
                'post_content' => 'c',
            ]),
        ];
        yield 'an attachment' => [
            'wp_insert_attachment_data',
            static fn(string $title): int => wp_insert_attachment([
                'post_title' => $title,
                'post_mime_type' => 'image/png',
            ]),
        ];
    }

    #[Test]
    public function keepsTheBackslashesAndTheQuotesAroundAPlaceholder(): void
    {
        $this->servedRequest->isForTheAdmin = true;

        $post = self::saved([
            'post_content' => 'c \\ "q" \'a\' ' . self::valuePlaceholder('k'),
        ]);

        self::assertSame(
            'c \\ "q" \'a\' ' . InMemorySource::tag('k'),
            $post->post_content,
        );
    }

    #[Test]
    public function takesThePlaceholdersOutOfAnAttachment(): void
    {
        $this->servedRequest->isForTheAdmin = true;

        $id = wp_insert_attachment([
            'post_title' => 't ' . self::valuePlaceholder('k'),
            'post_content' => 'c ' . self::valuePlaceholder('k'),
            'post_mime_type' => 'image/png',
        ]);

        $post = get_post($id);
        self::assertInstanceOf(\WP_Post::class, $post);
        self::assertSame(
            ['t ' . InMemorySource::tag('k'), 'c ' . InMemorySource::tag('k')],
            [$post->post_title, $post->post_content],
        );
    }

    /**
     * the post that WordPress stores for the fields
     *
     * @param array<string, string> $fields
     */
    private static function saved(array $fields): \WP_Post
    {
        $post = get_post(wp_insert_post([
            'post_status' => 'publish',
            'post_type' => $fields['post_type'] ?? 'post',
            'post_title' => wp_slash($fields['post_title'] ?? 't'),
            'post_content' => wp_slash($fields['post_content'] ?? 'c'),
            'post_excerpt' => wp_slash($fields['post_excerpt'] ?? ''),
        ]));
        self::assertInstanceOf(\WP_Post::class, $post);

        return $post;
    }
}
