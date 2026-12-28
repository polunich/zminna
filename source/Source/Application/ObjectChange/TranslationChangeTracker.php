<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\ObjectChange;

use Polunich\Zminna\Locale\Application\ObjectTranslation\TranslationChange;
use Polunich\Zminna\Locale\Application\ObjectTranslation\TranslationChangeListener;
use Polunich\Zminna\Shared\Application\ObjectReadException;
use Polunich\Zminna\Shared\Application\Sites;

/**
 * announces the objects whose translations change:
 * a tag that names one of them shows another object or another text then.
 * an object has a part in the change of a group
 * where it was in the group before it or is in the group after it,
 * so the former group is noted where the change is told of beforehand.
 * where the database fails to tell either of them,
 * every object of the type is announced
 *
 * @internal
 */
final readonly class TranslationChangeTracker implements TranslationChangeListener
{
    /**
     * the IDs of the objects of the former group of each change
     * that is about to come, or the failure of their read,
     * or null for a change that names none,
     * by the type of the objects and the key of the change
     *
     * @var ValuesBySite<list<int>|ObjectReadException|null>
     */
    private ValuesBySite $formerIds;

    public function __construct(
        private ObjectAnnouncer $objectAnnouncer,
        Sites $sites,
    ) {
        $this->formerIds = new ValuesBySite($sites);
    }

    /**
     * notes the objects before the change.
     * where the change does not come, the note does no harm:
     * a later one with the key announces the noted objects as well
     */
    public function onTranslationsChanging(TranslationChange $change): void
    {
        try {
            $ids = $change->objectIds();
        } catch (ObjectReadException $exception) {
            $ids = $exception;
        }

        $this->formerIds->set(self::valueKey($change), $ids);
    }

    public function onTranslationsChanged(TranslationChange $change): void
    {
        $valueKey = self::valueKey($change);
        $formerIds = $this->formerIds->get($valueKey) ?? [];
        $this->formerIds->remove($valueKey);

        if ($formerIds instanceof ObjectReadException) {
            $this->objectAnnouncer
                ->announceUnreadObjects($formerIds, $change->type);

            return;
        }

        try {
            $ids = $change->objectIds();
        } catch (ObjectReadException $exception) {
            $this->objectAnnouncer
                ->announceUnreadObjects($exception, $change->type);

            return;
        }

        if ($ids === null) {
            $this->objectAnnouncer->announceEveryObject($change->type);

            return;
        }

        // an object that stays in the group is in both lists:
        // its translations are read once
        $this->objectAnnouncer->announceObjects(
            $change->type,
            array_unique([...$ids, ...$formerIds]),
        );
    }

    private static function valueKey(TranslationChange $change): string
    {
        return "{$change->type->value} {$change->key}";
    }
}
