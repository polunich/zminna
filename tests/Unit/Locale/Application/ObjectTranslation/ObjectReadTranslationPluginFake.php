<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Locale\Application\ObjectTranslation;

use Polunich\Zminna\Locale\Application\ObjectTranslation\ObjectReadTranslationPlugin;
use Polunich\Zminna\Locale\Domain\Code;
use Polunich\Zminna\Shared\Domain\ObjectType;

/**
 * a plugin that translates what WordPress reads to its current locale,
 * which is that of the read while one runs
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

    public function pageLocaleCode(): ?Code
    {
        return null;
    }

    public function locales(): ?array
    {
        return null;
    }

    public function readIn(
        Code $locale,
        ObjectType $type,
        \Closure $read,
    ): mixed {
        $former = $this->locale;
        $this->locale = $locale->text();
        $this->type = $type;

        try {
            return $read();
        } finally {
            $this->locale = $former;
            $this->type = null;
        }
    }
}
