<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\CompositionRoot;
use Polunich\Zminna\Locale\Domain\SiteLocale;
use Polunich\Zminna\Replacement\Domain\DisplayFilter;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Source\Application\Registry\Registry;
use Polunich\Zminna\Source\Domain\Lookup\ArgumentSet;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;
use Polunich\Zminna\Tests\Integration\Source\Application\InMemorySource;

final class CompositionRootTest extends WordPressTestCase
{
    /**
     * WordPress serves a REST request
     * where the constant `REST_REQUEST` is true.
     * the test runs in a process of its own,
     * since the constant stays defined for the rest of the process
     */
    #[Test]
    #[RunInSeparateProcess]
    public function keepsTheTagsInTheEditContextOfAServedRestRequest(): void
    {
        define('REST_REQUEST', true);
        (new CompositionRoot())->compose();
        $source = new InMemorySource(['quantity' => '12']);
        add_action(
            'zminna_register',
            static function (Registry $registry) use ($source): void {
                $registry->registerSource($source);
            },
        );
        wp_set_current_user(
            self::factory()->user->create(['role' => 'editor']),
        );
        $title = 't ' . InMemorySource::tag('quantity');
        $id = self::factory()->post->create([
            'post_title' => wp_slash($title),
            'post_status' => 'publish',
        ]);

        self::assertSame(
            ['edit' => $title, 'view' => 't 12'],
            [
                'edit' => self::renderedTitle($id, 'edit'),
                'view' => self::renderedTitle($id, 'view'),
            ],
        );
    }

    /**
     * the block editor reads a field that code renders into a response,
     * as a block that is rendered on the server.
     * the test runs in a process of its own, as the one above
     */
    #[Test]
    #[RunInSeparateProcess]
    public function givesTheTagsOfAKeptTextBackInAnEditRequest(): void
    {
        define('REST_REQUEST', true);
        $kept = self::keptTitle();
        add_action('rest_api_init', static function () use ($kept): void {
            register_rest_field('post', 'zminna_test_kept', [
                'get_callback' => static fn(): string => $kept,
            ]);
        });
        wp_set_current_user(
            self::factory()->user->create(['role' => 'editor']),
        );
        $request = new \WP_REST_Request(
            'GET',
            '/wp/v2/posts/' . self::factory()->post->create(),
        );
        $request->set_param('context', 'edit');

        $data = rest_do_request($request)->get_data();

        self::assertIsArray($data);
        self::assertSame(
            't ' . InMemorySource::tag('quantity'),
            $data['zminna_test_kept'] ?? null,
        );
    }

    #[Test]
    public function putsTheValuesIntoAKeptTextThatAShortcodeRenders(): void
    {
        $kept = self::keptTitle();
        add_shortcode('zminna_test_kept', static fn(): string => $kept);

        $html = do_shortcode('[zminna_test_kept]');
        remove_shortcode('zminna_test_kept');

        self::assertSame('t 12', $html);
    }

    #[Test]
    public function putsTheValuesIntoAKeptTextOfAMail(): void
    {
        $kept = self::keptTitle();
        reset_phpmailer_instance();

        wp_mail('a@example.org', $kept, 'm');

        $mailer = tests_retrieve_phpmailer_instance();
        self::assertInstanceOf(\MockPHPMailer::class, $mailer);
        $mail = $mailer->get_sent();
        self::assertIsObject($mail);
        self::assertSame('t 12', $mail->subject ?? null);
    }

    /**
     * code makes the subject of a plain mail of the HTML of a title
     */
    #[Test]
    public function putsTheCharactersOfAValueIntoAPlainTextOfAMail(): void
    {
        self::addHooksWithASource('[12]');
        $title = get_the_title(self::factory()->post->create([
            'post_title' => wp_slash('t ' . InMemorySource::tag('quantity')),
        ]));
        reset_phpmailer_instance();

        wp_mail('a@example.org', $title, 'm');

        self::assertSame('t &#x5B;12&#x5D;', $title);
        $mailer = tests_retrieve_phpmailer_instance();
        self::assertInstanceOf(\MockPHPMailer::class, $mailer);
        $mail = $mailer->get_sent();
        self::assertIsObject($mail);
        self::assertSame('t [12]', $mail->subject ?? null);
    }

    #[Test]
    public function putsTheValuesIntoAKeptTextOfAPostThatTheSiteSaves(): void
    {
        $kept = self::keptTitle();

        $post = get_post(wp_insert_post(['post_title' => wp_slash($kept)]));

        self::assertInstanceOf(\WP_Post::class, $post);
        self::assertSame('t 12', $post->post_title);
    }

    /**
     * WordPress prints the data of the stores in the footer before 6.7,
     * and gives it to the filter of the data of a script module since
     */
    #[Test]
    public function putsTheValuesIntoAKeptTextOfTheDataOfAScript(): void
    {
        $this->useEmptyInteractivityStores();
        $kept = self::keptTitle();
        wp_interactivity_state('core/image', [
            'metadata' => ['a1' => ['alt' => $kept]],
        ]);

        if (is_wp_version_compatible('6.7')) {
            $printed = wp_json_encode(apply_filters(
                'script_module_data_@wordpress/interactivity',
                [],
            ));
        } else {
            // WordPress itself prints a link there with a function
            // that it deprecates
            remove_action('wp_footer', 'the_block_template_skip_link');
            ob_start();
            do_action('wp_footer');
            $printed = ob_get_clean();
        }

        self::assertIsString($printed);
        self::assertStringContainsString('"alt":"t 12"', $printed);
    }

    /**
     * @return iterable<string, array{bool, string}>
     */
    public static function isolationsOfTheHookOfQueries(): iterable
    {
        yield 'by default' => [false, '/\At ZmInNa[0-9A-Za-z]+Z\z/'];
        yield 'isolated by the site' => [true, '/\At 12\z/'];
    }

    /**
     * a plugin that logs the queries of the database writes the title
     * of the post beside each. its callback is one of a filter,
     * which may as well render a text for the page,
     * so that it gets the values only on a site that says it does not
     */
    #[Test]
    #[DataProvider('isolationsOfTheHookOfQueries')]
    public function givesTheValuesToACallbackOfAHookThatTheSiteIsolates(
        bool $isIsolated,
        string $pattern,
    ): void {
        if ($isIsolated) {
            add_filter(
                'zminna_isolated_hooks',
                static fn(array $hooks): array => [...$hooks, 'query'],
            );
        }

        self::addHooksWithASource();
        $id = self::factory()->post->create([
            'post_title' => wp_slash('t ' . InMemorySource::tag('quantity')),
        ]);
        /** @var \ArrayObject<int, string> $logged */
        $logged = new \ArrayObject();
        // whether the content runs the query that the plugin logs
        $isLogged = new \ArrayObject([false]);
        add_filter(
            'query',
            static function (string $query) use (
                $id,
                $isLogged,
                $logged,
            ): string {
                if ($isLogged[0] === true) {
                    // the title may run queries of its own
                    $isLogged[0] = false;
                    $logged->append(get_the_title($id));
                    $isLogged[0] = true;
                }

                return $query;
            },
        );
        add_filter(
            'the_content',
            static function (string $content) use ($isLogged): string {
                $isLogged[0] = true;
                self::database()->query('SELECT 1');
                $isLogged[0] = false;

                return $content;
            },
        );

        $content = apply_filters(
            'the_content',
            'c ' . InMemorySource::tag('quantity'),
        );

        self::assertCount(1, $logged);
        self::assertMatchesRegularExpression($pattern, $logged[0] ?? '');
        self::assertSame("<p>c 12</p>\n", $content);
    }

    /**
     * the name of a filter of an add-on may start with `zminna_` as well:
     * it is a display filter like any other, whose callbacks see no value
     */
    #[Test]
    public function replacesTheTagsOfAFilterNamedLikeAHookOfThePublicApi(): void
    {
        add_filter(
            'zminna_display_filters',
            static fn(array $displayFilters): array => [
                ...$displayFilters,
                new DisplayFilter('zminna_shop_card', 10, TextKind::Html),
            ],
        );
        self::addHooksWithASource();
        $seen = null;
        add_filter(
            'zminna_shop_card',
            static function (string $card) use (&$seen): string {
                $seen = $card;

                return $card;
            },
            11,
        );

        $card = apply_filters(
            'zminna_shop_card',
            'c ' . InMemorySource::tag('quantity'),
        );

        self::assertSame('c 12', $card);
        self::assertIsString($seen);
        self::assertMatchesRegularExpression(
            '/\Ac ZmInNa[0-9A-Za-z]+Z\z/',
            $seen,
        );
    }

    /**
     * a plugin or a theme names the texts of its own
     * at any priority of `init`, so they are read at its end
     */
    #[Test]
    public function readsTheNamedTextsAtTheEndOfInitWhileInitRuns(): void
    {
        $reads = self::readsOfNamedTexts();
        $callbacksBefore = self::lastInitCallbacks();

        self::duringInit(static fn() => (new CompositionRoot())->compose());

        self::assertCount(0, $reads->calls);
        $added = array_diff_key(self::lastInitCallbacks(), $callbacksBefore);
        self::assertCount(1, $added);

        foreach ($added as $callback) {
            self::assertIsArray($callback);
            $function = $callback['function'] ?? null;
            self::assertIsCallable($function);
            self::duringInit($function(...));
        }

        self::assertEqualsCanonicalizing(
            ['zminna_display_filters', 'zminna_rest_texts'],
            array_column($reads->calls, 0),
        );
        self::assertCount(1, self::callbacks('the_content', 7));
    }

    /**
     * a theme may register its sources in a callback of `init`
     * that runs after that of a plugin which already asks for a value
     */
    #[Test]
    public function hearsAListenerAddedLaterInInitThanTheFirstRead(): void
    {
        (new CompositionRoot())->compose();
        $tag = InMemorySource::tag('name');
        $early = null;

        $errors = self::triggeredErrors(
            static function () use ($tag, &$early): void {
                $early = self::duringInit(
                    static fn(): string => CompositionRoot::zminna()
                        ->replace($tag, TextKind::PlainText),
                );
            },
        );
        add_action(
            'zminna_register',
            static fn(Registry $registry) => $registry
                ->registerSource(new InMemorySource(['name' => 'rabbit 1'])),
        );

        self::assertSame($tag, $early);
        self::assertSame([E_USER_NOTICE], array_column($errors, 'level'));
        self::assertSame(
            'rabbit 1',
            CompositionRoot::zminna()->replace($tag, TextKind::PlainText),
        );
    }

    #[Test]
    public function readsTheNamedTextsAtOnceAfterInit(): void
    {
        $reads = self::readsOfNamedTexts();

        (new CompositionRoot())->compose();

        self::assertEqualsCanonicalizing(
            ['zminna_display_filters', 'zminna_rest_texts'],
            array_column($reads->calls, 0),
        );
    }

    /**
     * the first active plugin in the order of the README answers.
     * they turn active from the last one to the first,
     * so that each answers once it is active,
     * in a process of the test alone,
     * since PHP drops no function that a plugin declares
     */
    #[Test]
    #[RunInSeparateProcess]
    public function asksTheTranslationPluginsInTheirOrder(): void
    {
        $plugins = require __DIR__ . '/translation-plugins.php';
        self::assertIsArray($plugins);
        add_filter('get_available_languages', static fn(): array => ['uk']);
        $identifiers = [];

        foreach (array_reverse($plugins) as $name => $activate) {
            self::assertIsCallable($activate);
            $activate();
            (new CompositionRoot())->compose();
            $identifiers[$name] = array_map(
                static fn(SiteLocale $siteLocale): string
                    => $siteLocale->locale()->identifier(),
                CompositionRoot::zminna()->locales(),
            );
        }

        self::assertSame(
            [
                'WPML' => ['da-DK'],
                // GTranslate lists no locales, so those of WordPress stand
                'GTranslate' => ['en-US', 'uk'],
                'Weglot' => ['en-US', 'is'],
                'WPGlobus' => ['el'],
                'WP Multilang' => ['fi'],
                'Bogo' => ['bg-BG'],
                'TranslatePress' => ['tr-TR'],
                'Polylang' => ['pl-PL'],
            ],
            $identifiers,
        );
        self::assertSame(
            ['Vary' => 'X-GT-Lang'],
            apply_filters('wp_headers', []),
        );
    }

    #[Test]
    public function announcesAChangeAndWhatDependsOnItOnceEach(): void
    {
        $authorId = self::factory()->user->create();
        $id = self::factory()->post->create(['post_author' => $authorId]);
        $commentId = self::factory()->comment->create([
            'comment_post_ID' => $id,
            'comment_approved' => '1',
        ]);
        $attachmentId = self::factory()->attachment->create([
            'post_parent' => $id,
            'post_mime_type' => 'image/jpeg',
        ]);
        (new CompositionRoot())->compose();
        $announcements = new ActionSpy();
        add_action(
            'zminna_values_changed',
            $announcements->record(...),
            10,
            2,
        );

        update_post_meta($id, 'price', '5');

        self::assertEquals(
            [['post', [new ArgumentSet([
                'id' => (string) $id,
                'meta' => 'price',
            ])]]],
            $announcements->calls,
        );

        $announcements->calls = [];
        wp_update_post(['ID' => $id, 'post_status' => 'private']);

        self::assertCount(1, array_keys(
            array_column($announcements->calls, 0),
            'comment',
            true,
        ));
        $dependents = [
            'comment' => $commentId,
            'user' => $authorId,
            'post' => $attachmentId,
        ];

        foreach ($dependents as $source => $dependentId) {
            self::assertContainsEquals(
                [$source, [new ArgumentSet(['id' => (string) $dependentId])]],
                $announcements->calls,
            );
        }
    }

    #[Test]
    public function showsThePostThatTranslatesTheNamedOne(): void
    {
        [$id] = self::postsGroupedByWpml('mug', 'Tasse');
        add_filter('wpml_current_language', static fn(): string => 'de');
        (new CompositionRoot())->compose();

        $title = get_the_title(self::factory()->post->create([
            'post_title' => "a ((zminna source=post id={$id} field=post_title /))",
        ]));

        self::assertSame('a Tasse', $title);
    }

    #[Test]
    public function announcesBothPostsWhereATranslationIsAdded(): void
    {
        [$id, $germanId] = self::postsGroupedByWpml('mug', 'Tasse');
        add_filter('wpml_current_language', static fn(): string => 'en');
        (new CompositionRoot())->compose();
        $announcements = new ActionSpy();
        add_action(
            'zminna_values_changed',
            $announcements->record(...),
            10,
            2,
        );

        do_action('wpml_translation_update', [
            'type' => 'insert',
            'trid' => 7,
            'element_id' => $germanId,
            'element_type' => 'post_post',
            'context' => 'post',
        ]);

        self::assertEqualsCanonicalizing(
            [['post', [
                new ArgumentSet(['id' => (string) $id]),
                new ArgumentSet(['id' => (string) $germanId]),
            ]]],
            $announcements->calls,
        );
    }

    /**
     * WPML gives the term of the current locale for the ID of another one
     * unless its filter says otherwise
     */
    #[Test]
    public function readsATermThatWpmlWouldReplace(): void
    {
        self::addLanguagesOfWpml();
        add_filter('wpml_current_language', static fn(): string => 'de');
        add_filter('get_term', static function (\WP_Term $term): \WP_Term {
            if (apply_filters('wpml_disable_term_adjust_id', false) !== true) {
                $term->name = 'replaced';
            }

            return $term;
        });
        (new CompositionRoot())->compose();
        $id = self::factory()->tag->create(['name' => 'mugs']);

        $title = get_the_title(self::factory()->post->create([
            'post_title' => "a ((zminna source=term id={$id} field=name /))",
        ]));

        self::assertSame('a mugs', $title);
    }

    /**
     * an import may create posts this way
     */
    #[Test]
    public function announcesAPostCreatedWhileNoCacheIsCleaned(): void
    {
        (new CompositionRoot())->compose();
        $announcements = new ActionSpy();
        add_action(
            'zminna_values_changed',
            $announcements->record(...),
            10,
            2,
        );

        wp_suspend_cache_invalidation();

        try {
            $id = self::factory()->post->create();
        } finally {
            wp_suspend_cache_invalidation(false);
        }

        self::assertContainsEquals(
            ['post', [new ArgumentSet(['id' => (string) $id])]],
            $announcements->calls,
        );
    }

    /**
     * a plugin by its name in `translation-plugins.php`, and its filter
     * for the words that its machine translation leaves as they are
     *
     * @return iterable<string, array{string, string}>
     */
    public static function filtersOfPreservedWords(): iterable
    {
        yield 'Weglot' => ['Weglot', 'weglot_preserve_words_list'];
        yield 'TranslatePress' => [
            'TranslatePress',
            'trp_exclude_words_from_automatic_translation',
        ];
    }

    /**
     * the translation plugin turns active after the hooks are added,
     * as one that WordPress loads later does.
     * the test runs in a process of its own,
     * since PHP drops no function that a plugin declares
     */
    #[Test]
    #[DataProvider('filtersOfPreservedWords')]
    #[RunInSeparateProcess]
    public function keepsTheValuesWithoutWordsFromTranslation(
        string $name,
        string $filter,
    ): void {
        (new CompositionRoot())->compose();
        $plugins = require __DIR__ . '/translation-plugins.php';
        self::assertIsArray($plugins);
        self::assertIsCallable($plugins[$name] ?? null);
        $plugins[$name]();
        add_action(
            'zminna_register',
            static fn(Registry $registry) => $registry->registerSource(
                new InMemorySource(['name' => 'rabbit', 'price' => '1.50']),
            ),
        );

        CompositionRoot::zminna()->replace(
            InMemorySource::tag('name') . InMemorySource::tag('price'),
            TextKind::Html,
        );

        self::assertSame(
            ['brand', '1.50'],
            apply_filters($filter, ['brand']),
        );
    }

    /**
     * a process that runs for long, as one that indexes every post
     * for a search, flushes the cache between the parts of its work.
     * another process may change a row meanwhile,
     * of which no hook of this one tells
     *
     * @param \Closure(): mixed $flush
     */
    #[Test]
    #[DataProvider('flushes')]
    public function readsAValueAnewAfterCodeFlushesTheCacheOfWordPress(
        \Closure $flush,
    ): void {
        (new CompositionRoot())->compose();
        $wpdb = self::database();
        $id = self::factory()->post->create(['post_title' => 'old']);
        $tag = "((zminna source=post id={$id} field=post_title /))";
        $shown = static fn(): mixed => apply_filters('the_content', $tag);

        self::assertSame("<p>old</p>\n", $shown());

        $wpdb->update($wpdb->posts, ['post_title' => 'new'], ['ID' => $id]);

        self::assertSame("<p>old</p>\n", $shown());

        $flush();

        self::assertSame("<p>new</p>\n", $shown());
    }

    /**
     * @return iterable<string, array{\Closure(): mixed}>
     */
    public static function flushes(): iterable
    {
        yield 'of the memory alone' => [wp_cache_flush_runtime(...)];
        yield 'of the whole cache' => [wp_cache_flush(...)];
    }

    /**
     * records each run of the filters of the display filters
     * and of the texts of the REST API by its name,
     * and leaves what they pass as it is
     */
    private static function readsOfNamedTexts(): ActionSpy
    {
        $reads = new ActionSpy();
        $record = static function (array $entries) use ($reads): array {
            $reads->record(current_filter());

            return $entries;
        };
        add_filter('zminna_display_filters', $record);
        add_filter('zminna_rest_texts', $record);

        return $reads;
    }

    /**
     * the callbacks of `init` at its last priority, by their keys
     *
     * @return array<mixed>
     */
    private static function lastInitCallbacks(): array
    {
        return self::callbacks('init', PHP_INT_MAX);
    }

    /**
     * the callbacks of the hook at the priority, by their keys
     *
     * @return array<mixed>
     */
    private static function callbacks(string $hookName, int $priority): array
    {
        $hooks = $GLOBALS['wp_filter'];
        self::assertIsArray($hooks);
        $hook = $hooks[$hookName] ?? null;
        self::assertInstanceOf(\WP_Hook::class, $hook);

        $callbacks = $hook->callbacks[$priority] ?? [];
        self::assertIsArray($callbacks);

        return $callbacks;
    }

    /**
     * a post in english and the german one that translates it,
     * grouped by filters that answer as those of WPML do
     *
     * @return array{int, int}
     */
    private static function postsGroupedByWpml(
        string $title,
        string $germanTitle,
    ): array {
        $ids = [
            self::factory()->post->create(['post_title' => $title]),
            self::factory()->post->create(['post_title' => $germanTitle]),
        ];
        self::addLanguagesOfWpml();
        add_filter(
            'wpml_element_trid',
            static fn(mixed $trid, mixed $id): mixed
                => in_array($id, $ids, true) ? 7 : $trid,
            10,
            2,
        );
        add_filter('wpml_get_element_translations', static fn(): array => [
            'en' => (object) ['element_id' => $ids[0]],
            'de' => (object) ['element_id' => $ids[1]],
        ]);

        return $ids;
    }

    /**
     * has the filter of WPML give a site in english and german
     */
    private static function addLanguagesOfWpml(): void
    {
        add_filter('wpml_active_languages', static fn(): array => [
            'en' => ['language_code' => 'en', 'default_locale' => 'en_US'],
            'de' => ['language_code' => 'de', 'default_locale' => 'de_DE'],
        ]);
    }

    /**
     * adds the hooks of the plugin, with a source of one value
     */
    private static function addHooksWithASource(string $value = '12'): void
    {
        (new CompositionRoot())->compose();
        add_action(
            'zminna_register',
            static fn(Registry $registry) => $registry
                ->registerSource(new InMemorySource(['quantity' => $value])),
        );
    }

    /**
     * the title of a post as a callback of its filter reads it,
     * with a placeholder in place of its tag,
     * which code may keep, as in a cache
     */
    private static function keptTitle(): string
    {
        self::addHooksWithASource();
        $kept = null;
        add_filter(
            'the_title',
            static function (string $title) use (&$kept): string {
                $kept = $title;

                return $title;
            },
        );

        get_the_title(self::factory()->post->create([
            'post_title' => wp_slash('t ' . InMemorySource::tag('quantity')),
        ]));

        self::assertIsString($kept);
        self::assertMatchesRegularExpression(
            '/\At ZmInNa[0-9A-Za-z]+Z\z/',
            $kept,
        );

        return $kept;
    }

    private static function renderedTitle(int $id, string $restContext): mixed
    {
        $request = new \WP_REST_Request('GET', '/wp/v2/posts/' . $id);
        $request->set_param('context', $restContext);
        $data = rest_do_request($request)->get_data();
        self::assertIsArray($data);
        self::assertIsArray($data['title'] ?? null);

        return $data['title']['rendered'] ?? null;
    }
}
