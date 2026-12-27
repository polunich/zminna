<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Infrastructure\ObjectChange;

use Polunich\Zminna\Source\Application\ObjectChange\CacheCleaning;
use Polunich\Zminna\Source\Infrastructure\Object\Posts;

/**
 * reads the setting of `wp_suspend_cache_invalidation()`
 * and cleans the caches as the functions of WordPress do
 *
 * @internal
 */
final readonly class WordPressCacheCleaning implements CacheCleaning
{
    /**
     * WordPress gives the setting only as it changes it,
     * so a second call puts it back
     */
    public function isSuspended(): bool
    {
        $isSuspended = (bool) wp_suspend_cache_invalidation();
        wp_suspend_cache_invalidation($isSuspended);

        return $isSuspended;
    }

    public function cleanAttachments(int $postId): void
    {
        foreach (Posts::attachmentIds([$postId]) as $attachmentId) {
            clean_attachment_cache($attachmentId);
        }
    }
}
