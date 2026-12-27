<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\TextSink;

use Polunich\Zminna\Replacement\Application\Report\Notification;
use Polunich\Zminna\Shared\Application\Lifecycle;

/**
 * lists the attributes that show a value as the site narrowed them,
 * for an editor that tells a text that shows a value from one that does not
 *
 * @internal
 */
final readonly class ListTextAttributes
{
    public function __construct(
        private TextAttributes $textAttributes,
        private Lifecycle $lifecycle,
    ) {}

    /**
     * the names; none before the end of the action `init`,
     * which goes to the notification,
     * since a plugin or the theme may narrow them up to it
     *
     * @return list<string>
     */
    public function __invoke(Notification $notification): array
    {
        $notification->requireInit($this->lifecycle);

        if ($notification->hasEarlyRead()) {
            return [];
        }

        return $this->textAttributes->names();
    }
}
