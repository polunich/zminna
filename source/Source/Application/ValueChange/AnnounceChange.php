<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\ValueChange;

use Polunich\Zminna\Shared\Domain\MessageValue;
use Polunich\Zminna\Source\Application\Hooks;
use Polunich\Zminna\Source\Application\Reading\Reader;
use Polunich\Zminna\Source\Application\Report\Notification;
use Polunich\Zminna\Source\Application\Report\WrongUse;
use Polunich\Zminna\Source\Domain\Lookup\ArgumentSet;
use Polunich\Zminna\Source\Domain\Names;

/**
 * announces that values of a source changed:
 * invalidates the results remembered for them,
 * then fires `zminna_values_changed`,
 * so that every listener of the action reads the new values,
 * whatever its priority
 *
 * @internal
 */
final readonly class AnnounceChange
{
    private Names $names;

    public function __construct(
        private Reader $reader,
        private Hooks $hooks,
    ) {
        $this->names = new Names();
    }

    /**
     * invalidates the results of the source whose arguments hold every argument
     * of one of the argument sets, or every result of the source for null,
     * then fires the action with each set once.
     * an empty list changes nothing.
     * a name that no source may have, and an entry that is no argument set,
     * refuse the whole change and go to the notification
     *
     * @param array<mixed>|null $argumentSets each an `ArgumentSet`,
     *        or null when the source cannot tell which values changed
     */
    public function __invoke(
        string $source,
        ?array $argumentSets,
        Notification $notification,
    ): void {
        if (!$this->names->accepts($source)) {
            $notification->add(WrongUse::InvalidSourceName, $source);

            return;
        }

        if ($argumentSets === null) {
            $this->reader->invalidate($source, null);
            $this->hooks->fireValuesChanged($source, null);

            return;
        }

        $unique = self::unique($argumentSets, $notification);

        if ($unique === null || $unique === []) {
            return;
        }

        $this->reader->invalidate($source, $unique);
        $this->hooks->fireValuesChanged($source, $unique);
    }

    /**
     * each argument set once, compared by its arguments as strings,
     * or null when an entry is wrong
     *
     * @param array<mixed> $argumentSets
     *
     * @return list<ArgumentSet>|null
     */
    private static function unique(
        array $argumentSets,
        Notification $notification,
    ): ?array {
        $unique = [];
        $isWrong = false;

        foreach ($argumentSets as $key => $argumentSet) {
            if (!$argumentSet instanceof ArgumentSet) {
                $notification->add(
                    WrongUse::InvalidArgumentSetsEntry,
                    get_debug_type($argumentSet),
                    json_encode($key, MessageValue::FLAGS),
                );
                $isWrong = true;
            } else {
                // keyed by the text of its arguments:
                // `==` takes the objects of `1` and `01` as equal
                $unique[serialize($argumentSet->toArray())] = $argumentSet;
            }
        }

        return $isWrong ? null : array_values($unique);
    }
}
