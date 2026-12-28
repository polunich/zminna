<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\ObjectChange;

use Polunich\Zminna\Shared\Application\ObjectReadException;
use Polunich\Zminna\Shared\Application\Sites;
use Polunich\Zminna\Shared\Domain\ObjectType;

/**
 * announces the meta keys that change.
 * a meta that gets another key changes the values of both keys,
 * so the old one stays noted while the change is in progress
 *
 * @internal
 */
final readonly class MetaChangeTracker
{
    /**
     * the object and the old key of each meta that gets another one,
     * or the failure of their read, by the type and the ID of the meta
     *
     * @var ValuesBySite<
     *     array{objectId: int, key: string}|ObjectReadException,
     * >
     */
    private ValuesBySite $renamedMetas;

    public function __construct(
        private ObjectAnnouncer $objectAnnouncer,
        private StoredMetaEntries $storedMetaEntries,
        Sites $sites,
    ) {
        $this->renamedMetas = new ValuesBySite($sites);
    }

    /**
     * notes the key that a meta holds before it gets the new one.
     * where it does not get it, the note does no harm:
     * the meta still has the noted key,
     * so no later change of it is taken for a rename
     */
    public function beginRename(
        ObjectType $type,
        int $metaId,
        string $newKey,
    ): void {
        $valueKey = self::valueKey($type, $metaId);

        try {
            $meta = $this->storedMetaEntries->fields($type, $metaId);
        } catch (ObjectReadException $exception) {
            $this->renamedMetas->set($valueKey, $exception);

            return;
        }

        if ($meta !== null && $meta['key'] !== $newKey) {
            $this->renamedMetas->set($valueKey, $meta);
        }
    }

    /**
     * announces a meta key added to an object or updated,
     * and the old key of a meta that got another one.
     * the meta may be updated inside its rename
     * while it still holds the old key, and what was noted stays then.
     * where the read of the old key failed,
     * it announces every value of the source of the type
     *
     * @param int|null $metaId null for a meta without an ID of WordPress
     */
    public function announceChange(
        ObjectType $type,
        ?int $metaId,
        int $objectId,
        string $key,
    ): void {
        $valueKey = self::valueKey($type, $metaId);
        $renamed = $this->renamedMetas->get($valueKey);

        if ($renamed instanceof ObjectReadException) {
            $this->objectAnnouncer->announceUnreadObjects($renamed, $type);

            return;
        }

        $keysOfObjects = [[$objectId, $key]];

        if ($renamed !== null && $renamed['key'] !== $key) {
            $this->renamedMetas->remove($valueKey);
            $keysOfObjects[] = [$renamed['objectId'], $renamed['key']];
        }

        $this->objectAnnouncer->announceMeta($type, $keysOfObjects);
    }

    /**
     * the key under which a meta of the type is noted
     */
    private static function valueKey(ObjectType $type, ?int $metaId): string
    {
        return "{$type->value} {$metaId}";
    }
}
