<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Infrastructure\ObjectChange;

use Polunich\Zminna\Source\Application\ObjectChange\StoredMetaEntries;
use Polunich\Zminna\Source\Domain\Object\ObjectType;
use Polunich\Zminna\Source\Infrastructure\Object\Database;

/**
 * reads the metas through `get_metadata_by_mid()`
 *
 * @internal
 */
final readonly class WordPressStoredMetaEntries implements StoredMetaEntries
{
    public function fields(ObjectType $type, int $metaId): ?array
    {
        $meta = Database::current()->resultOf(
            static fn(): mixed => get_metadata_by_mid($type->value, $metaId),
        );
        $column = $type->value . '_id';

        if (
            !is_object($meta)
            || !isset($meta->meta_key, $meta->{$column})
            || !is_string($meta->meta_key)
            || !is_numeric($meta->{$column})
        ) {
            return null;
        }

        return [
            'objectId' => (int) $meta->{$column},
            'key' => $meta->meta_key,
        ];
    }
}
