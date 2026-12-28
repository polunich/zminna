<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Application\ObjectTranslation;

use Polunich\Zminna\Locale\Application\TranslationPlugin\TranslationPlugin;
use Polunich\Zminna\Shared\Application\ObjectReadException;
use Polunich\Zminna\Shared\Domain\ObjectType;

/**
 * a translation plugin that keeps the translation of an object of WordPress
 * as another object of the same type.
 * the objects that translate each other are a translation group,
 * which has at most one object in each locale
 *
 * @internal
 */
interface ObjectTranslationPlugin extends TranslationPlugin
{
    /**
     * the objects that translate each of the given ones, itself among them,
     * loaded with a number of queries that does not grow with the objects,
     * where the plugin has a way to it
     *
     * @param non-empty-list<int> $ids of objects of the type
     *
     * @return array<int, array<string, int>> by the ID of the given object,
     *         the ID of the object in each locale, by the code of the locale.
     *         an object that the plugin does not translate is left out
     *
     * @throws ObjectReadException
     */
    public function translations(ObjectType $type, array $ids): array;

    /**
     * has the listener told of each change of the translations of objects.
     * it may hear of one while the plugin is not active:
     * WordPress and other plugins fire some of the hooks as well
     */
    public function addChangeListener(TranslationChangeListener $listener): void;
}
