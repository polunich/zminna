<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Replacement\Infrastructure\TagDisplay;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Replacement\Application\DisplayFilters;
use Polunich\Zminna\Replacement\Application\Report\Notification;
use Polunich\Zminna\Replacement\Application\TagDisplay\Policy;
use Polunich\Zminna\Replacement\Application\Trimming\DropCutPlaceholder;
use Polunich\Zminna\Replacement\Domain\DisplayFilter;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Replacement\Infrastructure\HookCall\EditRequests;
use Polunich\Zminna\Replacement\Infrastructure\TagDisplay\WordPressCurrentUser;
use Polunich\Zminna\Replacement\Infrastructure\TagDisplay\WordPressServedRequest;
use Polunich\Zminna\Replacement\Infrastructure\WordPressHooks;
use Polunich\Zminna\Replacement\Infrastructure\WordPressPostTitles;
use Polunich\Zminna\Replacement\Infrastructure\WordPressWordTrimming;
use Polunich\Zminna\Replacement\Infrastructure\WordPressWrongUseReports;
use Polunich\Zminna\Replacement\Presentation\Hook\DisplayFilterCallbacks;
use Polunich\Zminna\Replacement\Presentation\Hook\WordTrimmingCallbacks;
use Polunich\Zminna\Shared\Infrastructure\WordPressSites;
use Polunich\Zminna\Source\Application\Registry\Registry;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;
use Polunich\Zminna\Tests\Integration\Source\Application\InMemorySource;

/**
 * the requests that WordPress serves for the admin,
 * which keep the tags as written
 */
final class WordPressServedRequestTest extends WordPressTestCase
{
    /**
     * a shortcode that renders the text of an extension,
     * which it replaces as HTML
     */
    private const EXTENSION_SHORTCODE = 'zminna_test_extension';

    /**
     * a display filter of a plain text
     */
    private const PLAIN_TEXT_FILTER = 'test_plain_text';

    /**
     * what the entries of `$_SERVER` and `$_REQUEST` and the global
     * that the tests set held before the test, each null where unset;
     * null before `setUp()`
     *
     * @var array{
     *     referer: mixed,
     *     https: mixed,
     *     refererField: mixed,
     *     pagenow: mixed,
     * }|null
     */
    private ?array $before = null;

    private InMemorySource $source;

    private bool $servesRestRequest = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->before = [
            'referer' => $_SERVER['HTTP_REFERER'] ?? null,
            'https' => $_SERVER['HTTPS'] ?? null,
            'refererField' => $_REQUEST['_wp_http_referer'] ?? null,
            'pagenow' => $GLOBALS['pagenow'] ?? null,
        ];
        $currentUser = new WordPressCurrentUser();
        $servedRequest = new WordPressServedRequest(
            new EditRequests($currentUser),
            $currentUser,
            new WordPressSites(),
            fn(): bool => $this->servesRestRequest,
        );
        $hooks = new WordPressHooks();
        $wrongUseReports = new WordPressWrongUseReports();
        $reader = self::reader();
        $replacer = self::replacer($reader, servedRequest: $servedRequest);
        (new WordTrimmingCallbacks(new DropCutPlaceholder(
            self::placeholders(),
            new WordPressWordTrimming(),
        )))->addHooks();
        add_filter(
            'zminna_display_filters',
            static fn(array $displayFilters): array => [
                ...$displayFilters,
                new DisplayFilter(
                    self::PLAIN_TEXT_FILTER,
                    10,
                    TextKind::PlainText,
                ),
            ],
        );
        (new DisplayFilterCallbacks(
            new DisplayFilters($hooks, $wrongUseReports),
            $replacer,
            $reader,
            new WordPressPostTitles(),
            $wrongUseReports,
        ))->addHooks();
        $this->source = new InMemorySource(['quantity' => '12']);
        add_action(
            'zminna_register',
            function (Registry $registry): void {
                $registry->registerSource($this->source);
            },
        );
        add_shortcode(
            self::EXTENSION_SHORTCODE,
            static fn(): string => $replacer->replace(
                'extension ' . InMemorySource::tag('quantity'),
                TextKind::Html,
                new Notification(),
            ),
        );
        wp_set_current_user(
            self::factory()->user->create(['role' => 'editor']),
        );
    }

    protected function tearDown(): void
    {
        remove_shortcode(self::EXTENSION_SHORTCODE);
        self::restore(
            $_SERVER,
            'HTTP_REFERER',
            $this->before['referer'] ?? null,
        );
        self::restore($_SERVER, 'HTTPS', $this->before['https'] ?? null);
        self::restore(
            $_REQUEST,
            '_wp_http_referer',
            $this->before['refererField'] ?? null,
        );
        $GLOBALS['pagenow'] = $this->before['pagenow'] ?? null;

        parent::tearDown();
    }

    #[Test]
    public function showsTheValuesOnTheSite(): void
    {
        $post = self::publish();

        self::assertSame('t 12', get_the_title($post));
    }

    #[Test]
    public function keepsTheTagsOfThePostTextOnAPageOfTheAdmin(): void
    {
        $post = self::publish();
        set_current_screen('edit-post');

        self::assertSame(self::title(), get_the_title($post));
        self::assertSame(
            self::title(),
            apply_filters('single_post_title', $post->post_title, $post),
        );
        self::assertSame(
            "<p>c " . InMemorySource::tag('quantity') . "</p>\n",
            self::content($post),
        );
        self::assertSame(
            'e ' . InMemorySource::tag('quantity'),
            get_the_excerpt($post),
        );
    }

    /**
     * the screen of the admin that the request shows, or null on the site,
     * and the plain text that the display filter returns there
     *
     * @return iterable<string, array{?string, string}>
     */
    public static function plainTexts(): iterable
    {
        yield 'on the site' => [null, '12'];
        yield 'on a page of the admin' => [
            'edit-post',
            InMemorySource::tag('quantity'),
        ];
    }

    #[Test]
    #[DataProvider('plainTexts')]
    public function keepsTheTagsOfADisplayFilterOfTheSiteOnlyInTheAdmin(
        ?string $screen,
        string $expected,
    ): void {
        if ($screen !== null) {
            set_current_screen($screen);
        }

        self::assertSame(
            $expected,
            apply_filters(
                self::PLAIN_TEXT_FILTER,
                InMemorySource::tag('quantity'),
            ),
        );
    }

    #[Test]
    public function readsNoValueForAQueryOnAPageOfTheAdmin(): void
    {
        $id = self::publish()->ID;
        set_current_screen('edit-post');

        $query = new \WP_Query(['post__in' => [$id]]);

        self::assertCount(1, $query->posts);
        self::assertSame([], $this->source->lookups);
    }

    /**
     * a call that keeps the tags is handed no value
     * by an extension text inside it
     */
    #[Test]
    public function keepsTheTagsOfAnExtensionTextInTheContentOnAPageOfTheAdmin(
    ): void {
        $post = self::publish([
            'post_content' => '[' . self::EXTENSION_SHORTCODE . ']',
        ]);
        set_current_screen('edit-post');

        self::assertSame(
            'extension ' . InMemorySource::tag('quantity') . "\n",
            self::content($post),
        );
    }

    /**
     * a menu item without a title of its own takes the title of its post
     * through `the_title`, on the site and in the admin
     */
    #[Test]
    public function keepsTheTagOfAMenuItemOnlyInTheAdmin(): void
    {
        $post = self::publish();
        $menuId = wp_create_nav_menu('main');
        self::assertIsInt($menuId);
        $itemId = wp_update_nav_menu_item($menuId, 0, [
            'menu-item-type' => 'post_type',
            'menu-item-object' => 'post',
            'menu-item-object-id' => $post->ID,
            'menu-item-status' => 'publish',
        ]);
        self::assertIsInt($itemId);

        $onTheSite = wp_setup_nav_menu_item(self::post($itemId));
        set_current_screen('nav-menus');
        $inTheAdmin = wp_setup_nav_menu_item(self::post($itemId));

        self::assertSame('t 12', $onTheSite->title ?? null);
        self::assertSame(self::title(), $inTheAdmin->title ?? null);
    }

    #[Test]
    public function showsTheValuesInACronJobOfAPageOfTheAdmin(): void
    {
        $post = self::publish();
        set_current_screen('edit-post');
        add_filter('wp_doing_cron', '__return_true');

        self::assertSame('t 12', get_the_title($post));
    }

    #[Test]
    public function showsTheValuesWhereAFormIsHandled(): void
    {
        $post = self::publish();
        set_current_screen('edit-post');
        $GLOBALS['pagenow'] = 'admin-post.php';

        self::assertSame('t 12', get_the_title($post));
    }

    #[Test]
    #[DataProvider('adminReferers')]
    public function keepsTheTagsInAjaxThatAPageOfTheAdminMakes(
        string $scheme,
        ?string $refererField,
    ): void {
        $post = self::publish();
        self::serveAjax();
        $_SERVER['HTTP_REFERER'] = set_url_scheme(
            admin_url('edit.php'),
            $scheme,
        );

        if ($refererField !== null) {
            $_REQUEST['_wp_http_referer'] = $refererField;
        }

        self::assertSame(self::title(), get_the_title($post));
    }

    /**
     * the scheme of the referer, a page of the admin,
     * and the field of a form that names the path of that page, or null
     *
     * @return iterable<string, array{string, ?string}>
     */
    public static function adminReferers(): iterable
    {
        yield 'http' => ['http', null];
        yield 'https' => ['https', null];
        yield 'with the field of a form' => ['http', '/wp-admin/edit.php'];
    }

    /**
     * the scheme and the host of an address are case-insensitive,
     * and the referer may write them in another case
     * than the address of WordPress
     */
    #[Test]
    public function keepsTheTagsInAjaxOfAnAdminWhoseAddressHasCapitals(): void
    {
        $post = self::publish();
        self::serveAjax();
        update_option('siteurl', strtoupper(home_url()) . '/Blog');
        $_SERVER['HTTP_REFERER'] = home_url('/Blog/wp-admin/edit.php');

        self::assertSame(self::title(), get_the_title($post));
    }

    /**
     * in a request over HTTPS, WordPress gives the addresses of the admin
     * the scheme `https`
     */
    #[Test]
    public function keepsTheTagsInAjaxOfAnAdminServedOverHttps(): void
    {
        $post = self::publish();
        self::serveAjax();
        $_SERVER['HTTPS'] = 'on';
        self::assertStringStartsWith('https://', admin_url());
        $_SERVER['HTTP_REFERER'] = admin_url('edit.php');

        self::assertSame(self::title(), get_the_title($post));
    }

    #[Test]
    #[DataProvider('otherAjax')]
    public function showsTheValuesInOtherAjax(
        string $role,
        ?string $referer,
    ): void {
        $post = self::publish();
        wp_set_current_user(self::factory()->user->create(['role' => $role]));
        self::serveAjax();
        unset($_SERVER['HTTP_REFERER']);

        if ($referer !== null) {
            $_SERVER['HTTP_REFERER'] = strtr($referer, [
                '{admin}' => admin_url(),
                '{home}' => home_url('/'),
            ]);
        }

        self::assertSame('t 12', get_the_title($post));
    }

    /**
     * a user who cannot edit posts, on a page of the admin;
     * and a user who can, on pages of the site,
     * on the admin of another host and with no referer.
     * `{admin}` and `{home}` stand for the addresses
     * of the admin and of the site
     *
     * @return iterable<string, array{string, ?string}>
     */
    public static function otherAjax(): iterable
    {
        yield 'subscriber' => ['subscriber', '{admin}edit.php'];
        yield 'page of the site' => ['editor', '{home}?p=1'];
        yield 'page of the site with the admin in its query' => [
            'editor',
            '{home}?from={admin}edit.php',
        ];
        yield 'admin of another host' => [
            'editor',
            'http://other.example/wp-admin/edit.php',
        ];
        yield 'no referer' => ['editor', null];
    }

    /**
     * the request for a page of the site that a link of the admin opens
     * names the admin as its referer
     */
    #[Test]
    public function showsTheValuesOnAPageThatTheAdminLinksTo(): void
    {
        $post = self::publish();
        $_SERVER['HTTP_REFERER'] = admin_url('edit.php');

        self::assertSame('t 12', get_the_title($post));
    }

    /**
     * an AJAX request that a page of the admin of one site makes
     * may read the posts of another site of the network,
     * which the user can edit as well
     */
    #[Test]
    public function keepsTheTagsOfAnotherSiteInAjaxOfAPageOfTheAdmin(): void
    {
        self::skipWithoutNetwork();
        $userId = get_current_user_id();
        $siteId = self::factory()->blog->create();
        add_user_to_blog($siteId, $userId, 'editor');
        self::serveAjax();
        $_SERVER['HTTP_REFERER'] = admin_url('edit.php');

        switch_to_blog($siteId);

        try {
            $title = get_the_title(self::publish());
        } finally {
            restore_current_blog();
        }

        self::assertSame(self::title(), $title);
    }

    #[Test]
    public function keepsTheTagsInTheRestResponsesOfTheEditContext(): void
    {
        $post = self::publish();
        $this->servesRestRequest = true;

        $data = self::responseData('GET', $post->ID, ['context' => 'edit']);

        self::assertSame(
            self::title(),
            self::at($data, 'title', 'rendered'),
        );
        self::assertSame(
            "<p>c " . InMemorySource::tag('quantity') . "</p>\n",
            self::at($data, 'content', 'rendered'),
        );
        self::assertSame([], $this->source->lookups);
    }

    /**
     * a page of the site may dispatch a REST request
     * through `rest_do_request()` while it renders,
     * and reads in the context `edit` what the block editor reads
     */
    #[Test]
    public function keepsTheTagsInTheEditContextOutsideARestRequest(): void
    {
        $post = self::publish();

        $data = self::responseData('GET', $post->ID, ['context' => 'edit']);

        self::assertSame(
            self::title(),
            self::at($data, 'title', 'rendered'),
        );
        self::assertSame([], $this->source->lookups);
    }

    /**
     * a cron job that reads a post in the context `edit`
     * for a user who can edit posts reads what the block editor reads
     */
    #[Test]
    public function keepsTheTagsInTheEditContextOfACronJob(): void
    {
        $post = self::publish();
        add_filter('wp_doing_cron', '__return_true');

        $data = self::responseData('GET', $post->ID, ['context' => 'edit']);

        self::assertSame(
            self::title(),
            self::at($data, 'title', 'rendered'),
        );
    }

    /**
     * any client may send the parameter `context` to any route,
     * and a route of a plugin may answer it
     * without the check that the routes of WordPress make:
     * they give the context `edit` only to a user who can edit the post
     */
    #[Test]
    #[DataProvider('readersOfARouteOfAPlugin')]
    public function showsTheValuesInTheEditContextOfAUserWhoEditsNothing(
        ?string $role,
    ): void {
        $post = self::publish();
        wp_set_current_user(
            $role === null
                ? 0
                : self::factory()->user->create(['role' => $role]),
        );
        $this->servesRestRequest = true;
        rest_get_server();
        register_rest_route('zminna-test/v1', '/titles/(?P<id>\\d+)', [
            'methods' => 'GET',
            'permission_callback' => '__return_true',
            'callback' => static fn(\WP_REST_Request $request): string
                => get_the_title(self::int($request['id'])),
        ]);

        $request = new \WP_REST_Request(
            'GET',
            '/zminna-test/v1/titles/' . $post->ID,
        );
        $request->set_query_params(['context' => 'edit']);

        self::assertSame('t 12', rest_do_request($request)->get_data());
    }

    /**
     * the role of a user who edits no posts,
     * or null for a visitor who is not logged in
     *
     * @return iterable<string, array{?string}>
     */
    public static function readersOfARouteOfAPlugin(): iterable
    {
        yield 'visitor' => [null];
        yield 'subscriber' => ['subscriber'];
    }

    #[Test]
    public function showsTheValuesInTheRestResponsesOfTheViewContext(): void
    {
        $post = self::publish();
        $this->servesRestRequest = true;

        $data = self::responseData('GET', $post->ID, ['context' => 'view']);

        self::assertSame('t 12', self::at($data, 'title', 'rendered'));
    }

    /**
     * a save answers in the context `edit`,
     * from which the block editor reads the post
     */
    #[Test]
    public function keepsTheTagInTheResponseOfASave(): void
    {
        $post = self::publish();
        $this->servesRestRequest = true;

        $data = self::responseData('POST', $post->ID, [
            'title' => 'new ' . InMemorySource::tag('quantity'),
        ]);

        self::assertSame(
            'new ' . InMemorySource::tag('quantity'),
            self::at($data, 'title', 'rendered'),
        );
    }

    #[Test]
    public function keepsTheTagsOfABatchInTheEditContext(): void
    {
        $post = self::publish();
        $this->servesRestRequest = true;
        $request = new \WP_REST_Request('POST', '/batch/v1');
        $request->set_body_params(['requests' => [[
            'method' => 'PUT',
            'path' => '/wp/v2/posts/' . $post->ID,
            'body' => ['title' => 'new ' . InMemorySource::tag('quantity')],
        ]]]);

        $data = rest_do_request($request)->get_data();

        self::assertSame(
            'new ' . InMemorySource::tag('quantity'),
            self::at($data, 'responses', 0, 'body', 'title', 'rendered'),
        );
    }

    /**
     * a callback of a request may dispatch another one
     * and put its answer into that of the outer request
     */
    #[Test]
    public function keepsTheTagsInARequestInsideOneOfTheEditContext(): void
    {
        $post = self::publish();
        $other = self::publish([
            'post_title' => 'u ' . InMemorySource::tag('quantity'),
        ]);
        $this->servesRestRequest = true;
        $isDispatched = false;
        $inner = null;
        $titleAfter = null;
        add_filter(
            'rest_prepare_post',
            static function (mixed $response) use (
                $post,
                $other,
                &$isDispatched,
                &$inner,
                &$titleAfter,
            ): mixed {
                if (!$isDispatched) {
                    $isDispatched = true;
                    $inner = rest_do_request(new \WP_REST_Request(
                        'GET',
                        '/wp/v2/posts/' . $other->ID,
                    ))->get_data();
                    $titleAfter = get_the_title($post);
                }

                return $response;
            },
        );

        $outer = self::responseData('GET', $post->ID, ['context' => 'edit']);

        self::assertSame(
            'u ' . InMemorySource::tag('quantity'),
            self::at($inner, 'title', 'rendered'),
        );
        self::assertSame(self::title(), self::at($outer, 'title', 'rendered'));
        self::assertSame(self::title(), $titleAfter);
    }

    /**
     * a plugin may render post text in the filters
     * that run before and after the callbacks of a request
     */
    #[Test]
    public function keepsTheTagsForTheFiltersAroundTheCallbacks(): void
    {
        $post = self::publish();
        $this->servesRestRequest = true;
        $titles = [];
        add_filter(
            'rest_request_before_callbacks',
            static function (mixed $response) use ($post, &$titles): mixed {
                $titles['before'] = get_the_title($post);

                return $response;
            },
            0,
        );
        add_filter(
            'rest_request_after_callbacks',
            static function (mixed $response) use ($post, &$titles): mixed {
                $titles['after'] = get_the_title($post);

                return $response;
            },
            1000,
        );

        self::responseData('GET', $post->ID, ['context' => 'edit']);

        self::assertSame(
            ['before' => self::title(), 'after' => self::title()],
            $titles,
        );
    }

    /**
     * a request whose callback throws ends
     * without the filters after its callbacks:
     * the request that dispatched it is the innermost again
     */
    #[Test]
    public function forgetsARequestThatAnErrorStopped(): void
    {
        $post = self::publish();
        $other = self::publish();
        $this->servesRestRequest = true;
        $isDispatched = false;
        $titleAfter = null;
        add_filter(
            'rest_prepare_post',
            static function (mixed $response, \WP_Post $prepared) use (
                $post,
                $other,
                &$isDispatched,
                &$titleAfter,
            ): mixed {
                if ($prepared->ID === $other->ID) {
                    throw new \RuntimeException('stopped.');
                }

                if (!$isDispatched) {
                    $isDispatched = true;

                    try {
                        rest_do_request(new \WP_REST_Request(
                            'GET',
                            '/wp/v2/posts/' . $other->ID,
                        ));
                    } catch (\RuntimeException) {
                    }

                    $titleAfter = get_the_title($post);
                }

                return $response;
            },
            10,
            2,
        );

        self::responseData('GET', $post->ID, ['context' => 'edit']);

        self::assertSame(self::title(), $titleAfter);
        self::assertSame('t 12', get_the_title($post));
    }

    #[Test]
    public function showsTheValuesAfterARequestOfThePageThatAnErrorStopped(
    ): void {
        $post = self::publish();
        $request = new \WP_REST_Request('GET', '/wp/v2/posts/' . $post->ID);
        $request->set_query_params(['context' => 'edit']);
        $title = null;
        add_filter(
            'rest_prepare_post',
            static function () use ($post, &$title): never {
                $title = get_the_title($post);

                throw new \RuntimeException('stopped.');
            },
        );

        try {
            rest_do_request($request);
        } catch (\RuntimeException) {
        }

        self::assertSame(self::title(), $title);
        self::assertSame('t 12', get_the_title($post));
    }

    /**
     * a callback of a call that keeps the tags may dispatch another request:
     * the call shows the tags of what it takes from there,
     * and its other callbacks see no value
     */
    #[Test]
    public function showsTheTagsOfAnInnerRequestInACallThatKeepsTheTags(): void
    {
        $post = self::publish();
        $other = self::publish([
            'post_title' => 'u ' . InMemorySource::tag('quantity'),
        ]);
        $this->servesRestRequest = true;
        $isDispatched = false;
        $seen = null;
        add_filter(
            'the_title',
            static function (string $title, mixed $id = null) use (
                $post,
                $other,
                &$isDispatched,
            ): string {
                if ($id !== $post->ID || $isDispatched) {
                    return $title;
                }

                $isDispatched = true;
                $inner = rest_do_request(new \WP_REST_Request(
                    'GET',
                    '/wp/v2/posts/' . $other->ID,
                ))->get_data();

                return $title . ' ' . self::string(
                    self::at($inner, 'title', 'rendered'),
                );
            },
            10,
            2,
        );
        add_filter(
            'the_title',
            static function (string $title, mixed $id = null) use (
                $post,
                &$seen,
            ): string {
                if ($id === $post->ID) {
                    $seen = $title;
                }

                return $title;
            },
            11,
            2,
        );

        $data = self::responseData('GET', $post->ID, ['context' => 'edit']);

        self::assertStringNotContainsString('u 12', self::string($seen));
        self::assertSame(
            self::title() . ' u ' . InMemorySource::tag('quantity'),
            self::at($data, 'title', 'rendered'),
        );
    }

    #[Test]
    public function keepsTheTagsInTheRestSearchOfAPageOfTheAdmin(): void
    {
        self::publish();
        $this->servesRestRequest = true;
        $_SERVER['HTTP_REFERER'] = admin_url('post.php');

        $request = new \WP_REST_Request('GET', '/wp/v2/search');
        $request->set_query_params(['search' => 'zminna']);
        $data = rest_do_request($request)->get_data();

        self::assertSame(self::title(), self::at($data, 0, 'title'));
    }

    #[Test]
    public function showsTheValuesInTheRestSearchOfThePagesOfTheSite(): void
    {
        self::publish();
        $this->servesRestRequest = true;
        $_SERVER['HTTP_REFERER'] = home_url('/');

        $request = new \WP_REST_Request('GET', '/wp/v2/search');
        $request->set_query_params(['search' => 'zminna']);
        $data = rest_do_request($request)->get_data();

        self::assertSame('t 12', self::at($data, 0, 'title'));
    }

    #[Test]
    public function keepsTheTagsWhereTheFilterSaysSo(): void
    {
        $post = self::publish();
        add_filter('zminna_keeps_tags', '__return_true');

        self::assertSame(self::title(), get_the_title($post));
    }

    #[Test]
    public function showsTheValuesWhereTheFilterSaysSo(): void
    {
        $post = self::publish();
        set_current_screen('edit-post');
        add_filter('zminna_keeps_tags', '__return_false');

        self::assertSame('t 12', get_the_title($post));
    }

    #[Test]
    public function reportsAFilterThatReturnsNoBooleanAndKeepsItsAnswer(): void
    {
        $post = self::publish();
        set_current_screen('edit-post');
        add_filter('zminna_keeps_tags', static fn(): int => 0);
        $reports = self::reportsOf('doing_it_wrong_run');
        $title = null;

        $errors = self::triggeredErrors(
            static function () use ($post, &$title): void {
                $title = get_the_title($post);
            },
        );

        self::assertSame(self::title(), $title);
        self::assertSame(
            [[
                Policy::class . '::filteredDecision',
                'the <code>zminna_keeps_tags</code> filter must return a'
                    . ' boolean, int returned. tags are kept as written only in'
                    . ' requests for the admin.',
                '1.0.0',
            ]],
            $reports->calls,
        );
        self::assertSame([E_USER_NOTICE], array_column($errors, 'level'));
    }

    /**
     * serves the request as `admin-ajax.php` does: as AJAX,
     * and under `is_admin()`, which the constant `WP_ADMIN` makes true there
     * and a current screen makes true here
     */
    private static function serveAjax(): void
    {
        add_filter('wp_doing_ajax', '__return_true');
        set_current_screen('edit-post');
        self::assertTrue(is_admin());
    }

    private static function title(): string
    {
        return 't ' . InMemorySource::tag('quantity');
    }

    /**
     * a published post whose title, content and excerpt hold a tag,
     * where the fields given do not replace them
     *
     * @param array<string, string> $fields
     */
    private static function publish(array $fields = []): \WP_Post
    {
        return self::post(self::factory()->post->create(array_map(
            wp_slash(...),
            $fields + [
                'post_title' => self::title(),
                'post_content' => 'c ' . InMemorySource::tag('quantity'),
                'post_excerpt' => 'e ' . InMemorySource::tag('quantity'),
                'post_status' => 'publish',
            ],
        )));
    }

    private static function post(int $id): \WP_Post
    {
        $post = get_post($id);
        self::assertInstanceOf(\WP_Post::class, $post);

        return $post;
    }

    private static function content(\WP_Post $post): string
    {
        $GLOBALS['post'] = $post;
        setup_postdata($post);
        ob_start();
        the_content();

        return (string) ob_get_clean();
    }

    /**
     * the data of the response of the REST API to a request for the post
     *
     * @param array<string, string> $parameters
     */
    private static function responseData(
        string $method,
        int $id,
        array $parameters,
    ): mixed {
        $request = new \WP_REST_Request($method, '/wp/v2/posts/' . $id);

        if ($method === 'GET') {
            $request->set_query_params($parameters);
        } else {
            $request->set_body_params($parameters);
        }

        return rest_do_request($request)->get_data();
    }

    private static function at(mixed $data, int|string ...$keys): mixed
    {
        foreach ($keys as $key) {
            self::assertIsArray($data);
            $data = $data[$key] ?? null;
        }

        return $data;
    }

    private static function string(mixed $value): string
    {
        self::assertIsString($value);

        return $value;
    }

    private static function int(mixed $value): int
    {
        self::assertIsString($value);
        self::assertTrue(ctype_digit($value));

        return (int) $value;
    }

    /**
     * sets the entry of the array back to its value before the test,
     * or unsets it where it was unset
     *
     * @param array<mixed> $array
     */
    private static function restore(
        array &$array,
        string $key,
        mixed $value,
    ): void {
        if ($value === null) {
            unset($array[$key]);
        } else {
            $array[$key] = $value;
        }
    }
}
