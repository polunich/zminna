<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Presentation\Hook;

use Polunich\Zminna\Shared\Application\Sites;
use Polunich\Zminna\Shared\Presentation\Hook\GuardedCallback;
use Polunich\Zminna\Shared\Presentation\Hook\HookArguments;
use Polunich\Zminna\Source\Application\ObjectChange\MetaChangeTracker;
use Polunich\Zminna\Source\Application\ObjectChange\ObjectAnnouncer;
use Polunich\Zminna\Source\Application\ObjectChange\ValuesBySite;
use Polunich\Zminna\Source\Domain\Object\ObjectType;

/**
 * announces the objects of WordPress that change, with their meta,
 * once WordPress has made the change.
 * it knows a change of an object
 * by the action that ends the cleaning of its cache,
 * so it misses what changes while WordPress cleans no cache,
 * and the objects that a change of another one shows or hides
 *
 * @internal
 */
final class ObjectChangeCallbacks
{
    /**
     * the deletions in progress that delete a key from every object,
     * by the type and the IDs of the metas that they delete
     *
     * @var ValuesBySite<true>
     */
    private readonly ValuesBySite $deletionsEverywhere;

    /**
     * whether the deletion that `delete_metadata()` is about to begin
     * deletes the key from every object
     */
    private bool $deletesEverywhereNext = false;

    public function __construct(
        private readonly ObjectAnnouncer $objectAnnouncer,
        private readonly MetaChangeTracker $metaChangeTracker,
        Sites $sites,
    ) {
        $this->deletionsEverywhere = new ValuesBySite($sites);
    }

    public function addHooks(): void
    {
        foreach (ObjectType::cases() as $type) {
            $this->addHooksOfMeta($type);
            $this->addHooksOfMetaDeletions($type);
            GuardedCallback::add(
                "clean_{$type->value}_cache",
                fn(mixed $ids) => $this->announceObjectChange($type, $ids),
            );
        }

        GuardedCallback::add(
            'clean_attachment_cache',
            fn(mixed $id) => $this->announceObjectChange(ObjectType::Post, $id),
        );
    }

    private function addHooksOfMeta(ObjectType $type): void
    {
        $name = $type->value;
        $announceChange = fn(
            mixed $metaId,
            mixed $objectId,
            mixed $metaKey,
        ) => $this->announceMetaChange($type, $metaId, $objectId, $metaKey);
        GuardedCallback::add("added_{$name}_meta", $announceChange, 10, 3);
        GuardedCallback::add("updated_{$name}_meta", $announceChange, 10, 3);
        GuardedCallback::add(
            "update_{$name}_metadata_by_mid",
            fn(mixed $check, mixed $metaId, mixed $value, mixed $metaKey)
                => $this->beginRename($type, $check, $metaId, $metaKey),
            10,
            4,
        );
    }

    /**
     * the filter before a deletion alone tells
     * whether it deletes the key from every object,
     * and the actions around the deletion alone name the metas that it deletes.
     * the last callback of the filter hands what it tells
     * to the first one of the action,
     * so that no other callback of either
     * makes a deletion of its own between the two
     */
    private function addHooksOfMetaDeletions(ObjectType $type): void
    {
        $name = $type->value;
        GuardedCallback::add(
            "delete_{$name}_metadata",
            function (
                mixed $check,
                mixed $objectId,
                mixed $metaKey,
                mixed $value,
                mixed $deletesEverywhere,
            ): mixed {
                $this->deletesEverywhereNext = (bool) $deletesEverywhere;

                return $check;
            },
            PHP_INT_MAX,
            5,
        );
        GuardedCallback::add(
            "delete_{$name}_metadata_by_mid",
            function (mixed $check): mixed {
                $this->deletesEverywhereNext = false;

                return $check;
            },
            PHP_INT_MAX,
        );
        GuardedCallback::add(
            "delete_{$name}_meta",
            fn(mixed $metaIds) => $this->noteDeletion($type, $metaIds),
            PHP_INT_MIN,
        );
        GuardedCallback::add(
            "deleted_{$name}_meta",
            fn(mixed $metaIds, mixed $objectId, mixed $metaKey) => $this
                ->announceMetaDeletion($type, $metaIds, $objectId, $metaKey),
            10,
            3,
        );
    }

    private function announceMetaChange(
        ObjectType $type,
        mixed $metaId,
        mixed $objectId,
        mixed $metaKey,
    ): void {
        $id = HookArguments::id($objectId);

        if ($id !== null && is_string($metaKey)) {
            $this->metaChangeTracker->announceChange(
                $type,
                HookArguments::id($metaId),
                $id,
                $metaKey,
            );
        }
    }

    /**
     * notes a deletion that begins, where it deletes a key from every object.
     * what was noted of an earlier deletion of the same metas,
     * which the database refused, goes
     */
    private function noteDeletion(ObjectType $type, mixed $metaIds): void
    {
        $valueKey = self::valueKey($type, $metaIds);

        if ($this->deletesEverywhereNext) {
            $this->deletionsEverywhere->set($valueKey, true);
        } else {
            $this->deletionsEverywhere->remove($valueKey);
        }
    }

    /**
     * announces a meta key deleted from an object,
     * or every value of the source for a key deleted from every object
     */
    private function announceMetaDeletion(
        ObjectType $type,
        mixed $metaIds,
        mixed $objectId,
        mixed $metaKey,
    ): void {
        $valueKey = self::valueKey($type, $metaIds);

        if ($this->deletionsEverywhere->get($valueKey) !== null) {
            $this->deletionsEverywhere->remove($valueKey);
            $this->objectAnnouncer->announceEveryObject($type);

            return;
        }

        $id = HookArguments::id($objectId);

        if ($id !== null && is_string($metaKey)) {
            $this->objectAnnouncer->announceMeta($type, [[$id, $metaKey]]);
        }
    }

    /**
     * notes the key that a meta holds
     * before `update_metadata_by_mid()` renames it,
     * as the actions of the rename name the new key alone
     */
    private function beginRename(
        ObjectType $type,
        mixed $check,
        mixed $metaId,
        mixed $metaKey,
    ): mixed {
        $id = HookArguments::id($metaId);

        if ($id !== null && is_string($metaKey)) {
            $this->metaChangeTracker->beginRename($type, $id, $metaKey);
        }

        return $check;
    }

    /**
     * announces every value of the objects that changed:
     * their fields, and their meta, which a change of the status,
     * the type or the password of an object may show or hide
     *
     * @param mixed $ids the ID of the object, or a list of IDs
     */
    private function announceObjectChange(ObjectType $type, mixed $ids): void
    {
        $this->objectAnnouncer
            ->announceObjects($type, HookArguments::ids($ids));
    }

    /**
     * the key under which a deletion of metas of the type is noted:
     * WordPress and the plugins that fire its actions
     * give an ID as an integer or as the string of one
     *
     * @param mixed $metaIds the ID of a meta, or a list of IDs
     */
    private static function valueKey(ObjectType $type, mixed $metaIds): string
    {
        $ids = array_filter(
            is_array($metaIds) ? $metaIds : [$metaIds],
            is_scalar(...),
        );

        return $type->value . ' ' . implode(' ', $ids);
    }
}
