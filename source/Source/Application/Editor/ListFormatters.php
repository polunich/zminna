<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\Editor;

use Polunich\Zminna\Shared\Application\Lifecycle;
use Polunich\Zminna\Source\Application\Registry\FormatterDeclarations;
use Polunich\Zminna\Source\Application\Registry\RegisteredEntries;
use Polunich\Zminna\Source\Application\Report\Notification;
use Polunich\Zminna\Source\Domain\Description\RegisteredFormatter;

/**
 * lists the formatters for an editor,
 * the built-in ones and the custom ones,
 * in the order of the filter `zminna_formatters`, each with its description.
 * a formatter that fails to declare itself is left out,
 * since the tags that it formats have no value
 *
 * @internal
 */
final readonly class ListFormatters
{
    public function __construct(
        private RegisteredEntries $registeredEntries,
        private FormatterDeclarations $formatterDeclarations,
        private Lifecycle $lifecycle,
    ) {}

    /**
     * the formatters;
     * none before the end of the action `init`, which goes to the notification
     *
     * @return list<RegisteredFormatter>
     */
    public function __invoke(Notification $notification): array
    {
        $notification->requireInit($this->lifecycle);

        if ($notification->hasEarlyRead()) {
            return [];
        }

        $registered = [];
        $formatters = $this->registeredEntries->formatters() ?? [];

        foreach ($formatters as $name => $formatter) {
            $description = $this->formatterDeclarations
                ->description($formatter);

            if ($description !== null) {
                $registered[] = new RegisteredFormatter(
                    (string) $name,
                    $description,
                );
            }
        }

        return $registered;
    }
}
