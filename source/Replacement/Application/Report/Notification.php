<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\Report;

use Polunich\Zminna\Shared\Application\Report\Notification as SharedNotification;

/**
 * the wrong uses that a use case of the replacement of tags finds
 *
 * @internal
 *
 * @extends SharedNotification<WrongUse>
 */
final class Notification extends SharedNotification
{
    protected function earlyRead(): WrongUse
    {
        return WrongUse::EarlyRead;
    }
}
