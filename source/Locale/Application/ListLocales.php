<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Application;

use Polunich\Zminna\Locale\Application\Report\Notification;
use Polunich\Zminna\Locale\Domain\SiteLocale;
use Polunich\Zminna\Shared\Application\Lifecycle;

/**
 * lists the locales that the current site shows its pages in,
 * for an editor that offers them to an author
 *
 * @internal
 */
final readonly class ListLocales
{
    public function __construct(
        private SiteLocales $siteLocales,
        private Lifecycle $lifecycle,
    ) {}

    /**
     * the locales;
     * none before the end of the action `init`, which goes to the notification
     *
     * @return list<SiteLocale>
     */
    public function __invoke(Notification $notification): array
    {
        $notification->requireInit($this->lifecycle);

        if ($notification->hasEarlyRead()) {
            return [];
        }

        return $this->siteLocales->all();
    }
}
