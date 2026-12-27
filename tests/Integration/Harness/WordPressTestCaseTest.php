<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Harness;

use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\Attributes\Test;

/**
 * the isolation that the base class gives each test:
 * what one test writes, hooks, registers or sets,
 * the next one does not see.
 * each check depends on the test that leaves the state behind,
 * so that it runs after it
 */
final class WordPressTestCaseTest extends WordPressTestCase
{
    /**
     * the ID of a post that the class commits after its cleanup,
     * which the next class does not see (`WordPressTestCaseAfterClassTest`)
     */
    public const LEFT_POST_ID = 999999;

    /**
     * the globals that a test starts without:
     * those that `WP_UnitTestCase_Base` of wp-phpunit 7.2.0 empties,
     * and `comment`
     */
    private const LOOP_GLOBALS = [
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

    private static int $sharedPostId = 0;

    private static int $classAdminId = 0;

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();

        wp_insert_post([
            'import_id' => self::LEFT_POST_ID,
            'post_title' => 'left after the cleanup',
        ]);
        self::database()->query('COMMIT;');
    }

    protected static function createSharedObjects(
        \WP_UnitTest_Factory $factory,
    ): void {
        self::$sharedPostId = $factory->post->create([
            'post_title' => 'shared',
        ]);
        register_meta('post', 'zminna_shared', ['type' => 'string']);
        update_option('blogname', 'changed by a class');
        add_option('zminna_class_option', 'added by a class');
        self::$classAdminId = $factory->user->create([
            'user_login' => 'class_admin',
        ]);
        grant_super_admin(self::$classAdminId);
    }

    #[Test]
    public function seesThePostItWrites(): int
    {
        $id = self::factory()->post->create(['post_title' => 'written']);
        update_post_meta($id, 'quantity', '100');

        self::assertSame('written', get_the_title($id));

        return $id;
    }

    #[Test]
    #[Depends('seesThePostItWrites')]
    public function startsWithoutThePostOfTheTestBefore(int $id): void
    {
        $wpdb = self::database();

        self::assertNull(get_post($id));
        self::assertSame('', get_post_meta($id, 'quantity', true));
        self::assertSame(
            '0',
            $wpdb->get_var($wpdb->prepare(
                'SELECT COUNT(*) FROM %i WHERE ID = %d',
                $wpdb->posts,
                $id,
            )),
        );
    }

    #[Test]
    public function createsAndDropsATableInsideTheTransaction(): int
    {
        $wpdb = self::database();
        $id = self::factory()->post->create();

        $table = $wpdb->prefix . 'zminna_probe';
        $wpdb->query("CREATE TABLE {$table} (id INT)");
        $wpdb->query("INSERT INTO {$table} VALUES (1)");
        $count = $wpdb->get_var("SELECT COUNT(*) FROM {$table}");
        $wpdb->query("DROP TABLE {$table}");

        self::assertSame('1', $count);

        return $id;
    }

    #[Test]
    #[Depends('createsAndDropsATableInsideTheTransaction')]
    public function startsWithoutThePostOfATestThatCreatedATable(int $id): void
    {
        self::assertNull(get_post($id));
    }

    #[Test]
    public function queuesTheMetaOfATerm(): int
    {
        $id = self::factory()->term->create();

        wp_metadata_lazyloader()->queue_objects('term', [$id]);

        self::assertNotFalse(has_filter('get_term_metadata'));

        return $id;
    }

    #[Test]
    #[Depends('queuesTheMetaOfATerm')]
    public function loadsNoMetaOfTheTermsOfTheTestBefore(int $earlierId): void
    {
        $id = self::factory()->term->create();

        $loadedIds = self::idsWithLoadedMeta(
            'term',
            $id,
            static fn(): mixed => get_term_meta($id, 'quantity', true),
        );

        self::assertContains($id, $loadedIds);
        self::assertNotContains($earlierId, $loadedIds);
    }

    #[Test]
    public function queuesTheMetaOfAComment(): int
    {
        $id = self::factory()->comment->create();

        wp_metadata_lazyloader()->queue_objects('comment', [$id]);

        self::assertNotFalse(has_filter('get_comment_metadata'));

        return $id;
    }

    #[Test]
    #[Depends('queuesTheMetaOfAComment')]
    public function loadsNoMetaOfTheCommentsOfTheTestBefore(
        int $earlierId,
    ): void {
        $id = self::factory()->comment->create();

        $loadedIds = self::idsWithLoadedMeta(
            'comment',
            $id,
            static fn(): mixed => get_comment_meta($id, 'quantity', true),
        );

        self::assertContains($id, $loadedIds);
        self::assertNotContains($earlierId, $loadedIds);
    }

    #[Test]
    public function queuesTheMetaOfASite(): int
    {
        self::skipWithoutNetwork();
        $id = self::factory()->blog->create();

        // @phpstan-ignore argument.type (a queue that the stubs omit, 'blog')
        wp_metadata_lazyloader()->queue_objects('blog', [$id]);

        self::assertNotFalse(has_filter('get_blog_metadata'));

        return $id;
    }

    #[Test]
    #[Depends('queuesTheMetaOfASite')]
    public function loadsNoMetaOfTheSitesOfTheTestBefore(int $earlierId): void
    {
        $id = self::factory()->blog->create();

        $loadedIds = self::idsWithLoadedMeta(
            'blog',
            $id,
            static fn(): mixed => get_site_meta($id, 'quantity', true),
        );

        self::assertContains($id, $loadedIds);
        self::assertNotContains($earlierId, $loadedIds);
    }

    #[Test]
    public function runsTheFilterItAdds(): void
    {
        add_filter('the_title', 'strrev');
        register_meta('post', 'zminna_registered', ['type' => 'string']);

        self::assertSame('nettirw', apply_filters('the_title', 'written'));
    }

    #[Test]
    #[Depends('runsTheFilterItAdds')]
    public function startsWithoutTheFilterOfTheTestBefore(): void
    {
        self::assertFalse(has_filter('the_title', 'strrev'));
        self::assertFalse(
            registered_meta_key_exists('post', 'zminna_registered'),
        );
    }

    #[Test]
    public function fillsTheRequestData(): void
    {
        $_GET['zminna'] = '1';
        $_POST['zminna'] = '1';
        $_REQUEST['zminna'] = '1';

        self::assertSame('1', $_REQUEST['zminna']);
    }

    #[Test]
    #[Depends('fillsTheRequestData')]
    public function startsWithoutTheRequestDataOfTheTestBefore(): void
    {
        self::assertSame([], $_GET);
        self::assertSame([], $_POST);
        self::assertSame([], $_REQUEST);
    }

    #[Test]
    public function setsTheGlobalsOfTheLoopAndTheQuery(): void
    {
        foreach (self::LOOP_GLOBALS as $name) {
            $GLOBALS[$name] = 'set by a test';
        }

        [$wpQuery, $wpTheQuery, $wp] = self::queryGlobals();

        $wpQuery->set('zminna', '1');
        $wpTheQuery->set('zminna', '1');
        $wp->set_query_var('zminna', '1');

        self::assertSame('1', get_query_var('zminna'));
    }

    #[Test]
    #[Depends('setsTheGlobalsOfTheLoopAndTheQuery')]
    public function startsWithoutTheGlobalsOfTheLoopAndTheQuery(): void
    {
        foreach (self::LOOP_GLOBALS as $name) {
            self::assertNull($GLOBALS[$name] ?? null, $name);
        }

        [$wpQuery, $wpTheQuery, $wp] = self::queryGlobals();

        self::assertSame($wpTheQuery, $wpQuery);
        self::assertSame('', $wpQuery->get('zminna'));
        self::assertSame([], $wp->query_vars);
    }

    #[Test]
    public function addsThemeSupportForHtml5(): void
    {
        add_theme_support('html5', ['script']);

        self::assertTrue(current_theme_supports('html5'));
    }

    #[Test]
    #[Depends('addsThemeSupportForHtml5')]
    public function startsWithoutThemeSupportForHtml5(): void
    {
        self::assertFalse(current_theme_supports('html5'));
    }

    #[Test]
    public function addsARuleOfStyle(): void
    {
        $store = \WP_Style_Engine_CSS_Rules_Store::get_store('zminna');
        self::assertNotNull($store);

        $store->add_rule('.zminna');

        self::assertArrayHasKey(
            'zminna',
            \WP_Style_Engine_CSS_Rules_Store::get_stores(),
        );
    }

    #[Test]
    #[Depends('addsARuleOfStyle')]
    public function startsWithoutTheRulesOfStyleOfTheTestBefore(): void
    {
        self::assertArrayNotHasKey(
            'zminna',
            \WP_Style_Engine_CSS_Rules_Store::get_stores(),
        );
    }

    #[Test]
    public function addsARouteOfTheRestApi(): void
    {
        $server = rest_get_server();

        register_rest_route('zminna-test/v1', '/route', [
            'methods' => 'GET',
            'callback' => static fn(): array => [],
            'permission_callback' => '__return_true',
        ]);

        self::assertArrayHasKey('/zminna-test/v1/route', $server->get_routes());
    }

    #[Test]
    #[Depends('addsARouteOfTheRestApi')]
    public function startsWithoutTheRoutesOfTheRestApiOfTheTestBefore(): void
    {
        self::assertArrayNotHasKey(
            '/zminna-test/v1/route',
            rest_get_server()->get_routes(),
        );
    }

    #[Test]
    public function changesTheLocale(): void
    {
        $GLOBALS['locale'] = 'de_DE';

        self::assertSame('de_DE', get_locale());
    }

    #[Test]
    #[Depends('changesTheLocale')]
    public function startsWithTheLocaleOfTheSite(): void
    {
        self::assertSame('en_US', get_locale());
    }

    #[Test]
    public function changesTheLocaleOfTheTranslations(): void
    {
        \WP_Translation_Controller::get_instance()->set_locale('de_DE');

        self::assertSame(
            'de_DE',
            \WP_Translation_Controller::get_instance()->get_locale(),
        );
    }

    #[Test]
    #[Depends('changesTheLocaleOfTheTranslations')]
    public function startsWithTheLocaleOfTheTranslationsOfTheSite(): void
    {
        self::assertSame(
            'en_US',
            \WP_Translation_Controller::get_instance()->get_locale(),
        );
    }

    #[Test]
    public function switchesToAnotherSite(): void
    {
        self::skipWithoutNetwork();
        $id = self::factory()->blog->create();

        switch_to_blog($id);

        self::assertTrue(ms_is_switched());
    }

    #[Test]
    #[Depends('switchesToAnotherSite')]
    public function startsOnTheMainSite(): void
    {
        self::assertFalse(ms_is_switched());
        self::assertSame(get_main_site_id(), get_current_blog_id());
    }

    #[Test]
    public function keepsTheSharedObjectsForEveryTest(): void
    {
        self::assertSame('shared', get_the_title(self::$sharedPostId));
    }

    #[Test]
    public function keepsTheOptionsOfTheClassForEveryTest(): void
    {
        self::assertSame('changed by a class', get_option('blogname'));
        self::assertSame(
            'added by a class',
            get_option('zminna_class_option'),
        );
    }

    #[Test]
    public function keepsTheMetaKeysOfTheClass(): void
    {
        self::assertTrue(
            registered_meta_key_exists('post', 'zminna_shared'),
        );
    }

    #[Test]
    #[Depends('keepsTheMetaKeysOfTheClass')]
    public function keepsTheMetaKeysOfTheClassForTheNextTest(): void
    {
        self::assertTrue(
            registered_meta_key_exists('post', 'zminna_shared'),
        );
    }

    #[Test]
    public function stopsATestAtWpDie(): void
    {
        $this->expectException(\WPDieException::class);
        $this->expectExceptionMessage('stopped.');

        wp_die('stopped.');
    }

    #[Test]
    public function logsInAUser(): void
    {
        wp_set_current_user(self::factory()->user->create());

        self::assertTrue(is_user_logged_in());
    }

    #[Test]
    #[Depends('logsInAUser')]
    public function startsLoggedOutAfterATestThatLogsIn(): void
    {
        self::assertSame(0, get_current_user_id());
    }

    /**
     * the last test of the class.
     * it leaves the super admins from before the class in the object cache:
     * the cleanup after the class would take them for restored
     * if it did not empty the cache first
     */
    #[Test]
    public function revokesTheSuperAdminOfTheClass(): void
    {
        self::skipWithoutNetwork();

        revoke_super_admin(self::$classAdminId);

        self::assertSame(['admin'], get_super_admins());
    }

    /**
     * `$wp_query`, `$wp_the_query` and `$wp`
     *
     * @return array{\WP_Query, \WP_Query, \WP}
     */
    private static function queryGlobals(): array
    {
        $wpQuery = $GLOBALS['wp_query'];
        $wpTheQuery = $GLOBALS['wp_the_query'];
        $wp = $GLOBALS['wp'];
        self::assertInstanceOf(\WP_Query::class, $wpQuery);
        self::assertInstanceOf(\WP_Query::class, $wpTheQuery);
        self::assertInstanceOf(\WP::class, $wp);

        return [$wpQuery, $wpTheQuery, $wp];
    }

    /**
     * the IDs of the objects whose meta WordPress loads
     * once the object is queued for lazy loading
     * and the read asks for its meta
     *
     * @param 'term'|'comment'|'blog' $type
     * @param \Closure(): mixed $read
     *
     * @return list<int>
     */
    private static function idsWithLoadedMeta(
        string $type,
        int $id,
        \Closure $read,
    ): array {
        $loadedIds = [];
        add_filter(
            "update_{$type}_metadata_cache",
            static function (
                mixed $check,
                array $ids,
            ) use (&$loadedIds): mixed {
                $loadedIds = [...$loadedIds, ...$ids];

                return $check;
            },
            10,
            2,
        );

        // @phpstan-ignore argument.type (a queue that the stubs omit, 'blog')
        wp_metadata_lazyloader()->queue_objects($type, [$id]);
        $read();

        return array_values(array_filter($loadedIds, is_int(...)));
    }
}
