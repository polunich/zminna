<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Harness;

use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Locale\Application\CoreLocale;
use Polunich\Zminna\Locale\Application\DeterminePageLocale;
use Polunich\Zminna\Locale\Application\SiteLocales;
use Polunich\Zminna\Locale\Application\TranslationPlugin\Plugins;
use Polunich\Zminna\Locale\Application\TranslationPlugin\ShownValues;
use Polunich\Zminna\Locale\Infrastructure\WordPressCoreTranslations;
use Polunich\Zminna\Locale\Infrastructure\WordPressFailureReports as LocaleWordPressFailureReports;
use Polunich\Zminna\Locale\Infrastructure\WordPressHooks as LocaleWordPressHooks;
use Polunich\Zminna\Locale\Infrastructure\WordPressWrongUseReports as LocaleWordPressWrongUseReports;
use Polunich\Zminna\Placeholder\Application\Placeholders;
use Polunich\Zminna\Placeholder\Domain\Meaning;
use Polunich\Zminna\Placeholder\Domain\SiteTag;
use Polunich\Zminna\Placeholder\Infrastructure\WordPressSigningKey;
use Polunich\Zminna\Replacement\Application\DisplayFilters;
use Polunich\Zminna\Replacement\Application\Finding\TagFinder;
use Polunich\Zminna\Replacement\Application\HookCall\FilterCallback;
use Polunich\Zminna\Replacement\Application\HookCall\IsolatedHooks;
use Polunich\Zminna\Replacement\Application\HookCall\OpenCalls;
use Polunich\Zminna\Replacement\Application\Interactivity\InteractivityTexts;
use Polunich\Zminna\Replacement\Application\Replacer\LatePlaceholderReplacer;
use Polunich\Zminna\Replacement\Application\Replacer\PlaceholderReplacer;
use Polunich\Zminna\Replacement\Application\Replacer\Replacer;
use Polunich\Zminna\Replacement\Application\Replacer\TagReplacer;
use Polunich\Zminna\Replacement\Application\Replacer\TagResolver;
use Polunich\Zminna\Replacement\Application\Replacer\WrittenCharacterReferences;
use Polunich\Zminna\Replacement\Application\Report\Notification;
use Polunich\Zminna\Replacement\Application\TagDisplay\Policy;
use Polunich\Zminna\Replacement\Application\TagDisplay\ServedRequest;
use Polunich\Zminna\Replacement\Application\TextSink\TextAttributes;
use Polunich\Zminna\Replacement\Application\TextSink\TextSinks;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Replacement\Infrastructure\HookCall\EditRequests;
use Polunich\Zminna\Replacement\Infrastructure\HookCall\WordPressHookCalls;
use Polunich\Zminna\Replacement\Infrastructure\TagDisplay\WordPressCurrentUser;
use Polunich\Zminna\Replacement\Infrastructure\TagDisplay\WordPressServedRequest as ReplacementWordPressServedRequest;
use Polunich\Zminna\Replacement\Infrastructure\TextSink\WordPressTextSinkFinder;
use Polunich\Zminna\Replacement\Infrastructure\WordPressFailureReports as ReplacementWordPressFailureReports;
use Polunich\Zminna\Replacement\Infrastructure\WordPressHooks as ReplacementWordPressHooks;
use Polunich\Zminna\Replacement\Infrastructure\WordPressHtmlEscaper;
use Polunich\Zminna\Replacement\Infrastructure\WordPressWrongUseReports as ReplacementWordPressWrongUseReports;
use Polunich\Zminna\Shared\Application\ExtensionCalls;
use Polunich\Zminna\Shared\Infrastructure\WordPressCurrentHooks;
use Polunich\Zminna\Shared\Infrastructure\WordPressLifecycle;
use Polunich\Zminna\Shared\Infrastructure\WordPressRuntimeCache;
use Polunich\Zminna\Shared\Infrastructure\WordPressSites;
use Polunich\Zminna\Source\Application\Reading\FormatResult;
use Polunich\Zminna\Source\Application\Reading\Reader;
use Polunich\Zminna\Source\Application\Reading\RequestData;
use Polunich\Zminna\Source\Application\Registry\FormatterDeclarations;
use Polunich\Zminna\Source\Application\Registry\RegisteredEntries;
use Polunich\Zminna\Source\Infrastructure\WordPressFailureReports;
use Polunich\Zminna\Source\Infrastructure\WordPressHooks;
use Polunich\Zminna\Source\Infrastructure\WordPressServedRequest;
use Polunich\Zminna\Source\Infrastructure\WordPressWrongUseReports;
use Polunich\Zminna\Tag\Domain\Scanner\Scanner;
use Polunich\Zminna\Tests\Extensions;
use Polunich\Zminna\Tests\Integration\ActionSpy;
use Polunich\Zminna\Tests\Integration\Source\Application\InMemorySource;

/**
 * does around each test and each class of tests
 * what `WP_UnitTestCase_Base` of wp-phpunit 7.2.0
 * (`includes/abstract-testcase.php`) does for the tests of a plugin.
 * the resets that it makes only under `WP_RUN_CORE_TESTS`
 * serve the tests of WordPress core and are left out,
 * and so are its expectations of deprecations:
 * `phpunit.xml.dist` fails a run on any deprecation, notice or warning.
 *
 * on WordPress 6.5 the tests install wp-phpunit 6.5,
 * whose `WP_UnitTestCase_Base` cannot serve:
 * its `set_up()` calls `expectDeprecated()`,
 * which calls `PHPUnit\Util\Test::parseTestMethodAnnotations()`,
 * absent from PHPUnit 12
 */
abstract class WordPressTestCase extends TestCase
{
    /**
     * the groups of the object cache that the test library shares
     * across the sites of a network, as `flush_cache()` adds them
     */
    private const GLOBAL_CACHE_GROUPS = [
        'blog-details',
        'blog-id-cache',
        'blog-lookup',
        'blog_meta',
        'global-posts',
        'networks',
        'network-queries',
        'sites',
        'site-details',
        'site-options',
        'site-queries',
        'site-transient',
        'theme_files',
        'rss',
        'users',
        'user-queries',
        'user_meta',
        'useremail',
        'userlogins',
        'userslugs',
    ];

    /**
     * the globals that a test starts without:
     * those that `WP_UnitTestCase_Base` empties,
     * such as those of the loop and of the current screen,
     * and `comment`, which the loop of comments sets
     * and `get_comment()` reads when it is given no comment
     */
    private const RESET_GLOBALS = [
        'post',
        'id',
        'authordata',
        'currentday',
        'currentmonth',
        'page',
        'pages',
        'multipage',
        'more',
        'numpages',
        'current_screen',
        'taxnow',
        'typenow',
        'comment',
        'comment_alt',
        'comment_depth',
        'comment_thread_alt',
        'in_comment_loop',
        'wp_sitemaps',
        'wp_stylesheet_path',
        'wp_template_path',
    ];

    private static ?\WP_UnitTest_Factory $factory = null;

    /**
     * the hooks before the first test, which every test ends with
     *
     * @var array{
     *     wp_filter: array<string, \WP_Hook>,
     *     wp_actions: mixed,
     *     wp_filters: mixed,
     *     wp_current_filter: mixed,
     * }|null
     */
    private static ?array $hooks = null;

    /**
     * the rows of the table of options from before the first class of tests,
     * by name, or null until that class starts
     *
     * @var array<string, \stdClass>|null
     */
    private static ?array $options = null;

    /**
     * the super admins of the network before the first class of tests
     */
    private static mixed $superAdmins = null;

    /**
     * the registered meta keys and their hooks
     * before the objects of each class of tests, by class
     *
     * @var array<
     *     class-string,
     *     array{keys: mixed, hooks: array<string, \WP_Hook>},
     * >
     */
    private static array $metaBeforeClass = [];

    /**
     * what puts the values into the answers that each reader of a test gets,
     * by the reader
     *
     * @var \WeakMap<Reader, LatePlaceholderReplacer>|null
     */
    private static ?\WeakMap $latePlaceholderReplacers = null;

    /**
     * @var array{keys: mixed, hooks: array<string, \WP_Hook>}|null
     */
    private ?array $metaBeforeTest = null;

    /**
     * the locale of the site and of its controller of translations
     * before the test, or null before `setUp()`
     *
     * @var array{locale: mixed, translationLocale: string}|null
     */
    private ?array $localeBeforeTest = null;

    /**
     * the filters that the base class adds around the test, by hook
     *
     * @var array<string, list<\Closure>>
     */
    private array $filters = [];

    /**
     * the Interactivity API of WordPress before a test
     * that asked for empty stores
     */
    private ?\WP_Interactivity_API $interactivityApi = null;

    /**
     * starts the class of tests from the data of a fresh install,
     * and commits the objects that it shares across its tests
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        $wpdb = self::database();
        $wpdb->suppress_errors = false;
        $wpdb->show_errors = true;
        $wpdb->db_connect();
        ini_set('display_errors', '1');

        if (self::$options === null) {
            $rows = self::optionRows();

            if ($rows !== []) {
                self::$options = $rows;
                self::$superAdmins = is_multisite()
                    ? get_site_option('site_admins', null)
                    : null;
            }
        }

        _delete_all_data();
        self::flushCache();

        self::$metaBeforeClass[static::class] = self::metaState();
        static::createSharedObjects(self::factory());

        $wpdb->query('COMMIT;');
    }

    /**
     * deletes the data of the class of tests,
     * and restores the options and the meta keys it began with
     */
    public static function tearDownAfterClass(): void
    {
        if (isset(self::$metaBeforeClass[static::class])) {
            self::restoreMetaState(self::$metaBeforeClass[static::class]);
            unset(self::$metaBeforeClass[static::class]);
        }

        self::flushCache();
        _delete_all_data();
        self::restoreOptions();
        self::flushCache();

        self::database()->query('COMMIT;');

        parent::tearDownAfterClass();
    }

    protected function setUp(): void
    {
        parent::setUp();

        set_time_limit(0);
        self::$latePlaceholderReplacers = null;

        if (self::$hooks === null) {
            self::$hooks = self::hookState();
        }

        $this->metaBeforeTest = self::metaState();

        $_GET = [];
        $_POST = [];
        $_REQUEST = [];
        self::flushCache();

        $this->localeBeforeTest = [
            'locale' => $GLOBALS['locale'] ?? null,
            'translationLocale' => \WP_Translation_Controller::get_instance()
                ->get_locale(),
        ];

        $this->startTransaction();
        $this->addFilter(
            'wp_die_handler',
            static fn(): \Closure => self::throwOnDie(...),
        );
        $this->addFilter(
            'wp_hash_password_options',
            static function (array $options, string $algorithm): array {
                if ($algorithm === PASSWORD_BCRYPT) {
                    $options['cost'] = 5;
                }

                return $options;
            },
            1,
            2,
        );
    }

    protected function tearDown(): void
    {
        global $wp_the_query, $wp_query, $wp;

        self::database()->query('ROLLBACK');

        if (wp_using_ext_object_cache()) {
            self::flushCache();
        }

        if (is_multisite()) {
            while (ms_is_switched()) {
                restore_current_blog();
            }
        }

        $wp_the_query = new \WP_Query();
        $wp_query = $wp_the_query;
        $wp = new \WP();

        foreach (self::RESET_GLOBALS as $name) {
            $GLOBALS[$name] = null;
        }

        self::unregisterAllMetaKeys();
        remove_theme_support('html5');
        $this->removeFilters();
        self::restoreHookState();

        if ($this->metaBeforeTest !== null) {
            self::restoreMetaState($this->metaBeforeTest);
        }

        wp_set_current_user(0);

        if ($this->localeBeforeTest !== null) {
            self::restoreLocale($this->localeBeforeTest);
        }

        $lazyLoader = wp_metadata_lazyloader();
        $lazyLoader->reset_queue('term');
        $lazyLoader->reset_queue('comment');
        // @phpstan-ignore argument.type (a queue that the stubs omit)
        $lazyLoader->reset_queue('blog');

        \WP_Style_Engine_CSS_Rules_Store::remove_all_stores();

        if ($this->interactivityApi !== null) {
            $GLOBALS['wp_interactivity'] = $this->interactivityApi;
            $this->interactivityApi = null;
        }

        // the next test that reaches the REST API builds its own server,
        // as the base class of the REST tests of WordPress has it
        $GLOBALS['wp_rest_server'] = null;

        parent::tearDown();
    }

    /**
     * the factory of the test library,
     * which builds posts, terms, comments, users and sites
     */
    protected static function factory(): \WP_UnitTest_Factory
    {
        return self::$factory ??= new \WP_UnitTest_Factory();
    }

    /**
     * has WordPress count the action `init` as one that has not fired,
     * up to the end of the test
     */
    protected static function rewindBeforeInit(): void
    {
        $actions = $GLOBALS['wp_actions'];
        self::assertIsArray($actions);
        unset($actions['init']);
        $GLOBALS['wp_actions'] = $actions;
    }

    /**
     * what the call gives while WordPress runs the action `init`
     *
     * @template T
     *
     * @param \Closure(): T $call
     *
     * @return T
     */
    protected static function duringInit(\Closure $call): mixed
    {
        $currentFilters = $GLOBALS['wp_current_filter'];
        self::assertIsArray($currentFilters);
        $GLOBALS['wp_current_filter'] = [...$currentFilters, 'init'];

        try {
            return $call();
        } finally {
            $GLOBALS['wp_current_filter'] = $currentFilters;
        }
    }

    /**
     * the errors that the call triggers, in their order.
     * they do not reach PHPUnit, so that a test expects a notice
     * of `_doing_it_wrong()` or a warning of `wp_trigger_error()`
     * without failing on it
     *
     * @return list<array{level: int, message: string}>
     */
    protected static function triggeredErrors(\Closure $call): array
    {
        $errors = [];
        set_error_handler(
            static function (int $level, string $message) use (&$errors): bool {
                $errors[] = ['level' => $level, 'message' => $message];

                return true;
            },
        );

        try {
            $call();
        } finally {
            restore_error_handler();
        }

        return $errors;
    }

    /**
     * records the arguments of each call of the action,
     * such as `wp_trigger_error_run`,
     * which `wp_trigger_error()` fires with `WP_DEBUG`
     */
    protected static function reportsOf(string $action): ActionSpy
    {
        $spy = new ActionSpy();
        add_action($action, $spy->record(...), 10, 3);

        return $spy;
    }

    /**
     * the database object of WordPress, `$wpdb`
     *
     * @throws \LogicException when WordPress is not loaded
     */
    protected static function database(): \wpdb
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;

        if (!$wpdb instanceof \wpdb) {
            throw new \LogicException('WordPress is not loaded.');
        }

        return $wpdb;
    }

    /**
     * how many queries the call sends to the database
     * where the object cache holds the options of the site alone
     */
    protected static function queryCount(\Closure $call): int
    {
        wp_cache_flush();
        wp_load_alloptions();
        $formerCount = self::database()->num_queries;
        $call();

        return self::database()->num_queries - $formerCount;
    }

    /**
     * makes the call while the database fails at the queries
     * whose SQL holds the text, and gives what the call returns
     *
     * @template T
     *
     * @param \Closure(): T $call
     *
     * @return T
     */
    protected static function withBrokenQueries(
        string $text,
        \Closure $call,
    ): mixed {
        $break = static fn(string $query): string
            => str_contains($query, $text)
                ? 'SELECT 1 FROM zminna_missing_table'
                : $query;
        add_filter('query', $break);
        $suppressed = self::database()->suppress_errors();

        try {
            return $call();
        } finally {
            self::database()->suppress_errors($suppressed);
            remove_filter('query', $break);
        }
    }

    /**
     * creates the objects that every test of the class reads;
     * the base class commits them before the first test
     * and deletes them after the last
     */
    protected static function createSharedObjects(
        \WP_UnitTest_Factory $factory,
    ): void {}

    /**
     * opens the transaction that `tearDown()` rolls back,
     * and makes the tables that the test creates or drops temporary,
     * since a statement that creates or drops a table
     * ends a transaction in MySQL
     */
    private function startTransaction(): void
    {
        $wpdb = self::database();
        $wpdb->query('SET autocommit = 0;');
        $wpdb->query('START TRANSACTION;');

        $this->addFilter(
            'query',
            static fn(string $query): string => self::temporaryQuery(
                $query,
                'CREATE TABLE',
                'CREATE TEMPORARY TABLE',
            ),
        );
        $this->addFilter(
            'query',
            static fn(string $query): string => self::temporaryQuery(
                $query,
                'DROP TABLE',
                'DROP TEMPORARY TABLE',
            ),
        );
    }

    private static function temporaryQuery(
        string $query,
        string $statement,
        string $temporaryStatement,
    ): string {
        $trimmed = trim($query);

        if (!str_starts_with($trimmed, $statement)) {
            return $query;
        }

        return substr_replace(
            $trimmed,
            $temporaryStatement,
            0,
            strlen($statement),
        );
    }

    /**
     * throws in place of the end of the request that `wp_die()` makes,
     * so that a test stops there
     *
     * @param string|array<string, mixed> $args
     *
     * @throws \WPDieException always
     */
    private static function throwOnDie(
        mixed $message,
        mixed $title = '',
        string|array $args = [],
    ): never {
        if (is_wp_error($message)) {
            $message = $message->get_error_message();
        }

        if (!is_scalar($message)) {
            $message = '0';
        }

        $code = is_array($args) && is_numeric($args['response'] ?? null)
            ? (int) $args['response']
            : 0;

        throw new \WPDieException((string) $message, $code);
    }

    private function addFilter(
        string $hook,
        \Closure $callback,
        int $priority = 10,
        int $acceptedArguments = 1,
    ): void {
        add_filter($hook, $callback, $priority, $acceptedArguments);
        $this->filters[$hook][] = $callback;
    }

    private function removeFilters(): void
    {
        foreach ($this->filters as $hook => $callbacks) {
            foreach ($callbacks as $callback) {
                remove_filter($hook, $callback);
            }
        }

        $this->filters = [];
    }

    /**
     * skips the test where the version of WordPress is lower
     */
    protected static function skipBeforeWordPress(string $version): void
    {
        if (!is_wp_version_compatible($version)) {
            self::markTestSkipped("the test needs WordPress {$version}.");
        }
    }

    /**
     * skips the test on a single site,
     * for a test of what only a network has
     */
    protected static function skipWithoutNetwork(): void
    {
        if (!is_multisite()) {
            self::markTestSkipped('the test needs a network.');
        }
    }

    /**
     * skips the test where the extension intl is loaded,
     * for a test of what a host without it shows
     */
    protected static function skipWithIntl(): void
    {
        if (extension_loaded('intl')) {
            self::markTestSkipped('the test needs PHP without intl.');
        }
    }

    /**
     * @param array{locale: mixed, translationLocale: string} $locale
     */
    private static function restoreLocale(array $locale): void
    {
        if ($locale['locale'] === null) {
            unset($GLOBALS['locale']);
        } else {
            $GLOBALS['locale'] = $locale['locale'];
        }

        \WP_Translation_Controller::get_instance()
            ->set_locale($locale['translationLocale']);
    }

    /**
     * empties the object cache and declares again the groups
     * that the test library shares across the sites of a network
     */
    private static function flushCache(): void
    {
        global $wp_object_cache;

        wp_cache_flush_runtime();

        if (
            is_object($wp_object_cache)
            && method_exists($wp_object_cache, '__remoteset')
        ) {
            $wp_object_cache->__remoteset();
        }

        wp_cache_flush();
        wp_cache_add_global_groups(self::GLOBAL_CACHE_GROUPS);
        wp_cache_add_non_persistent_groups(['counts', 'plugins', 'theme_json']);
    }

    /**
     * @return array{
     *     wp_filter: array<string, \WP_Hook>,
     *     wp_actions: mixed,
     *     wp_filters: mixed,
     *     wp_current_filter: mixed,
     * }
     */
    private static function hookState(): array
    {
        return [
            'wp_filter' => self::clonedHooks(
                self::registeredHooks(),
                static fn(): bool => true,
            ),
            'wp_actions' => $GLOBALS['wp_actions'],
            'wp_filters' => $GLOBALS['wp_filters'],
            'wp_current_filter' => $GLOBALS['wp_current_filter'],
        ];
    }

    private static function restoreHookState(): void
    {
        if (self::$hooks === null) {
            return;
        }

        $GLOBALS['wp_filter'] = self::clonedHooks(
            self::$hooks['wp_filter'],
            static fn(): bool => true,
        );
        $GLOBALS['wp_actions'] = self::$hooks['wp_actions'];
        $GLOBALS['wp_filters'] = self::$hooks['wp_filters'];
        $GLOBALS['wp_current_filter'] = self::$hooks['wp_current_filter'];
    }

    /**
     * the registered meta keys and the hooks of meta,
     * which a registration of a meta key adds
     *
     * @return array{keys: mixed, hooks: array<string, \WP_Hook>}
     */
    private static function metaState(): array
    {
        return [
            'keys' => $GLOBALS['wp_meta_keys'] ?? [],
            'hooks' => self::clonedHooks(
                self::registeredHooks(),
                self::isMetaHook(...),
            ),
        ];
    }

    /**
     * @param array{keys: mixed, hooks: array<string, \WP_Hook>} $state
     */
    private static function restoreMetaState(array $state): void
    {
        $GLOBALS['wp_meta_keys'] = $state['keys'];
        $hooks = self::registeredHooks();

        foreach (array_keys($hooks) as $name) {
            if (self::isMetaHook($name)) {
                unset($hooks[$name]);
            }
        }

        foreach ($state['hooks'] as $name => $hook) {
            $hooks[$name] = clone($hook);
        }

        $GLOBALS['wp_filter'] = $hooks;
    }

    private static function isMetaHook(string $name): bool
    {
        return preg_match(
            '/^(?:sanitize|auth)_.+_meta_|^default_.+_metadata$/',
            $name,
        ) === 1;
    }

    /**
     * the hooks of `$wp_filter`, by name
     *
     * @return array<string, \WP_Hook>
     *
     * @throws \LogicException when `$wp_filter` holds anything but hooks
     */
    private static function registeredHooks(): array
    {
        $wpFilter = $GLOBALS['wp_filter'] ?? [];

        if (!is_array($wpFilter)) {
            throw new \LogicException('$wp_filter is not an array.');
        }

        $hooks = [];

        foreach ($wpFilter as $name => $hook) {
            if (!$hook instanceof \WP_Hook) {
                throw new \LogicException(
                    sprintf('the hook "%s" is not a WP_Hook.', $name),
                );
            }

            $hooks[(string) $name] = $hook;
        }

        return $hooks;
    }

    /**
     * a clone of each hook whose name the filter accepts
     *
     * @param array<string, \WP_Hook> $hooks
     * @param \Closure(string): bool $accepts
     *
     * @return array<string, \WP_Hook>
     */
    private static function clonedHooks(array $hooks, \Closure $accepts): array
    {
        $clones = [];

        foreach ($hooks as $name => $hook) {
            if ($accepts($name)) {
                $clones[$name] = clone($hook);
            }
        }

        return $clones;
    }

    /**
     * unregisters every meta key of `$wp_meta_keys`,
     * by object type, subtype and key, as WordPress keeps them
     */
    private static function unregisterAllMetaKeys(): void
    {
        $keysByType = $GLOBALS['wp_meta_keys'] ?? null;

        if (!is_array($keysByType)) {
            return;
        }

        foreach ($keysByType as $objectType => $keysBySubtype) {
            if (!is_array($keysBySubtype)) {
                continue;
            }

            foreach ($keysBySubtype as $subtype => $keys) {
                if (!is_array($keys)) {
                    continue;
                }

                foreach (array_keys($keys) as $key) {
                    unregister_meta_key(
                        (string) $objectType,
                        (string) $key,
                        (string) $subtype,
                    );
                }
            }
        }
    }

    /**
     * the rows of the table of options, by name.
     * no rows mean that the query failed,
     * since an installed site always has options
     *
     * @return array<string, \stdClass>
     */
    private static function optionRows(): array
    {
        $wpdb = self::database();
        $results = $wpdb->get_results(
            "SELECT option_name, option_value, autoload FROM {$wpdb->options}",
        );
        $rows = [];

        foreach (is_array($results) ? $results : [] as $row) {
            if (
                $row instanceof \stdClass
                && is_string($row->option_name ?? null)
            ) {
                $rows[$row->option_name] = $row;
            }
        }

        return $rows;
    }

    /**
     * restores the rows of the table of options,
     * and the super admins of the network,
     * to those before the first class of tests:
     * a class commits the options it changes around its tests
     */
    private static function restoreOptions(): void
    {
        if (self::$options === null) {
            return;
        }

        $wpdb = self::database();
        $currentRows = self::optionRows();
        $addedRows = array_diff_key($currentRows, self::$options);

        foreach (array_keys($addedRows) as $name) {
            $wpdb->delete($wpdb->options, ['option_name' => $name]);
        }

        foreach (self::$options as $name => $row) {
            if (
                isset($currentRows[$name])
                && (array) $currentRows[$name] === (array) $row
            ) {
                continue;
            }

            $wpdb->replace($wpdb->options, (array) $row);
        }

        if (self::$superAdmins !== null) {
            update_site_option('site_admins', self::$superAdmins);
        }
    }

    protected static function coreLocale(): CoreLocale
    {
        return new CoreLocale(self::coreTranslations());
    }

    protected static function coreTranslations(): WordPressCoreTranslations
    {
        return new WordPressCoreTranslations(
            new LocaleWordPressFailureReports(),
            new WordPressSites(),
        );
    }

    /**
     * a reader of the sources and the formatters that listeners register,
     * without a built-in one, in the locales of WordPress
     * without a translation plugin.
     * a replacer of its own puts the values into the texts
     * that its sources and its formatters give,
     * until `replacer()` makes one that reads through it
     */
    protected static function reader(): Reader
    {
        $latePlaceholderReplacer = new LatePlaceholderReplacer();
        $lifecycle = new WordPressLifecycle();
        $hooks = new WordPressHooks(new WordPressCurrentHooks());
        $wrongUseReports = new WordPressWrongUseReports();
        $failureReports = new WordPressFailureReports();
        $coreTranslations = self::coreTranslations();
        $registeredEntries = new RegisteredEntries(
            $lifecycle,
            $hooks,
            Extensions::calls(),
            $wrongUseReports,
            $failureReports,
            [],
        );
        $servedRequest = new WordPressServedRequest();

        $reader = new Reader(
            $registeredEntries,
            new RequestData($servedRequest, $hooks, $wrongUseReports),
            new FormatResult(
                $registeredEntries,
                new FormatterDeclarations($failureReports),
                $hooks,
                $wrongUseReports,
                $failureReports,
                $latePlaceholderReplacer,
            ),
            new DeterminePageLocale(
                new Plugins([], Extensions::calls()),
                new SiteLocales(
                    new Plugins([], Extensions::calls()),
                    $coreTranslations,
                    new LocaleWordPressHooks(),
                    new LocaleWordPressWrongUseReports(),
                    new WordPressSites(),
                ),
                new CoreLocale($coreTranslations),
                new LocaleWordPressHooks(),
                new LocaleWordPressWrongUseReports(),
                new WordPressSites(),
            ),
            new Plugins([], Extensions::calls()),
            new WordPressSites(),
            $failureReports,
            $latePlaceholderReplacer,
            new WordPressRuntimeCache(),
        );
        self::$latePlaceholderReplacers ??= new \WeakMap();
        self::$latePlaceholderReplacers[$reader] = $latePlaceholderReplacer;
        $latePlaceholderReplacer->setPlaceholderReplacer(new PlaceholderReplacer(
            self::placeholders(),
            self::textSinks(),
            new TagResolver(
                $reader,
                new WordPressSites(),
                self::replacementHooks(),
                new WordPressHtmlEscaper(),
                new ShownValues(new Plugins([], Extensions::calls())),
            ),
            new ReplacementWordPressFailureReports(),
            new WrittenCharacterReferences(),
        ));

        return $reader;
    }

    protected static function replacementHooks(): ReplacementWordPressHooks
    {
        return new ReplacementWordPressHooks();
    }

    /**
     * a replacer that reads through the reader,
     * in the request that WordPress serves unless another is given
     */
    protected static function replacer(
        Reader $reader,
        ?OpenCalls $openCalls = null,
        ShownValues $shownValues = new ShownValues(new Plugins(
            [],
            new ExtensionCalls(new WordPressCurrentHooks()),
        )),
        ?ServedRequest $servedRequest = null,
        ?Placeholders $placeholders = null,
    ): Replacer {
        $tagDisplayPolicy = self::currentRequest($servedRequest);
        $placeholders ??= self::placeholders();
        $textSinks = self::textSinks();
        $tagResolver = new TagResolver(
            $reader,
            new WordPressSites(),
            self::replacementHooks(),
            new WordPressHtmlEscaper(),
            $shownValues,
        );
        $placeholderReplacer = new PlaceholderReplacer(
            $placeholders,
            $textSinks,
            $tagResolver,
            new ReplacementWordPressFailureReports(),
            new WrittenCharacterReferences(),
        );
        (self::$latePlaceholderReplacers[$reader] ?? null)
            ?->setPlaceholderReplacer($placeholderReplacer);

        return new Replacer(
            $tagDisplayPolicy,
            $openCalls ?? self::openFrames($tagDisplayPolicy),
            new WordPressSites(),
            $placeholders,
            new TagReplacer(
                new TagFinder($textSinks),
                $tagResolver,
                $placeholders,
            ),
            $placeholderReplacer,
        );
    }

    /**
     * makes the hook the filter of a text of HTML that the replacer serves,
     * as a display filter is: each call opens at its start,
     * sets its tags aside at the priority 1 and closes at its end
     */
    protected static function addDisplayFilter(
        Replacer $replacer,
        string $hook,
    ): void {
        $end = new FilterCallback(
            $hook,
            TextKind::Html,
            static fn(FilterCallback $callback, mixed $text): mixed
                => $replacer->end($callback, $text, new Notification()),
        );
        $replacer->endBy($end);
        add_filter($hook, new FilterCallback(
            $hook,
            TextKind::Html,
            static function (
                FilterCallback $callback,
                mixed $text,
            ) use ($replacer): mixed {
                $replacer->start($callback);

                return $text;
            },
        ), PHP_INT_MIN);
        add_filter($hook, new FilterCallback(
            $hook,
            TextKind::Html,
            static fn(FilterCallback $callback, mixed $text): mixed
                => is_string($text)
                    ? $replacer->setAside($callback, $text)
                    : $text,
        ), 1);
        add_filter($hook, $end, PHP_INT_MAX);
    }

    /**
     * finds the text sinks of an HTML text by the tag processor of WordPress
     */
    protected static function textSinks(): TextSinks
    {
        return new TextSinks(new WordPressTextSinkFinder(
            self::textAttributes(),
            new ReplacementWordPressFailureReports(),
            self::interactivityTexts(),
        ));
    }

    /**
     * the placeholders signed with the key of the site
     */
    protected static function placeholders(): Placeholders
    {
        return new Placeholders(
            new WordPressSigningKey(),
            new WordPressRuntimeCache(),
        );
    }

    /**
     * the calls of the filters that run on the call stack
     */
    protected static function openFrames(
        ?Policy $tagDisplayPolicy = null,
    ): OpenCalls {
        $wrongUseReports = new ReplacementWordPressWrongUseReports();

        return new OpenCalls(
            new WordPressHookCalls(
                new IsolatedHooks(
                    self::replacementHooks(),
                    $wrongUseReports,
                    new DisplayFilters(
                        self::replacementHooks(),
                        $wrongUseReports,
                    ),
                ),
                new EditRequests(new WordPressCurrentUser()),
            ),
            $tagDisplayPolicy ?? self::currentRequest(),
        );
    }

    /**
     * the texts of the Interactivity API that show a value,
     * as the filter of the site leaves them
     */
    protected static function interactivityTexts(): InteractivityTexts
    {
        return new InteractivityTexts(
            new WordPressLifecycle(),
            self::replacementHooks(),
            new ReplacementWordPressWrongUseReports(),
        );
    }

    /**
     * the attributes that show a value,
     * as the filter of the site leaves them
     */
    protected static function textAttributes(): TextAttributes
    {
        return new TextAttributes(
            new WordPressLifecycle(),
            self::replacementHooks(),
            new ReplacementWordPressWrongUseReports(),
        );
    }

    /**
     * adds a callback that removes itself from the hook while it runs,
     * as code adds one for a single call.
     * WordPress then passes over the priority that follows,
     * where the callback was the only one of its priority
     * and a callback of a lower priority stays, which is added as well
     */
    protected static function addCallbackThatRemovesItself(
        string $hook,
        int $priority,
    ): void {
        $once = static function (
            mixed $value = null,
        ) use (&$once, $hook, $priority): mixed {
            remove_filter($hook, $once, $priority);

            return $value;
        };
        add_filter(
            $hook,
            static fn(mixed $value = null): mixed => $value,
            $priority - 1,
        );
        add_filter($hook, $once, $priority);
    }

    /**
     * gives WordPress stores of the Interactivity API without data
     * until the end of the test: the stores of a request only grow,
     * and each test would read what the tests before it left there
     */
    protected function useEmptyInteractivityStores(): void
    {
        $current = wp_interactivity();
        $this->interactivityApi ??= $current;
        // the callbacks by which WordPress prints the data,
        // since 6.7 and before it
        remove_filter(
            'script_module_data_@wordpress/interactivity',
            [$current, 'filter_script_module_interactivity_data'],
        );
        remove_action('wp_footer', [$current, 'print_client_interactivity_data']);
        $GLOBALS['wp_interactivity'] = new \WP_Interactivity_API();
        wp_interactivity()->add_hooks();
    }

    /**
     * the placeholder that stands for the value of the tag
     * of `InMemorySource` with the key, on the current site
     */
    protected static function valuePlaceholder(string $key): string
    {
        return self::placeholders()->of(Meaning::value(new SiteTag(
            (new Scanner())->tags(InMemorySource::tag($key))[0],
            get_current_blog_id(),
        )));
    }

    /**
     * the policy that decides what a text shows in place of its tags,
     * with the filter of the site;
     * the request is the one that WordPress serves unless another is given
     */
    protected static function currentRequest(
        ?ServedRequest $servedRequest = null,
    ): Policy {
        $currentUser = new WordPressCurrentUser();

        return new Policy(
            $servedRequest ?? new ReplacementWordPressServedRequest(
                new EditRequests($currentUser),
                $currentUser,
                new WordPressSites(),
            ),
            self::replacementHooks(),
            new ReplacementWordPressWrongUseReports(),
        );
    }

    /**
     * the text trimmed after the number of characters,
     * as WordPress trims it in a locale where it does not count words
     */
    protected static function trimmedToCharacters(
        string $text,
        int $length,
        string $more,
    ): string {
        $trimmed = self::characterCounted(
            static fn(): string => wp_trim_words($text, $length, $more),
        );
        self::assertIsString($trimmed);

        return $trimmed;
    }

    /**
     * what the callback gives while WordPress counts characters
     *
     * @param \Closure(): mixed $callback
     */
    protected static function characterCounted(\Closure $callback): mixed
    {
        $locale = $GLOBALS['wp_locale'];
        self::assertInstanceOf(\WP_Locale::class, $locale);
        $type = $locale->word_count_type;
        $locale->word_count_type = 'characters_excluding_spaces';

        try {
            return $callback();
        } finally {
            $locale->word_count_type = $type;
        }
    }
}
