<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Locale\Application\TranslationPlugin;

use Polunich\Zminna\Locale\Application\TranslationPlugin\MultilingualTextTranslationPlugin;
use Polunich\Zminna\Locale\Domain\IdentifierStandard;
use Polunich\Zminna\Locale\Domain\Locale;

/**
 * a plugin whose texts hold their translations as a query string does,
 * such as `en_US=mug&de_DE=Tasse`,
 * each under the name that WordPress has for its locale
 */
final readonly class MultilingualTextTranslationPluginFake implements MultilingualTextTranslationPlugin
{
    public function __construct(private bool $isActive = true) {}

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function pageLocale(): ?Locale
    {
        return null;
    }

    public function locales(): ?array
    {
        return null;
    }

    public function textIn(Locale $locale, string $text): string
    {
        parse_str($text, $texts);
        $name = $locale->identifier(IdentifierStandard::WordPress);
        $translation = $texts[$name] ?? null;

        return is_string($translation) ? $translation : $text;
    }
}
