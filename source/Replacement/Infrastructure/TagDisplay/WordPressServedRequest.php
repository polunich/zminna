<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Infrastructure\TagDisplay;

use Polunich\Zminna\Replacement\Application\TagDisplay\CurrentUser;
use Polunich\Zminna\Replacement\Application\TagDisplay\ServedRequest;
use Polunich\Zminna\Replacement\Infrastructure\HookCall\EditRequests;

/**
 * reads the request from the globals and the functions of WordPress,
 * and from the REST requests that it answers
 *
 * @internal
 */
final readonly class WordPressServedRequest implements ServedRequest
{
    /**
     * @param (\Closure(): bool)|null $servesRestRequest
     *        whether WordPress serves a REST request,
     *        `wp_is_serving_rest_request()` when null;
     *        a parameter, so that a test serves one
     *        without the constant `REST_REQUEST`,
     *        which WordPress defines once for the process
     */
    public function __construct(
        private EditRequests $editRequests,
        private CurrentUser $currentUser,
        private ?\Closure $servesRestRequest = null,
    ) {}

    /**
     * a REST request in the context `edit` (`EditRequests`),
     * whoever dispatched it, with every request inside it;
     * a page of the admin;
     * or a request of AJAX or REST that a page of the admin made
     * for a user who can edit posts.
     * a cron job is for no one in the admin, though `ALTERNATE_WP_CRON`
     * runs one in a page of the admin, and it sends trackbacks
     * with the content of posts.
     * `admin-post.php` handles a form and renders no page
     */
    public function isForTheAdmin(): bool
    {
        if ($this->editRequests->isInProgress()) {
            return true;
        }

        if (wp_doing_cron()) {
            return false;
        }

        if (is_admin() && !wp_doing_ajax()) {
            return ($GLOBALS['pagenow'] ?? null) !== 'admin-post.php';
        }

        if (!$this->servesRestRequest() && !wp_doing_ajax()) {
            return false;
        }

        return $this->currentUser->canEditPosts() && self::hasAdminReferer();
    }

    private function servesRestRequest(): bool
    {
        return $this->servesRestRequest === null
            ? wp_is_serving_rest_request()
            : ($this->servesRestRequest)();
    }

    /**
     * whether the browser names a page of the admin as the referer:
     * of the site that serves the request,
     * not of the one that `switch_to_blog()` made current.
     * the header counts, and not `wp_get_raw_referer()`,
     * which prefers the field `_wp_http_referer`
     * that forms carry with the path of their page.
     * the header is cleaned as `wp_get_referer()` cleans it
     * before `check_admin_referer()` compares it with the admin
     */
    private static function hasAdminReferer(): bool
    {
        if (
            !isset($_SERVER['HTTP_REFERER'])
            || !is_string($_SERVER['HTTP_REFERER'])
        ) {
            return false;
        }

        $referer = wp_sanitize_redirect(wp_unslash($_SERVER['HTTP_REFERER']));
        $site = $GLOBALS['current_blog'] ?? null;
        $adminUrl = get_admin_url(
            $site instanceof \WP_Site ? (int) $site->blog_id : null,
        );

        return str_starts_with(
            self::comparable($referer),
            self::comparable($adminUrl),
        );
    }

    /**
     * the address under one scheme, which a site behind a proxy may get wrong
     * for the addresses of the admin, and in lower case,
     * as `check_admin_referer()` compares a referer with the admin:
     * the scheme and the host of an address are case-insensitive
     */
    private static function comparable(string $url): string
    {
        return strtolower(set_url_scheme($url, 'http'));
    }
}
