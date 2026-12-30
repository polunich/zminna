<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Infrastructure\ObjectSource;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Application\ObjectTranslation\ObjectTranslations;
use Polunich\Zminna\Locale\Application\TranslationPlugin\Plugins;
use Polunich\Zminna\Locale\Application\TranslationPlugin\TranslationPlugin;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\PageLocale;
use Polunich\Zminna\Shared\Application\ObjectReadException;
use Polunich\Zminna\Shared\Domain\ObjectType;
use Polunich\Zminna\Source\Application\Describable;
use Polunich\Zminna\Source\Application\Source;
use Polunich\Zminna\Source\Domain\Description\Parameter;
use Polunich\Zminna\Source\Domain\Description\ParameterSet;
use Polunich\Zminna\Source\Domain\Lookup\ArgumentSet;
use Polunich\Zminna\Source\Domain\Lookup\Context;
use Polunich\Zminna\Source\Domain\Lookup\Lookup;
use Polunich\Zminna\Source\Domain\Lookup\Reason;
use Polunich\Zminna\Source\Domain\Lookup\Result;
use Polunich\Zminna\Source\Infrastructure\Object\Comments;
use Polunich\Zminna\Source\Infrastructure\Object\Posts;
use Polunich\Zminna\Source\Infrastructure\Object\Terms;
use Polunich\Zminna\Source\Infrastructure\Object\Users;
use Polunich\Zminna\Source\Infrastructure\ObjectSource\ObjectSource;
use Polunich\Zminna\Source\Infrastructure\WordPressFailureReports;
use Polunich\Zminna\Source\Infrastructure\WordPressWrongUseReports;
use Polunich\Zminna\Tests\Extensions;
use Polunich\Zminna\Tests\Integration\ActionSpy;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;
use Polunich\Zminna\Tests\Unit\Locale\Application\ObjectTranslation\ObjectReadTranslationPluginFake;
use Polunich\Zminna\Tests\Unit\Locale\Application\ObjectTranslation\ObjectTranslationPluginSpy;

final class ObjectSourceTest extends WordPressTestCase
{
    /**
     * each type with a field and the value
     * that the object of the test holds in it
     *
     * @return iterable<string, array{ObjectType, string, string}>
     */
    public static function fields(): iterable
    {
        yield 'post' => [ObjectType::Post, 'post_title', 'a title'];
        yield 'term' => [ObjectType::Term, 'name', 'a name'];
        yield 'comment' => [ObjectType::Comment, 'comment_content', 'a text'];
        yield 'user' => [ObjectType::User, 'display_name', 'a display name'];
    }

    /**
     * @return iterable<string, array{ObjectType}>
     */
    public static function types(): iterable
    {
        foreach (ObjectType::cases() as $type) {
            yield $type->value => [$type];
        }
    }

    /**
     * each sensitive name of each type, as `field` and as `meta`,
     * in the letter case that WordPress uses and in upper case
     *
     * @return iterable<string, array{ObjectType, string, string}>
     */
    public static function sensitiveNames(): iterable
    {
        $names = [
            ObjectType::Post->value => ['post_password'],
            ObjectType::Comment->value => [
                'comment_author_email',
                'comment_author_IP',
                'comment_agent',
            ],
            ObjectType::User->value => [
                'user_login',
                'user_pass',
                'user_email',
                'user_activation_key',
            ],
        ];

        foreach ($names as $type => $typeNames) {
            foreach ($typeNames as $name) {
                foreach (['field', 'meta'] as $kind) {
                    foreach ([$name, strtoupper($name)] as $spelling) {
                        yield "{$type} {$kind} {$spelling}" => [
                            ObjectType::from($type),
                            $kind,
                            $spelling,
                        ];
                    }
                }
            }
        }
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function argumentsOfAnotherForm(): iterable
    {
        yield 'no arguments' => [[]];
        yield 'an ID alone' => [['id' => '1']];
        yield 'a field without an ID' => [['field' => 'post_title']];
        yield 'a field and a meta key' => [
            ['id' => '1', 'field' => 'post_title', 'meta' => 'a'],
        ];
        yield 'another argument' => [
            ['id' => '1', 'field' => 'post_title', 'key' => 'a'],
        ];
        yield 'another argument in place of the field' => [
            ['id' => '1', 'data' => 'post_title'],
        ];
        yield 'an ID with a leading zero' => [
            ['id' => '01', 'field' => 'post_title'],
        ];
        yield 'the ID zero' => [['id' => '0', 'field' => 'post_title']];
        yield 'a negative ID' => [['id' => '-1', 'field' => 'post_title']];
        yield 'an ID with a letter' => [
            ['id' => '1a', 'field' => 'post_title'],
        ];
        yield 'an ID with a dot' => [
            ['id' => '1.5', 'field' => 'post_title'],
        ];
    }

    #[Test]
    #[DataProvider('types')]
    public function isNamedForItsTypeAndNeedsNoRequestData(
        ObjectType $type,
    ): void {
        $source = self::source($type);

        self::assertSame($type->value, $source->name());
        self::assertSame([], $source->requestDataKeys());
    }

    #[Test]
    #[DataProvider('fields')]
    public function readsAFieldAsStored(
        ObjectType $type,
        string $field,
        string $value,
    ): void {
        $id = self::createObject($type, $field, $value);

        self::assertEquals(
            [Result::withValue($value)],
            self::results($type, self::field($id, $field)),
        );
    }

    #[Test]
    #[DataProvider('types')]
    public function readsAMetaKeyThatTheRestApiShows(ObjectType $type): void
    {
        $id = self::createObject($type);
        add_metadata($type->value, $id, 'zminna_quantity', '12');
        register_meta($type->value, 'zminna_quantity', [
            'type' => 'string',
            'single' => true,
            'show_in_rest' => true,
        ]);

        self::assertEquals(
            [Result::withValue('12')],
            self::results($type, self::meta($id, 'zminna_quantity')),
        );
    }

    #[Test]
    public function readsAFieldAsTheDatabaseHoldsIt(): void
    {
        $id = self::createObject(
            ObjectType::Post,
            'post_title',
            'a & <b>b</b>',
        );
        $stored = self::database()->get_var(self::database()->prepare(
            'SELECT post_title FROM %i WHERE ID = %d',
            self::database()->posts,
            $id,
        ));
        self::assertIsString($stored);

        self::assertEquals(
            [Result::withValue($stored)],
            self::results(ObjectType::Post, self::field($id, 'post_title')),
        );
    }

    #[Test]
    public function readsAFieldWithoutTheFiltersOfItsDisplay(): void
    {
        $id = self::createObject(ObjectType::Post, 'post_title', 'a title');
        add_filter('post_title', static fn(): string => 'filtered');

        self::assertSame('filtered', get_post_field('post_title', $id));
        self::assertEquals(
            [Result::withValue('a title')],
            self::results(ObjectType::Post, self::field($id, 'post_title')),
        );
    }

    /**
     * whether a value is readable depends on the object and the name,
     * not on the reader: an administrator gets what a visitor gets
     */
    #[Test]
    public function refusesWhatAVisitorDoesNotSeeWhoeverReads(): void
    {
        $privatePostId = self::factory()->post->create([
            'post_status' => 'private',
            'post_title' => 'a private title',
        ]);
        $draftId = self::factory()->post->create([
            'post_status' => 'draft',
            'post_title' => 'a draft',
        ]);
        $userId = self::factory()->user->create(['description' => 'a bio']);
        wp_set_current_user(
            self::factory()->user->create(['role' => 'administrator']),
        );

        self::assertSame(
            [200, 200],
            [
                rest_do_request("/wp/v2/posts/{$privatePostId}")->get_status(),
                rest_do_request("/wp/v2/users/{$userId}")->get_status(),
            ],
        );
        self::assertEquals(
            [
                Result::withoutValue(Reason::ValueRefused),
                Result::withoutValue(Reason::ValueRefused),
            ],
            self::results(
                ObjectType::Post,
                self::field($privatePostId, 'post_title'),
                self::field($draftId, 'post_title'),
            ),
        );
        self::assertEquals(
            [Result::withoutValue(Reason::ValueRefused)],
            self::results(ObjectType::User, self::field($userId, 'display_name')),
        );
    }

    /**
     * no one registers these keys: the REST API shows them as fields
     */
    #[Test]
    public function readsTheMetaThatAVisitorSeesAsFields(): void
    {
        $userId = self::factory()->user->create(['description' => 'a bio']);
        $postId = self::factory()->post->create(['post_author' => $userId]);
        $imageId = self::factory()->attachment->create([
            'post_parent' => $postId,
            'post_mime_type' => 'image/jpeg',
        ]);
        add_post_meta($imageId, '_wp_attachment_image_alt', 'a cat');
        add_post_meta($imageId, '_wp_attached_file', '2026/03/cat.jpg');

        self::assertEquals(
            [Result::withValue('a bio')],
            self::results(ObjectType::User, self::meta($userId, 'description')),
        );
        self::assertEquals(
            [
                Result::withValue('a cat'),
                Result::withoutValue(Reason::ValueRefused),
            ],
            self::results(
                ObjectType::Post,
                self::meta($imageId, '_wp_attachment_image_alt'),
                self::meta($imageId, '_wp_attached_file'),
            ),
        );
    }

    #[Test]
    public function refusesAFieldThatTheRestApiShowsOnlyForEditing(): void
    {
        $id = self::createObject(ObjectType::Post, 'post_content', 'a text');

        self::assertEquals(
            [Result::withoutValue(Reason::ValueRefused)],
            self::results(ObjectType::Post, self::field($id, 'post_content')),
        );
    }

    #[Test]
    public function refusesAMetaKeyThatIsNotRegisteredForTheRestApi(): void
    {
        $id = self::createObject(ObjectType::Post);
        add_post_meta($id, 'zminna_phone', '555');

        self::assertEquals(
            [Result::withoutValue(Reason::ValueRefused)],
            self::results(ObjectType::Post, self::meta($id, 'zminna_phone')),
        );
    }

    #[Test]
    public function keepsAFieldApartFromTheMetaOfItsName(): void
    {
        self::readEverything();
        $id = self::createObject(ObjectType::Post, 'post_title', 'the field');
        add_post_meta($id, 'post_title', 'the meta');

        self::assertEquals(
            [Result::withValue('the field'), Result::withValue('the meta')],
            self::results(
                ObjectType::Post,
                self::field($id, 'post_title'),
                self::meta($id, 'post_title'),
            ),
        );
    }

    #[Test]
    public function findsNoMetaOfAPostAmongItsFields(): void
    {
        self::readEverything();
        $id = self::createObject(ObjectType::Post);
        add_post_meta($id, 'zminna_quantity', '10');

        self::assertSame('10', get_post_field('zminna_quantity', $id));
        self::assertEquals(
            [Result::withoutValue(Reason::ValueNotFound)],
            self::results(
                ObjectType::Post,
                self::field($id, 'zminna_quantity'),
            ),
        );
    }

    #[Test]
    public function findsNoFieldOfThePostOfACommentAmongItsFields(): void
    {
        self::readEverything();
        $postId = self::createObject(ObjectType::Post, 'post_title', 'a title');
        $id = self::factory()->comment->create(['comment_post_ID' => $postId]);

        $comment = get_comment($id);
        self::assertInstanceOf(\WP_Comment::class, $comment);
        self::assertSame('a title', $comment->__get('post_title'));
        self::assertEquals(
            [Result::withoutValue(Reason::ValueNotFound)],
            self::results(ObjectType::Comment, self::field($id, 'post_title')),
        );
    }

    #[Test]
    public function findsNoMetaOfAUserAmongItsFields(): void
    {
        self::readEverything();
        $id = self::createObject(ObjectType::User);
        update_user_meta($id, 'first_name', 'John');

        $user = get_userdata($id);
        self::assertInstanceOf(\WP_User::class, $user);
        self::assertSame('John', $user->first_name);
        self::assertEquals(
            [Result::withoutValue(Reason::ValueNotFound)],
            self::results(ObjectType::User, self::field($id, 'first_name')),
        );
    }

    #[Test]
    public function findsNoColumnThatAQueryAddedToAPostInTheCache(): void
    {
        self::readEverything();
        $id = self::createObject(ObjectType::Post);
        $row = self::database()->get_row(self::database()->prepare(
            'SELECT p.*, %s AS zminna_quantity FROM %i AS p WHERE p.ID = %d',
            '10',
            self::database()->posts,
            $id,
        ));
        self::assertInstanceOf(\stdClass::class, $row);
        clean_post_cache($id);
        $posts = [new \WP_Post($row)];
        update_post_cache($posts);

        $post = get_post($id);
        self::assertInstanceOf(\WP_Post::class, $post);
        self::assertSame(
            '10',
            get_object_vars($post)['zminna_quantity'] ?? null,
        );
        self::assertEquals(
            [Result::withoutValue(Reason::ValueNotFound)],
            self::results(
                ObjectType::Post,
                self::field($id, 'zminna_quantity'),
            ),
        );
    }

    #[Test]
    #[DataProvider('types')]
    public function findsNoFieldNamedForTheContextOfTheObject(
        ObjectType $type,
    ): void {
        self::readEverything();
        $id = self::createObject($type);

        self::assertEquals(
            [Result::withoutValue(Reason::ValueNotFound)],
            self::results($type, self::field($id, 'filter')),
        );
    }

    #[Test]
    public function readsTheFirstOfTheValuesOfAKey(): void
    {
        self::readEverything();
        $id = self::createObject(ObjectType::Post);
        add_post_meta($id, 'zminna_tags', 'tag1');
        add_post_meta($id, 'zminna_tags', 'tag2');

        self::assertEquals(
            [Result::withValue('tag1')],
            self::results(ObjectType::Post, self::meta($id, 'zminna_tags')),
        );
    }

    #[Test]
    public function readsARegisteredDefaultAsAValue(): void
    {
        self::readEverything();
        $id = self::createObject(ObjectType::Post);
        register_meta('post', 'zminna_label', [
            'type' => 'string',
            'single' => true,
            'default' => 'none',
        ]);

        self::assertEquals(
            [Result::withValue('none')],
            self::results(ObjectType::Post, self::meta($id, 'zminna_label')),
        );
    }

    /**
     * @return iterable<string, array{string, bool|int|float, string}>
     */
    public static function scalarDefaults(): iterable
    {
        yield 'false' => ['boolean', false, ''];
        yield 'true' => ['boolean', true, '1'];
        yield 'an integer' => ['integer', 5, '5'];
        yield 'a float' => ['number', 1.5, '1.5'];
    }

    #[Test]
    #[DataProvider('scalarDefaults')]
    public function readsARegisteredDefaultAsPhpConvertsItToAString(
        string $metaType,
        bool|int|float $default,
        string $value,
    ): void {
        self::readEverything();
        $id = self::createObject(ObjectType::Post);
        register_meta('post', 'zminna_default', [
            'type' => $metaType,
            'single' => true,
            'default' => $default,
        ]);

        self::assertSame(
            $default,
            get_metadata('post', $id, 'zminna_default', true),
        );
        self::assertEquals(
            [Result::withValue($value)],
            self::results(ObjectType::Post, self::meta($id, 'zminna_default')),
        );
    }

    #[Test]
    #[DataProvider('types')]
    public function findsNoValueOfAMissingKey(ObjectType $type): void
    {
        self::readEverything();
        $id = self::createObject($type);

        self::assertEquals(
            [Result::withoutValue(Reason::ValueNotFound)],
            self::results($type, self::meta($id, 'zminna_missing')),
        );
    }

    #[Test]
    public function findsNoValueOfTheKeyZero(): void
    {
        self::readEverything();
        $id = self::createObject(ObjectType::Post);
        add_post_meta($id, 'zminna_quantity', '10');

        self::assertEquals(
            [Result::withoutValue(Reason::ValueNotFound)],
            self::results(ObjectType::Post, self::meta($id, '0')),
        );
    }

    #[Test]
    public function findsNoValueThatAFilterGivesAsNull(): void
    {
        self::readEverything();
        $id = self::createObject(ObjectType::Post);
        add_filter(
            'get_post_metadata',
            static fn(mixed $value, int $objectId, string $key): mixed
                => $key === 'zminna_null' ? [null] : $value,
            10,
            3,
        );

        self::assertEquals(
            [Result::withoutValue(Reason::ValueNotFound)],
            self::results(ObjectType::Post, self::meta($id, 'zminna_null')),
        );
    }

    #[Test]
    public function readsAnEmptyFieldAsAValue(): void
    {
        $id = self::createObject(ObjectType::Post, 'post_excerpt', '');

        self::assertEquals(
            [Result::withValue('')],
            self::results(ObjectType::Post, self::field($id, 'post_excerpt')),
        );
    }

    #[Test]
    #[DataProvider('types')]
    public function readsAnEmptyMetaValueAsAValue(ObjectType $type): void
    {
        self::readEverything();
        $id = self::createObject($type);
        add_metadata($type->value, $id, 'zminna_empty', '');

        self::assertEquals(
            [Result::withValue('')],
            self::results($type, self::meta($id, 'zminna_empty')),
        );
    }

    #[Test]
    #[DataProvider('types')]
    public function refusesAValueThatIsAnObject(ObjectType $type): void
    {
        self::readEverything();
        $id = self::createObject($type);
        add_metadata($type->value, $id, 'zminna_object', (object) ['a' => 1]);

        self::assertEquals(
            [Result::withoutValue(Reason::ValueRefused)],
            self::results($type, self::meta($id, 'zminna_object')),
        );
    }

    #[Test]
    #[DataProvider('types')]
    public function refusesAValueThatIsAnArray(ObjectType $type): void
    {
        self::readEverything();
        $id = self::createObject($type);
        add_metadata($type->value, $id, 'zminna_list', ['a', 'b']);

        self::assertEquals(
            [Result::withoutValue(Reason::ValueRefused)],
            self::results($type, self::meta($id, 'zminna_list')),
        );
    }

    #[Test]
    #[DataProvider('sensitiveNames')]
    public function refusesTheSensitiveNamesInEveryCase(
        ObjectType $type,
        string $kind,
        string $name,
    ): void {
        self::readEverything();
        $id = self::createObject($type);

        self::assertEquals(
            [Result::withoutValue(Reason::ValueRefused)],
            self::results($type, [$kind => $name, 'id' => (string) $id]),
        );
    }

    #[Test]
    public function refusesASensitiveNameThatTheObjectHolds(): void
    {
        self::readEverything();
        $id = self::createObject(ObjectType::User);
        update_user_meta($id, 'user_pass', 'a meta');

        self::assertEquals(
            [
                Result::withoutValue(Reason::ValueRefused),
                Result::withoutValue(Reason::ValueRefused),
            ],
            self::results(
                ObjectType::User,
                self::field($id, 'user_pass'),
                self::meta($id, 'user_pass'),
            ),
        );
    }

    #[Test]
    public function givesTheFilterTheDecisionTheObjectAndTheName(): void
    {
        $id = self::createObject(ObjectType::Post, 'post_title', 'a title');
        add_post_meta($id, 'zminna_phone', '555');
        $spy = new ActionSpy();
        add_filter(
            'zminna_is_object_value_readable',
            static function (mixed ...$arguments) use ($spy): mixed {
                $spy->record(...$arguments);

                return $arguments[0];
            },
            10,
            5,
        );

        self::results(
            ObjectType::Post,
            self::field($id, 'post_title'),
            self::meta($id, 'zminna_phone'),
        );

        $post = get_post($id);
        self::assertEquals(
            [
                [true, 'post', $post, 'field', 'post_title'],
                [false, 'post', $post, 'meta', 'zminna_phone'],
            ],
            $spy->calls,
        );
    }

    #[Test]
    public function readsWhatTheFilterAllows(): void
    {
        $id = self::factory()->post->create([
            'post_status' => 'private',
            'post_title' => 'a private title',
        ]);
        add_post_meta($id, 'zminna_phone', '555');
        add_filter(
            'zminna_is_object_value_readable',
            static fn(bool $isReadable, string $source, object $object)
                => $isReadable || $object instanceof \WP_Post,
            10,
            3,
        );

        self::assertEquals(
            [Result::withValue('a private title'), Result::withValue('555')],
            self::results(
                ObjectType::Post,
                self::field($id, 'post_title'),
                self::meta($id, 'zminna_phone'),
            ),
        );
    }

    #[Test]
    public function refusesWhatTheFilterRefuses(): void
    {
        $id = self::createObject(ObjectType::Post, 'post_title', 'a title');
        add_filter('zminna_is_object_value_readable', '__return_false');

        self::assertEquals(
            [Result::withoutValue(Reason::ValueRefused)],
            self::results(ObjectType::Post, self::field($id, 'post_title')),
        );
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function nonBooleans(): iterable
    {
        yield 'a string' => ['yes'];
        yield 'an integer' => [1];
        yield 'null' => [null];
    }

    #[Test]
    #[DataProvider('nonBooleans')]
    public function refusesAndReportsAFilterThatGivesNoBoolean(
        mixed $decision,
    ): void {
        $id = self::createObject(ObjectType::Post, 'post_title', 'a title');
        add_filter(
            'zminna_is_object_value_readable',
            static fn(): mixed => $decision,
        );
        $reports = self::reportsOf('doing_it_wrong_run');

        $results = null;
        self::triggeredErrors(
            static function () use (&$results, $id): void {
                $results = self::results(
                    ObjectType::Post,
                    self::field($id, 'post_title'),
                );
            },
        );

        self::assertEquals(
            [Result::withoutValue(Reason::ValueRefused)],
            $results,
        );
        self::assertCount(1, $reports->calls);
        self::assertSame(
            ObjectSource::class . '::isReadable',
            $reports->calls[0][0],
        );
        self::assertIsString($reports->calls[0][1]);
        self::assertStringContainsString(
            'zminna_is_object_value_readable',
            $reports->calls[0][1],
        );
    }

    #[Test]
    #[DataProvider('types')]
    public function findsNoObjectOfAnIdThatNamesNone(ObjectType $type): void
    {
        self::assertEquals(
            [
                Result::withoutValue(Reason::ObjectNotFound),
                Result::withoutValue(Reason::ObjectNotFound),
            ],
            self::results(
                $type,
                self::field(999999, 'name'),
                self::meta(999999, 'zminna_quantity'),
            ),
        );
    }

    #[Test]
    public function findsNoObjectOfAnIdPastTheLargestInteger(): void
    {
        $post = new \WP_Post((object) [
            'ID' => PHP_INT_MAX,
            'post_title' => 'the last post',
            'post_type' => 'post',
        ]);
        $posts = [$post];
        update_post_cache($posts);
        $largest = (string) PHP_INT_MAX;
        $past = substr($largest, 0, -1) . ((int) substr($largest, -1) + 1);

        self::assertEquals(
            [
                Result::withValue('the last post'),
                Result::withoutValue(Reason::ObjectNotFound),
            ],
            self::results(
                ObjectType::Post,
                self::field($largest, 'post_title'),
                self::field($past, 'post_title'),
            ),
        );
    }

    /**
     * given no ID, `get_post()` and `get_comment()`
     * read the global post or comment
     */
    #[Test]
    public function findsNoObjectOfAnIdPastTheLargestIntegerInsideALoop(): void
    {
        $GLOBALS['post'] = get_post(self::createObject(ObjectType::Post));
        $GLOBALS['comment'] = get_comment(
            self::createObject(ObjectType::Comment),
        );
        $past = '9' . PHP_INT_MAX;

        self::assertEquals(
            [Result::withoutValue(Reason::ObjectNotFound)],
            self::results(ObjectType::Post, self::field($past, 'post_title')),
        );
        self::assertEquals(
            [Result::withoutValue(Reason::ObjectNotFound)],
            self::results(
                ObjectType::Comment,
                self::field($past, 'comment_content'),
            ),
        );
    }

    #[Test]
    public function findsNoObjectBeforeItRefusesAName(): void
    {
        self::assertEquals(
            [
                Result::withoutValue(Reason::ObjectNotFound),
                Result::withoutValue(Reason::ObjectNotFound),
            ],
            self::results(
                ObjectType::Post,
                self::field(999999, 'post_password'),
                self::meta(999999, 'post_password'),
            ),
        );
    }

    #[Test]
    public function findsNoTermOfATaxonomyThatIsNotRegistered(): void
    {
        register_taxonomy('zminna_pet_tag', 'post');
        $id = self::factory()->term->create(['taxonomy' => 'zminna_pet_tag']);
        unregister_taxonomy('zminna_pet_tag');
        _prime_term_caches([$id]);

        self::assertInstanceOf(\WP_Term::class, get_term($id));
        self::assertEquals(
            [
                Result::withoutValue(Reason::ObjectNotFound),
                Result::withoutValue(Reason::ObjectNotFound),
            ],
            self::results(
                ObjectType::Term,
                self::field($id, 'name'),
                self::meta($id, 'zminna_quantity'),
            ),
        );
    }

    /**
     * @param array<string, string> $arguments
     */
    #[Test]
    #[DataProvider('argumentsOfAnotherForm')]
    public function refusesArgumentsOfAnotherFormAsInvalid(
        array $arguments,
    ): void {
        self::assertEquals(
            [Result::withoutValue(Reason::ArgumentsInvalid)],
            self::results(ObjectType::Post, $arguments),
        );
    }

    #[Test]
    public function givesOneResultForEachArgumentSetInTheirOrder(): void
    {
        self::readEverything();
        $id = self::createObject(ObjectType::Post, 'post_title', 'title');
        add_post_meta($id, 'zminna_quantity', '10');

        self::assertEquals(
            [
                Result::withValue('10'),
                Result::withoutValue(Reason::ArgumentsInvalid),
                Result::withValue('title'),
            ],
            self::results(
                ObjectType::Post,
                self::meta($id, 'zminna_quantity'),
                ['id' => (string) $id],
                self::field($id, 'post_title'),
            ),
        );
    }

    /**
     * each type with the number of queries of a lookup,
     * one for each kind of data that it reads:
     * the objects, their meta, and what decides whether a visitor sees them,
     * the posts of comments
     * and the number of the published posts of each user
     *
     * @return iterable<string, array{ObjectType, int}>
     */
    public static function kindsOfData(): iterable
    {
        yield 'post' => [ObjectType::Post, 2];
        yield 'term' => [ObjectType::Term, 2];
        yield 'comment' => [ObjectType::Comment, 3];
        yield 'user' => [ObjectType::User, 3];
    }

    #[Test]
    #[DataProvider('kindsOfData')]
    public function readsTheObjectsOfALookupWithAQueryForEachKindOfData(
        ObjectType $type,
        int $queryCount,
    ): void {
        $ids = [
            self::createObject($type),
            self::createObject($type),
            self::createObject($type),
        ];
        $argumentSets = [];
        register_meta($type->value, 'zminna_quantity', [
            'type' => 'string',
            'single' => true,
            'show_in_rest' => true,
        ]);

        foreach ($ids as $id) {
            add_metadata($type->value, $id, 'zminna_quantity', '10');
            $argumentSets[] = self::field($id, self::aField($type));
            $argumentSets[] = self::meta($id, 'zminna_quantity');
        }

        $source = self::source($type);
        $lookup = self::lookup(...$argumentSets);
        array_map(static fn(int $id) => self::cleanCache($type, $id), $ids);
        wp_cache_flush_group('post-queries');
        $queryCountBefore = self::database()->num_queries;

        $results = $source->results($lookup);

        self::assertSame(
            $queryCount,
            self::database()->num_queries - $queryCountBefore,
        );
        self::assertNotContains(
            null,
            array_map(static fn(Result $result) => $result->value(), $results),
        );
    }

    #[Test]
    #[DataProvider('fields')]
    public function readsTheObjectThatTranslatesTheNamedOne(
        ObjectType $type,
        string $field,
        string $value,
    ): void {
        $id = self::createObject($type, $field, 'the original');
        $germanId = self::createObject($type, $field, $value);
        $source = self::source($type, new ObjectTranslationPluginSpy(
            [[$id => 'en-US', $germanId => 'de-DE']],
            $type,
        ));
        $results = static fn(string $identifier): array => $source->results(
            self::lookupIn($identifier, self::field($id, $field)),
        );

        self::assertEquals([Result::withValue($value)], $results('de-DE'));
        self::assertEquals(
            [Result::withValue('the original')],
            $results('en-US'),
        );
        self::assertEquals(
            [Result::withValue('the original')],
            $results('uk'),
        );
    }

    /**
     * @return iterable<string, array{\Closure(int): mixed}>
     */
    public static function translationsWithoutAValue(): iterable
    {
        yield 'not public' => [
            static fn(int $id): int => wp_update_post(
                ['ID' => $id, 'post_status' => 'draft'],
            ),
        ];
        yield 'gone' => [static fn(int $id): mixed => wp_delete_post($id, true)];
        yield 'without the meta key' => [
            static fn(int $id): bool => delete_post_meta($id, 'zminna_size'),
        ];
    }

    /**
     * @param \Closure(int): mixed $change
     */
    #[Test]
    #[DataProvider('translationsWithoutAValue')]
    public function readsTheNamedObjectWhereItsTranslationGivesNoValue(
        \Closure $change,
    ): void {
        self::readRegisteredMeta('zminna_size');
        $id = self::createObject(ObjectType::Post);
        $germanId = self::createObject(ObjectType::Post);
        add_post_meta($id, 'zminna_size', 'large');
        add_post_meta($germanId, 'zminna_size', 'gross');
        $source = self::source(ObjectType::Post, new ObjectTranslationPluginSpy(
            [[$id => 'en-US', $germanId => 'de-DE']],
        ));
        $lookup = self::lookupIn('de-DE', self::meta($id, 'zminna_size'));
        self::assertEquals(
            [Result::withValue('gross')],
            $source->results($lookup),
        );

        $change($germanId);

        self::assertEquals(
            [Result::withValue('large')],
            $source->results($lookup),
        );
    }

    #[Test]
    public function readsAnEmptyTextOfATranslationAsItsValue(): void
    {
        $id = self::createObject(ObjectType::Post, 'post_excerpt', 'a mug');
        $germanId = self::createObject(ObjectType::Post, 'post_excerpt', '');
        $source = self::source(ObjectType::Post, new ObjectTranslationPluginSpy(
            [[$id => 'en-US', $germanId => 'de-DE']],
        ));

        self::assertEquals(
            [Result::withValue('')],
            $source->results(
                self::lookupIn('de-DE', self::field($id, 'post_excerpt')),
            ),
        );
    }

    #[Test]
    public function givesTheReasonOfTheNamedObjectWhereNeitherGivesAValue(): void
    {
        $id = self::createObject(ObjectType::Post);
        $germanId = self::createObject(ObjectType::Post);
        wp_delete_post($germanId, true);
        $source = self::source(ObjectType::Post, new ObjectTranslationPluginSpy(
            [[$id => 'en-US', $germanId => 'de-DE']],
        ));

        self::assertEquals(
            [Result::withoutValue(Reason::ValueRefused)],
            $source->results(
                self::lookupIn('de-DE', self::meta($id, 'zminna_phone')),
            ),
        );
    }

    /**
     * the read of the translations may fail
     * where that of the objects succeeds
     */
    #[Test]
    public function readsTheNamedObjectAndReportsWhereTranslationsAreNotRead(): void
    {
        $id = self::createObject(ObjectType::Post, 'post_title', 'mug');
        $plugin = new ObjectTranslationPluginSpy();
        $plugin->failure = new ObjectReadException('the table is gone.');
        $source = self::source(ObjectType::Post, $plugin);
        $reports = self::reportsOf('wp_trigger_error_run');
        $lookup = self::lookupIn('de-DE', self::field($id, 'post_title'));
        $results = [];

        $errors = self::triggeredErrors(
            static function () use ($source, $lookup, &$results): void {
                $results = [
                    ...$source->results($lookup),
                    ...$source->results($lookup),
                ];
            },
        );

        self::assertEquals(
            [Result::withValue('mug'), Result::withValue('mug')],
            $results,
        );
        self::assertCount(1, $reports->calls);
        self::assertIsString($reports->calls[0][1]);
        self::assertStringEndsWith('the table is gone.', $reports->calls[0][1]);
        self::assertSame([E_USER_NOTICE], array_column($errors, 'level'));
    }

    /**
     * a plugin may translate an object or its meta as WordPress reads it,
     * to the locale of the request
     */
    #[Test]
    public function readsAnObjectAndItsMetaInTheLocaleOfTheLookup(): void
    {
        self::readEverything();
        $id = self::createObject(ObjectType::Term, 'name', 'mug');
        $plugin = new ObjectReadTranslationPluginFake('en-US');
        add_filter('get_term', static function (\WP_Term $term) use ($plugin) {
            $term->name = "mug in {$plugin->locale}";

            return $term;
        });
        add_filter(
            'get_term_metadata',
            static fn(): array => ["size in {$plugin->locale}"],
        );

        self::assertEquals(
            [
                Result::withValue('mug in de-DE'),
                Result::withValue('size in de-DE'),
            ],
            self::source(ObjectType::Term, $plugin)->results(self::lookupIn(
                'de-DE',
                self::field($id, 'name'),
                self::meta($id, 'zminna_size'),
            )),
        );
    }

    /**
     * registers a meta key of posts that a visitor may read
     */
    private static function readRegisteredMeta(string $key): void
    {
        register_meta('post', $key, [
            'type' => 'string',
            'single' => true,
            'show_in_rest' => true,
        ]);
    }

    /**
     * creates an object of the type that a visitor sees, and returns its ID:
     * a published post, a tag, an approved comment of a published post,
     * or a user with a published post.
     * the field holds the value when one is given
     */
    private static function createObject(
        ObjectType $type,
        ?string $field = null,
        string $value = '',
    ): int {
        $fields = $field === null ? [] : [$field => $value];

        return match ($type) {
            ObjectType::Post => self::factory()->post->create($fields),
            ObjectType::Term => self::factory()->term->create($fields),
            ObjectType::Comment => self::factory()->comment->create([
                ...$fields,
                'comment_approved' => '1',
                'comment_post_ID' => self::factory()->post->create(),
            ]),
            ObjectType::User => self::createAuthor($fields),
        };
    }

    /**
     * creates a user with the fields and a published post
     *
     * @param array<string, string> $fields
     */
    private static function createAuthor(array $fields): int
    {
        $id = self::factory()->user->create($fields);
        self::factory()->post->create(['post_author' => $id]);

        return $id;
    }

    /**
     * lets every source read every field and every meta key
     * that is not sensitive
     */
    private static function readEverything(): void
    {
        add_filter('zminna_is_object_value_readable', '__return_true');
    }

    /**
     * @return iterable<string, array{ObjectType, string}>
     */
    public static function labels(): iterable
    {
        yield 'post' => [ObjectType::Post, 'post'];
        yield 'term' => [ObjectType::Term, 'term'];
        yield 'comment' => [ObjectType::Comment, 'comment'];
        yield 'user' => [ObjectType::User, 'user'];
    }

    #[Test]
    #[DataProvider('labels')]
    public function describesTheArgumentsOfItsTags(
        ObjectType $type,
        string $label,
    ): void {
        $description = self::source($type)->description();

        self::assertSame($label, $description->label());
        self::assertSame(
            ['id', 'field', 'meta'],
            array_map(
                static fn(Parameter $parameter): string => $parameter->name(),
                $description->parameters(),
            ),
        );
        self::assertEquals(
            [
                new ParameterSet(['id', 'field']),
                new ParameterSet(['id', 'meta']),
            ],
            $description->parameterSets(),
        );
    }

    /**
     * the source of the type on a site with the translation plugin,
     * or on one without any
     */
    private static function source(
        ObjectType $type,
        ?TranslationPlugin $plugin = null,
    ): Source&Describable {
        $translations = new ObjectTranslations(new Plugins(
            $plugin === null ? [] : [$plugin],
            Extensions::calls(),
        ));
        $wrongUseReports = new WordPressWrongUseReports();
        $failureReports = new WordPressFailureReports();

        return match ($type) {
            ObjectType::Post
                => new ObjectSource(
                    new Posts(),
                    $translations,
                    $wrongUseReports,
                    $failureReports,
                ),
            ObjectType::Term
                => new ObjectSource(
                    new Terms(),
                    $translations,
                    $wrongUseReports,
                    $failureReports,
                ),
            ObjectType::Comment
                => new ObjectSource(
                    new Comments(),
                    $translations,
                    $wrongUseReports,
                    $failureReports,
                ),
            ObjectType::User
                => new ObjectSource(
                    new Users(),
                    $translations,
                    $wrongUseReports,
                    $failureReports,
                ),
        };
    }

    /**
     * removes the object from the object cache,
     * as WordPress does when the object changes
     */
    private static function cleanCache(ObjectType $type, int $id): void
    {
        match ($type) {
            ObjectType::Post => clean_post_cache($id),
            ObjectType::Term => clean_term_cache($id, 'post_tag'),
            ObjectType::Comment => clean_comment_cache($id),
            ObjectType::User => clean_user_cache($id),
        };
    }

    /**
     * a field that every object of the type holds
     */
    private static function aField(ObjectType $type): string
    {
        return match ($type) {
            ObjectType::Post => 'post_title',
            ObjectType::Term => 'name',
            ObjectType::Comment => 'comment_content',
            ObjectType::User => 'display_name',
        };
    }

    /**
     * the arguments of a tag that reads the field of the object
     *
     * @return array<string, string>
     */
    private static function field(int|string $id, string $name): array
    {
        return ['field' => $name, 'id' => (string) $id];
    }

    /**
     * the arguments of a tag that reads the meta key of the object
     *
     * @return array<string, string>
     */
    private static function meta(int|string $id, string $key): array
    {
        return ['id' => (string) $id, 'meta' => $key];
    }

    /**
     * @param array<string, string> ...$argumentSets
     */
    private static function lookup(array ...$argumentSets): Lookup
    {
        return new Lookup(array_map(
            static fn(array $arguments): ArgumentSet
                => new ArgumentSet($arguments),
            array_values($argumentSets),
        ));
    }

    /**
     * the lookup of a page in the locale
     *
     * @param array<string, string> ...$argumentSets
     */
    private static function lookupIn(
        string $identifier,
        array ...$argumentSets,
    ): Lookup {
        return new Lookup(
            self::lookup(...$argumentSets)->argumentSets(),
            new Context(new PageLocale(
                Locale::fromIdentifier($identifier),
                isLoadedByWordPress: false,
            )),
        );
    }

    /**
     * @param array<string, string> ...$argumentSets
     *
     * @return list<Result>
     */
    private static function results(
        ObjectType $type,
        array ...$argumentSets,
    ): array {
        return self::source($type)->results(self::lookup(...$argumentSets));
    }
}
