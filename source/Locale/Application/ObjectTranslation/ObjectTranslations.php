<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Application\ObjectTranslation;

use Polunich\Zminna\Locale\Application\TranslationPlugin\Plugins;
use Polunich\Zminna\Locale\Application\TranslationPlugin\TranslationPlugin;
use Polunich\Zminna\Locale\Domain\Code;
use Polunich\Zminna\Shared\Application\ObjectReadException;
use Polunich\Zminna\Shared\Domain\ObjectType;

/**
 * the translations of the objects of WordPress
 * through the active translation plugin,
 * which translates an object by another one
 * or the object itself while WordPress reads it
 *
 * @internal
 */
final readonly class ObjectTranslations
{
    public function __construct(private Plugins $plugins) {}

    /**
     * the ID of the object that translates each of the given ones
     * to the locale, by the ID of the given one.
     * an object that is in the locale itself or has no translation to it
     * is left out
     *
     * @param list<int> $ids
     *
     * @return array<int, int>
     *
     * @throws ObjectReadException
     */
    public function idsIn(Code $locale, ObjectType $type, array $ids): array
    {
        $translatedIds = [];

        foreach ($this->translations($type, $ids) as $id => $idsByLocale) {
            $translatedId = $idsByLocale[$locale->text()] ?? $id;

            if ($translatedId !== $id) {
                $translatedIds[$id] = $translatedId;
            }
        }

        return $translatedIds;
    }

    /**
     * the IDs of the objects in the translation group of each given one,
     * itself first and each once, by the ID of the given one.
     * an object without a translation is a group of its own
     *
     * @param list<int> $ids
     *
     * @return array<int, list<int>>
     *
     * @throws ObjectReadException
     */
    public function groupMemberIds(ObjectType $type, array $ids): array
    {
        $translations = $this->translations($type, $ids);
        $groupMemberIds = [];

        foreach ($ids as $id) {
            $groupMemberIds[$id] = array_values(array_unique(
                [$id, ...array_values($translations[$id] ?? [])],
            ));
        }

        return $groupMemberIds;
    }

    /**
     * runs the read of objects of the type and gives what it returns,
     * as `ObjectReadTranslationPlugin::readIn()` does
     * where the active plugin translates objects while WordPress reads them
     *
     * @template T
     *
     * @param \Closure(): T $read
     *
     * @return T
     */
    public function readIn(
        Code $locale,
        ObjectType $type,
        \Closure $read,
    ): mixed {
        return $this->plugins->withActive(
            static fn(?TranslationPlugin $plugin): mixed
                => $plugin instanceof ObjectReadTranslationPlugin
                    ? $plugin->readIn($locale, $type, $read)
                    : $read(),
        );
    }

    /**
     * has the listener told of each change of the translations of objects
     * that the active plugin makes
     */
    public function addChangeListener(TranslationChangeListener $listener): void
    {
        foreach ($this->plugins->all() as $plugin) {
            if ($plugin instanceof ObjectTranslationPlugin) {
                $plugin->addChangeListener(new ActivePluginListener(
                    $plugin,
                    $this->plugins,
                    $listener,
                ));
            }
        }
    }

    /**
     * the objects that translate each of the given ones,
     * as `ObjectTranslationPlugin::translations()` gives them;
     * none where the active plugin translates no object by another one
     *
     * @param list<int> $ids
     *
     * @return array<int, array<string, int>>
     *
     * @throws ObjectReadException
     */
    private function translations(ObjectType $type, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return $this->plugins->withActive(
            static fn(?TranslationPlugin $plugin): array
                => $plugin instanceof ObjectTranslationPlugin
                    ? $plugin->translations($type, $ids)
                    : [],
        );
    }
}
