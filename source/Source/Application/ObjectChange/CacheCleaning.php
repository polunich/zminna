<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\ObjectChange;

use Polunich\Zminna\Shared\Application\ObjectReadException;

/**
 * the cleaning of the caches of WordPress,
 * whose actions name the objects that change
 *
 * @internal
 */
interface CacheCleaning
{
    /**
     * whether the cleaning is turned off for posts and terms,
     * so that WordPress fires none of its actions for them
     */
    public function isSuspended(): bool;

    /**
     * cleans the cache of each attachment of the post,
     * so that WordPress reads it as the database holds it
     *
     * @throws ObjectReadException where the attachments are not known
     */
    public function cleanAttachments(int $postId): void;
}
