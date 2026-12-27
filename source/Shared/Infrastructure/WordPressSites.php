<?php

declare(strict_types=1);

namespace Polunich\Zminna\Shared\Infrastructure;

use Polunich\Zminna\Shared\Application\Sites;

/**
 * reads the ID from WordPress, which gives 1 outside a network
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
