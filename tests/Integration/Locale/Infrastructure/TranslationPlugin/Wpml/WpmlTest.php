<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Locale\Infrastructure\TranslationPlugin\Wpml;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Infrastructure\TranslationPlugin\Wpml\Wpml;
use Polunich\Zminna\Shared\Application\ObjectReadException;
use Polunich\Zminna\Shared\Domain\ObjectType;
use Polunich\Zminna\Shared\Presentation\Hook\GuardedHookCallbacks;
use Polunich\Zminna\Tests\Integration\ActionSpy;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;
use Polunich\Zminna\Tests\Integration\Locale\Infrastructure\TranslationPlugin\LocaleRows;
use Polunich\Zminna\Tests\Integration\Locale\Infrastructure\TranslationPlugin\TranslationRows;
use Polunich\Zminna\Tests\Unit\Locale\Application\ObjectTranslation\TranslationChangeListenerSpy;

final class WpmlTest extends WordPressTestCase
{
    #[Test]
    public function isActiveWhereItsCurrentLanguageIsAnswered(): void
    {
        self::assertFalse(self::wpml()->isActive());

        add_filter('wpml_current_language', static fn(): string => 'de');

        self::assertTrue(self::wpml()->isActive());
    }

    /**
     * with `skip_missing` at 0, WPML lists a language
     * even where the page has no translation in it
     */
    #[Test]
    public function givesTheDefaultLocaleOfTheCurrentLanguage(): void
    {
        $arguments = self::answer('de', self::languages());

        self::assertSame(
            'de-DE',
            self::wpml()->pageLocale()?->identifier(),
        );
        self::assertSame([[['skip_missing' => 0]]], $arguments->calls);
    }

    /**
     * @return iterable<string, array{mixed, mixed}>
     */
    public static function unknownLanguages(): iterable
    {
        yield 'code outside the list' => ['fr', self::languages()];
        yield 'no code' => [null, self::languages()];
        yield 'code that is no text' => [
            5,
            [5 => ['language_code' => '5', 'default_locale' => 'de_DE']],
        ];
        yield 'no list' => ['de', null];
        yield 'language without a locale' => [
            'de',
            ['de' => ['language_code' => 'de', 'default_locale' => '']],
        ];
        yield 'language that is no array' => ['de', ['de' => 'de_DE']];
    }

    #[Test]
    #[DataProvider('unknownLanguages')]
    public function leavesTheLocaleOfThePageToWordPressWithoutALocale(
        mixed $current,
        mixed $languages,
    ): void {
        self::answer($current, $languages);

        self::assertNull(self::wpml()->pageLocale());
    }

    #[Test]
    public function givesTheDefaultLocalesOfItsActiveLanguages(): void
    {
        self::answer('de', self::languages());

        self::assertSame(
            [['en-US', true], ['de-DE', true]],
            LocaleRows::of(self::wpml()->locales()),
        );
    }

    #[Test]
    public function givesNoLocalesWithoutAList(): void
    {
        self::answer('de', false);

        self::assertNull(self::wpml()->locales());
    }

    /**
     * a language without a translation has an element without an ID
     */
    #[Test]
    public function givesTheTranslationsOfAPostWithTheirLocales(): void
    {
        self::answer('en-us', self::languages());
        [$id, $germanId, $otherId] = self::factory()->post->create_many(3);
        self::group(7, 'post_post', [
            'en-us' => ['element_id' => $id],
            'de' => ['element_id' => $germanId],
            'xx' => ['element_id' => 99],
        ]);
        self::group(9, 'post_post', [
            'en-us' => ['element_id' => $otherId],
            'de' => ['element_id' => null],
        ]);

        self::assertSame(
            [
                $id => [$id => 'en-US', $germanId => 'de-DE'],
                $otherId => [$otherId => 'en-US'],
            ],
            TranslationRows::of(
                self::wpml()
                    ->translations(ObjectType::Post, [$id, $otherId, 98]),
            ),
        );
    }

    #[Test]
    public function givesTheTranslationsOfATermWithTheirLocales(): void
    {
        self::answer('en-us', self::languages());
        [$term, $germanTerm] = self::createTermsWithOtherElementIds();
        self::groupOfTerms(7, ['en-us' => $term, 'de' => $germanTerm]);

        self::assertSame(
            [$germanTerm->term_id => [
                $term->term_id => 'en-US',
                $germanTerm->term_id => 'de-DE',
            ]],
            TranslationRows::of(
                self::wpml()->translations(
                    ObjectType::Term,
                    [$germanTerm->term_id, 98],
                ),
            ),
        );
    }

    /**
     * @return iterable<string, array{ObjectType}>
     */
    public static function typesWithoutTranslations(): iterable
    {
        yield 'comment' => [ObjectType::Comment];
        yield 'user' => [ObjectType::User];
    }

    /**
     * the ID is also that of a term which has a translation
     */
    #[Test]
    #[DataProvider('typesWithoutTranslations')]
    public function translatesNoCommentAndNoUser(ObjectType $type): void
    {
        self::answer('en-us', self::languages());
        [$term, $germanTerm] = self::createTermsWithOtherElementIds();
        self::groupOfTerms(7, ['en-us' => $term, 'de' => $germanTerm]);

        self::assertSame(
            [],
            self::wpml()->translations($type, [$term->term_id]),
        );
    }

    /**
     * the languages of the site and the elements of the group of a post
     *
     * @return iterable<string, array{mixed, mixed}>
     */
    public static function answersWithoutTranslations(): iterable
    {
        $element = (object) ['element_id' => '5'];

        yield 'no languages' => [null, ['de' => $element]];
        yield 'no elements' => [self::languages(), false];
        yield 'element that is no object' => [self::languages(), ['de' => '5']];
        yield 'element that names no ID' => [
            self::languages(),
            ['de' => new \stdClass()],
        ];
    }

    #[Test]
    #[DataProvider('answersWithoutTranslations')]
    public function givesNoTranslationsWhereWpmlAnswersNone(
        mixed $languages,
        mixed $elements,
    ): void {
        self::answer('en-us', $languages);
        add_filter('wpml_element_trid', static fn(): string => '7');
        add_filter(
            'wpml_get_element_translations',
            static fn(): mixed => $elements,
        );

        self::assertSame(
            [],
            self::wpml()->translations(ObjectType::Post, [5]),
        );
    }

    /**
     * WPML requires the ID of a group
     */
    #[Test]
    public function asksForNoGroupOfAPostWithoutOne(): void
    {
        self::answer('en-us', self::languages());
        $requests = self::requests();
        $wpml = self::wpml();
        TranslationChangeListenerSpy::on($wpml);

        $wpml->translations(ObjectType::Post, [5]);
        do_action('wpml_translation_update', [
            'type' => 'update',
            'element_id' => 5,
            'element_type' => 'post_post',
        ]);

        self::assertSame(
            [['wpml_element_trid', 5], ['wpml_element_trid', 5]],
            $requests->calls,
        );
    }

    /**
     * WPML requires the ID of an element
     */
    #[Test]
    public function asksForNoElementOfAGroupThatIsNamedAlone(): void
    {
        $requests = self::requests();
        TranslationChangeListenerSpy::on(self::wpml());

        do_action('wpml_translation_update', [
            'type' => 'update',
            'trid' => 7,
            'element_type' => 'post_post',
        ]);

        self::assertSame(
            [['wpml_get_element_translations', 7]],
            $requests->calls,
        );
    }

    /**
     * WPML names the group beside the element, which is in it already
     */
    #[Test]
    public function asksForAGroupOnceInAChange(): void
    {
        self::group(7, 'post_post', ['de' => ['element_id' => 5]]);
        $requests = self::requests();
        TranslationChangeListenerSpy::on(self::wpml());

        do_action('wpml_translation_update', [
            'type' => 'update',
            'trid' => 7,
            'element_id' => 5,
            'element_type' => 'post_post',
        ]);

        self::assertSame(
            [['wpml_element_trid', 5], ['wpml_get_element_translations', 7]],
            $requests->calls,
        );
    }

    /**
     * WPML leaves out the posts that the current user may not read
     * unless its filter is asked for every status
     */
    #[Test]
    public function asksForThePostsOfEveryStatus(): void
    {
        self::answer('en-us', self::languages());
        $id = self::factory()->post->create();
        self::group(7, 'post_post', ['de' => ['element_id' => $id]]);
        $arguments = new ActionSpy();
        add_filter(
            'wpml_get_element_translations',
            static function (mixed ...$given) use ($arguments): mixed {
                $arguments->record(...array_slice($given, 1));

                return $given[0];
            },
            20,
            5,
        );

        self::wpml()->translations(ObjectType::Post, [$id]);

        self::assertSame([[7, 'post_post', false, true]], $arguments->calls);
    }

    #[Test]
    #[DataProvider('failingReads')]
    public function tellsThatTheDatabaseFailed(\Closure $read): void
    {
        self::answer('en-us', self::languages());
        add_filter('wpml_element_trid', static function (): null {
            self::database()->query('SELECT trid FROM icl_translations');

            return null;
        });
        $wpml = self::wpml();

        $this->expectException(ObjectReadException::class);

        self::withBrokenQueries(
            'icl_translations',
            static fn() => $read($wpml),
        );
    }

    /**
     * @return iterable<string, array{\Closure(Wpml): mixed}>
     */
    public static function failingReads(): iterable
    {
        yield 'translations of a post' => [
            static fn(Wpml $wpml): array
                => $wpml->translations(ObjectType::Post, [5]),
        ];
        yield 'posts of a change' => [
            static function (Wpml $wpml): void {
                TranslationChangeListenerSpy::on($wpml);
                do_action(
                    'wpml_translation_update',
                    [
                        'type' => 'update',
                        'element_id' => 5,
                        'context' => 'post',
                    ],
                );
            },
        ];
    }

    /**
     * WPML makes the change on the update of the post, at any priority,
     * and tells of it afterwards by the group that the post is in then
     */
    #[Test]
    public function tellsOfTheGroupThatAPostLeavesAndOfTheOneThatItJoins(): void
    {
        self::answer('en-us', self::languages());
        [$formerId, $newId, $germanId]
            = self::factory()->post->create_many(3);
        $former = self::group(7, 'post_post', [
            'en-us' => ['element_id' => $formerId],
            'de' => ['element_id' => $germanId],
        ]);
        $listener = TranslationChangeListenerSpy::on(self::wpml());
        $regroup = static function () use ($former, $newId, $germanId): void {
            $former->exchangeArray([]);
            self::group(8, 'post_post', [
                'en-us' => ['element_id' => $newId],
                'de' => ['element_id' => $germanId],
            ]);
        };
        add_action('pre_post_update', $regroup, 1);

        wp_update_post(['ID' => $germanId, 'post_title' => 'Tasse']);
        do_action('wpml_translation_update', [
            'type' => 'update',
            'trid' => '8',
            'element_id' => (string) $germanId,
            'element_type' => 'post_post',
            'context' => 'post',
        ]);

        self::assertSame(
            [
                ['changing', 'post', [$formerId, $germanId]],
                ['changed', 'post', [$newId, $germanId]],
            ],
            $listener->rows,
        );
        self::assertSame(
            $listener->changes[0]->key,
            $listener->changes[1]->key,
        );
    }

    /**
     * WordPress names the term by its ID, and WPML by its element
     */
    #[Test]
    public function tellsOfTheGroupThatATermLeavesAndOfTheOneThatItJoins(): void
    {
        self::answer('en-us', self::languages());
        [$term, $germanTerm] = self::createTermsWithOtherElementIds();
        $former = self::groupOfTerms(
            7,
            ['en-us' => $term, 'de' => $germanTerm],
        );
        $listener = TranslationChangeListenerSpy::on(self::wpml());
        $regroup = static function () use ($former, $germanTerm): void {
            $former->exchangeArray([]);
            self::groupOfTerms(8, ['de' => $germanTerm]);
        };
        add_action('edit_terms', $regroup, 1);

        wp_update_term($germanTerm->term_id, 'post_tag', ['name' => 'Tassen']);
        do_action('wpml_translation_update', [
            'type' => 'update',
            'trid' => '8',
            'element_id' => $germanTerm->term_taxonomy_id,
            'element_type' => 'tax_post_tag',
            'context' => 'tax',
        ]);

        self::assertSame(
            [
                ['changing', 'term', [$term->term_id, $germanTerm->term_id]],
                ['changed', 'term', [$germanTerm->term_id]],
            ],
            $listener->rows,
        );
        self::assertSame(
            $listener->changes[0]->key,
            $listener->changes[1]->key,
        );
    }

    /**
     * the action names the group that the post is to join,
     * and a callback of any priority may make the change
     */
    #[Test]
    public function tellsOfBothGroupsBeforeOtherCodeHasAPostChangeThem(): void
    {
        self::answer('en-us', self::languages());
        [$formerId, $newId, $germanId]
            = self::factory()->post->create_many(3);
        $former = self::group(7, 'post_post', [
            'en-us' => ['element_id' => $formerId],
            'de' => ['element_id' => $germanId],
        ]);
        self::group(8, 'post_post', ['en-us' => ['element_id' => $newId]]);
        $listener = TranslationChangeListenerSpy::on(self::wpml());
        add_action(
            'wpml_set_element_language_details',
            static function () use ($former): void {
                $former->exchangeArray([]);
            },
            1,
        );

        do_action('wpml_set_element_language_details', [
            'element_id' => $germanId,
            'element_type' => 'post_post',
            'trid' => 8,
            'language_code' => 'de',
        ]);

        self::assertSame(
            [['changing', 'post', [$formerId, $newId, $germanId]]],
            $listener->rows,
        );
    }

    #[Test]
    public function tellsOfEveryObjectBeforeAChangeWithoutDetails(): void
    {
        $listener = TranslationChangeListenerSpy::on(self::wpml());

        do_action('wpml_set_element_language_details', null);

        self::assertSame(
            [['changing', 'post', null], ['changing', 'term', null]],
            $listener->rows,
        );
    }

    /**
     * an update of WordPress that names no object
     *
     * @return iterable<string, array{string, mixed}>
     */
    public static function updatesOfNoObject(): iterable
    {
        yield 'post without an ID' => ['pre_post_update', 0];
        yield 'term without an ID' => ['edit_terms', 0];
        yield 'term that does not exist' => ['edit_terms', 98];
    }

    #[Test]
    #[DataProvider('updatesOfNoObject')]
    public function tellsOfNoObjectWhereAnUpdateNamesNone(
        string $hookName,
        mixed $id,
    ): void {
        $listener = TranslationChangeListenerSpy::on(self::wpml());

        do_action($hookName, $id);

        self::assertSame([], $listener->rows);
    }

    /**
     * the details by which WPML names a post or a group
     *
     * @return iterable<string, array{array<string, int>, array<string, int>}>
     */
    public static function detailsOfTwoChanges(): iterable
    {
        yield 'two posts' => [['element_id' => 5], ['element_id' => 6]];
        yield 'two groups' => [['trid' => 5], ['trid' => 6]];
        yield 'post and group of one number' => [
            ['element_id' => 5],
            ['trid' => 5],
        ];
    }

    /**
     * WPML may change a post within the change of another one
     *
     * @param array<string, int> $details
     * @param array<string, int> $otherDetails
     */
    #[Test]
    #[DataProvider('detailsOfTwoChanges')]
    public function tellsTwoChangesApart(
        array $details,
        array $otherDetails,
    ): void {
        $listener = TranslationChangeListenerSpy::on(self::wpml());
        $common = ['type' => 'update', 'element_type' => 'post_post'];

        do_action('wpml_translation_update', $common + $details);
        do_action('wpml_translation_update', $common + $otherDetails);

        self::assertNotSame(
            $listener->changes[0]->key,
            $listener->changes[1]->key,
        );
    }

    #[Test]
    public function tellsOfTheGroupOfAPostBeforeItsDeletionAndOfThePostAfterIt(): void
    {
        [$id, $germanId] = self::factory()->post->create_many(2);
        $group = self::group(7, 'post_post', [
            'en-us' => ['element_id' => $id],
            'de' => ['element_id' => $germanId],
        ]);
        $listener = TranslationChangeListenerSpy::on(self::wpml());

        self::delete($group, ['context' => 'post', 'element_id' => $germanId]);

        self::assertSame(
            [
                ['changing', 'post', [$id, $germanId]],
                ['changed', 'post', [$germanId]],
            ],
            $listener->rows,
        );
        self::assertSame(
            $listener->changes[0]->key,
            $listener->changes[1]->key,
        );
    }

    /**
     * WPML names the term by its element,
     * and its ID through the group alone
     */
    #[Test]
    public function tellsOfTheGroupOfATermBeforeItsDeletion(): void
    {
        [$term, $germanTerm] = self::createTermsWithOtherElementIds();
        $group = self::groupOfTerms(
            7,
            ['en-us' => $term, 'de' => $germanTerm],
        );
        $listener = TranslationChangeListenerSpy::on(self::wpml());

        self::delete($group, [
            'element_id' => $germanTerm->term_taxonomy_id,
            'element_type' => 'tax_post_tag',
            'context' => 'tax',
        ]);

        self::assertSame(
            [
                ['changing', 'term', [$term->term_id, $germanTerm->term_id]],
                ['changed', 'term', []],
            ],
            $listener->rows,
        );
        self::assertSame(
            $listener->changes[0]->key,
            $listener->changes[1]->key,
        );
    }

    #[Test]
    public function tellsOfAGroupBeforeItsDeletion(): void
    {
        [$id, $germanId] = self::factory()->post->create_many(2);
        $group = self::group(7, 'post_post', [
            'en-us' => ['element_id' => $id],
            'de' => ['element_id' => $germanId],
        ]);
        $listener = TranslationChangeListenerSpy::on(self::wpml());

        self::delete($group, [
            'trid' => '7',
            'element_type' => 'post_post',
            'context' => 'post',
        ]);

        self::assertSame(
            [
                ['changing', 'post', [$id, $germanId]],
                ['changed', 'post', []],
            ],
            $listener->rows,
        );
        self::assertSame(
            $listener->changes[0]->key,
            $listener->changes[1]->key,
        );
    }

    /**
     * @return iterable<string, array{mixed, list<array{string, string, null}>}>
     */
    public static function changesWithoutAnElement(): iterable
    {
        $posts = ['changed', 'post', null];
        $terms = ['changed', 'term', null];

        yield 'language of every post' => [
            [
                'type' => 'initialize_language_for_post_type',
                'post_type' => 'post',
                'context' => 'post',
            ],
            [$posts],
        ];
        yield 'type of terms' => [
            [
                'type' => 'element_type_update',
                'context' => 'tax',
                'rows_affected' => 2,
            ],
            [$terms],
        ];
        yield 'language of the site' => [
            ['type' => 'before_language_delete', 'language' => 'de'],
            [$posts, $terms],
        ];
        yield 'post without its group or its ID' => [
            ['type' => 'update', 'element_type' => 'post_post'],
            [$posts],
        ];
        yield 'element without a type' => [
            ['type' => 'update', 'element_id' => 5],
            [$posts, $terms],
        ];
        yield 'group without the type of its elements' => [
            ['type' => 'update', 'trid' => 7, 'context' => 'post'],
            [$posts],
        ];
        yield 'original of a group' => [['trid' => '7'], []];
        yield 'element that is no object' => [
            [
                'type' => 'insert',
                'element_id' => 5,
                'element_type' => 'package_forms',
                'context' => 'package',
            ],
            [],
        ];
        yield 'no details' => [null, []];
    }

    /**
     * @param list<array{string, string, null}> $rows
     */
    #[Test]
    #[DataProvider('changesWithoutAnElement')]
    public function tellsOfEveryObjectThatAChangeOfNoElementMayReach(
        mixed $details,
        array $rows,
    ): void {
        self::answer('en-us', self::languages());
        $listener = TranslationChangeListenerSpy::on(self::wpml());

        do_action('wpml_translation_update', $details);

        self::assertSame($rows, $listener->rows);
    }

    /**
     * WPML asks the filter whether `get_term()` gives the term of the ID
     */
    #[Test]
    public function hasNoTermReplacedWhileAnObjectIsRead(): void
    {
        $isDisabled = static fn(): mixed
            => apply_filters('wpml_disable_term_adjust_id', false);
        $wpml = self::wpml();

        self::assertTrue(
            $wpml->readIn(
                Locale::fromIdentifier('de-DE'),
                ObjectType::Term,
                $isDisabled,
            ),
        );
        self::assertFalse($isDisabled());
    }

    #[Test]
    public function givesTheTranslationsOfATermThatWpmlWouldReplace(): void
    {
        self::answer('en-us', self::languages());
        [$term, $germanTerm] = self::createTermsWithOtherElementIds();
        self::groupOfTerms(7, ['en-us' => $term]);
        add_filter(
            'get_term',
            static fn(\WP_Term $read): \WP_Term
                => apply_filters('wpml_disable_term_adjust_id', false) === true
                    ? $read
                    : $germanTerm,
        );

        self::assertSame(
            [$term->term_id => [$term->term_id => 'en-US']],
            TranslationRows::of(
                self::wpml()->translations(ObjectType::Term, [$term->term_id]),
            ),
        );
    }

    /**
     * two tags whose IDs are not those of their elements,
     * as on a site whose first terms WordPress split
     *
     * @return array{\WP_Term, \WP_Term}
     */
    private static function createTermsWithOtherElementIds(): array
    {
        self::database()->insert(self::database()->term_taxonomy, [
            'term_taxonomy_id' => 5000,
            'term_id' => 0,
            'taxonomy' => 'gone',
            'description' => '',
        ]);
        $terms = [
            self::factory()->tag->create_and_get(),
            self::factory()->tag->create_and_get(),
        ];
        self::assertInstanceOf(\WP_Term::class, $terms[0]);
        self::assertInstanceOf(\WP_Term::class, $terms[1]);
        self::assertNotSame($terms[0]->term_id, $terms[0]->term_taxonomy_id);

        return $terms;
    }

    private static function wpml(): Wpml
    {
        $wpml = new Wpml(new GuardedHookCallbacks());
        $wpml->addHooks();

        return $wpml;
    }

    /**
     * answers the filters of WPML for the elements of a group,
     * whose IDs it gives as text, until the returned array is emptied
     *
     * @param array<string, array<string, int|null>> $elements by language
     *
     * @return \ArrayObject<string, \stdClass>
     */
    private static function group(
        int $trid,
        string $elementType,
        array $elements,
    ): \ArrayObject {
        $elementIds = array_column($elements, 'element_id');
        $stored = new \ArrayObject(array_map(
            static fn(array $ids): \stdClass => (object) array_map(
                static fn(?int $id): ?string => $id === null ? null : "{$id}",
                $ids,
            ),
            $elements,
        ));
        $hasElement = static fn(mixed $id, mixed $type): bool
            => $type === $elementType
                && count($stored) > 0
                && in_array($id, $elementIds, true);
        add_filter(
            'wpml_element_trid',
            static fn(mixed $given, mixed $id, mixed $type): mixed
                => $hasElement($id, $type) ? "{$trid}" : $given,
            10,
            3,
        );
        add_filter(
            'wpml_get_element_translations',
            static fn(mixed $given, mixed $givenTrid): mixed
                => $givenTrid === $trid ? $stored->getArrayCopy() : $given,
            10,
            2,
        );

        return $stored;
    }

    /**
     * answers the filters of WPML for the terms of a group as `group()` does
     *
     * @param array<string, \WP_Term> $terms tags, by language
     *
     * @return \ArrayObject<string, \stdClass>
     */
    private static function groupOfTerms(int $trid, array $terms): \ArrayObject
    {
        return self::group($trid, 'tax_post_tag', array_map(
            static fn(\WP_Term $term): array => [
                'element_id' => $term->term_taxonomy_id,
                'term_id' => $term->term_id,
            ],
            $terms,
        ));
    }

    /**
     * empties the group, and tells of it beforehand and afterwards as WPML does
     *
     * @param \ArrayObject<string, \stdClass> $group
     * @param array<string, mixed> $details
     */
    private static function delete(\ArrayObject $group, array $details): void
    {
        do_action(
            'wpml_translation_update',
            $details + ['type' => 'before_delete'],
        );
        $group->exchangeArray([]);
        do_action(
            'wpml_translation_update',
            $details + ['type' => 'after_delete'],
        );
    }

    /**
     * records the filter and the ID of each element or group
     * that WPML is asked for
     */
    private static function requests(): ActionSpy
    {
        $requests = new ActionSpy();
        $record = static function (
            mixed $given,
            mixed $id,
        ) use ($requests): mixed {
            $requests->record(current_filter(), $id);

            return $given;
        };
        add_filter('wpml_element_trid', $record, 20, 2);
        add_filter('wpml_get_element_translations', $record, 20, 2);

        return $requests;
    }

    /**
     * @return array<string, mixed>
     */
    private static function languages(): array
    {
        return [
            'en-us' => [
                'language_code' => 'en-us',
                'default_locale' => 'en_US',
            ],
            'de' => ['language_code' => 'de', 'default_locale' => 'de_DE'],
            'xx' => ['language_code' => 'xx'],
        ];
    }

    /**
     * answers the filters of WPML with the current language
     * and the active ones,
     * and records the arguments of `wpml_active_languages`
     */
    private static function answer(
        mixed $current,
        mixed $languages,
    ): ActionSpy {
        $arguments = new ActionSpy();
        add_filter('wpml_current_language', static fn(): mixed => $current);
        add_filter(
            'wpml_active_languages',
            static function (mixed $empty, mixed $given) use (
                $languages,
                $arguments,
            ): mixed {
                $arguments->record($given);

                return $languages;
            },
            10,
            2,
        );

        return $arguments;
    }
}
