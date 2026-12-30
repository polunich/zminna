<?php

declare(strict_types=1);

namespace Polunich\Zminna\Shared\Infrastructure;

use Polunich\Zminna\Shared\Application\Sites;

/**
 * reads and switches the sites through the functions of WordPress,
 * which give the one site outside a network the ID 1
 *
 * @internal
 */
final readonly class WordPressSites implements Sites
{
    public function currentId(): int
    {
        return get_current_blog_id();
    }

    /**
     * WordPress sets the global only in a network,
     * as it finds the site of the request
     */
    public function servingId(): int
    {
        $site = $GLOBALS['current_blog'] ?? null;

        return $site instanceof \WP_Site
            ? (int) $site->blog_id
            : $this->currentId();
    }

    /**
     * WordPress has `get_site()` only in a network
     */
    public function has(int $id): bool
    {
        if ($id === $this->currentId()) {
            return true;
        }

        $site = is_multisite() ? get_site($id) : null;

        return $site instanceof \WP_Site && $site->deleted === '0';
    }

    /**
     * WordPress has `switch_to_blog()` only in a network
     */
    public function within(int $id, \Closure $operation): mixed
    {
        if ($id === $this->currentId()) {
            return $operation();
        }

        switch_to_blog($id);

        try {
            return $operation();
        } finally {
            restore_current_blog();
        }
    }
}
