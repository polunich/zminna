<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Application\ObjectTranslation;

/**
 * is told of the changes of the translations of objects
 *
 * @internal
 */
interface TranslationChangeListener
{
    /**
     * the change is about to come, or may come:
     * the objects have their former translations.
     * a plugin that cannot tell it beforehand
     * calls `onTranslationsChanged()` alone
     */
    public function onTranslationsChanging(TranslationChange $change): void;

    /**
     * the change has come
     */
    public function onTranslationsChanged(TranslationChange $change): void;
}
