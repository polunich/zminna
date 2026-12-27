<?php

declare(strict_types=1);

namespace Polunich\Zminna\Shared\Infrastructure;

use Polunich\Zminna\Shared\Application\RuntimeCache;

/**
 * keeps a time in the cache itself, since WordPress tells nobody of a flush:
 * a flush takes the time away, and the next call puts another one there
 *
 * @internal
 */
final class WordPressRuntimeCache implements RuntimeCache
{
    private const GROUP = 'zminna';

    private bool $hasDeclaredGroup = false;

    public function lastFlushTime(): string
    {
        if (!$this->hasDeclaredGroup) {
            self::declareGroup();
            $this->hasDeclaredGroup = true;
        }

        return wp_cache_get_last_changed(self::GROUP);
    }

    /**
     * declares the group global, so that the sites of a network share the time
     * and `switch_to_blog()` changes nothing, and not persistent,
     * since a time in the store of an object cache would outlive a flush
     * of the memory. an object cache may lack either function
     */
    private static function declareGroup(): void
    {
        if (function_exists('wp_cache_add_global_groups')) {
            wp_cache_add_global_groups(self::GROUP);
        }

        if (function_exists('wp_cache_add_non_persistent_groups')) {
            wp_cache_add_non_persistent_groups(self::GROUP);
        }
    }
}
