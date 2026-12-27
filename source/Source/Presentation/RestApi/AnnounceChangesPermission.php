<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Presentation\RestApi;

use Polunich\WpJsonApi\Access\EndpointAttempt;
use Polunich\WpJsonApi\Access\EndpointPermission;
use Polunich\Zminna\Source\Application\ValueChange\CurrentUser;

/**
 * lets through a user who holds the capability `zminna_announce_changes`,
 * which no role holds by default.
 * an application password authenticates a request
 * with every capability of its user, so an outside system announces
 * through a user whose role holds this capability alone
 *
 * @internal
 */
final readonly class AnnounceChangesPermission implements EndpointPermission
{
    public function __construct(private CurrentUser $currentUser) {}

    public function allows(EndpointAttempt $attempt): bool
    {
        return $this->currentUser->canAnnounceChanges();
    }
}
