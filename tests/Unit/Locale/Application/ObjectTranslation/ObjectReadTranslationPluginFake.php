<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Locale\Application\ObjectTranslation;

use Polunich\Zminna\Locale\Application\ObjectTranslation\ObjectReadTranslationPlugin;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Shared\Domain\ObjectType;

/**
 * stands in for a plugin that translates objects while WordPress reads them.
 * it translates nothing itself:
 * `$locale` tells a test the locale of the read in progress,
 * and outside a read the one that the constructor takes
 */
final class ObjectReadTranslationPluginFake implements ObjectReadTranslationPlugin
{
    /**
     * the type of the objects of the read in progress
     */
    public ?ObjectType $type = null;

    public function __construct(public string $locale) {}

    public function isActive(): bool
    {
        return true;
    }

    public function pageLocale(): ?Locale
    {
        return null;
    }

    public function locales(): ?array
    {
        return null;
    }

    public function readIn(
        Locale $locale,
        ObjectType $type,
        \Closure $read,
    ): mixed {
        $former = $this->locale;
        $this->locale = $locale->identifier();
        $this->type = $type;

        try {
            return $read();
        } finally {
            $this->locale = $former;
            $this->type = null;
        }
    }
}
