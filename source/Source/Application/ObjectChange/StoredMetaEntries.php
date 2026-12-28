<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\ObjectChange;

use Polunich\Zminna\Shared\Application\ObjectReadException;
use Polunich\Zminna\Shared\Domain\ObjectType;

/**
 * the metas that WordPress stores, by their IDs
 *
 * @internal
 */
interface StoredMetaEntries
{
    /**
     * the object that has the meta and the key of the meta,
     * or null when no meta of the type has the ID
     *
     * @return array{objectId: int, key: string}|null
     *
     * @throws ObjectReadException
     */
    public function fields(ObjectType $type, int $metaId): ?array;
}
