<?php

declare(strict_types=1);

namespace Polunich\Zminna\Placeholder\Domain;

use Polunich\Zminna\Tag\Domain\Tag;

/**
 * a tag with the site of a network whose value it shows
 *
 * @internal
 */
final readonly class SiteTag
{
    /**
     * @param int $siteId the ID of the site, 1 outside a network
     */
    public function __construct(
        public Tag $tag,
        public int $siteId,
    ) {}
}
