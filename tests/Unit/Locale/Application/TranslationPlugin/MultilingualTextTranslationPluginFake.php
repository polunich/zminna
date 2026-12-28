<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Locale\Application\TranslationPlugin;

use Polunich\Zminna\Locale\Application\TranslationPlugin\MultilingualTextTranslationPlugin;
use Polunich\Zminna\Locale\Domain\Code;

/**
 * a plugin whose texts hold their translations as a query string does,
 * such as `en_US=mug&de_DE=Tasse`
 */
final readonly class MultilingualTextTranslationPluginFake implements MultilingualTextTranslationPlugin
{
    public function __construct(private bool $isActive = true) {}

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function pageLocaleCode(): ?Code
    {
        return null;
    }

    public function locales(): ?array
    {
        return null;
    }

    public function textIn(Code $locale, string $text): string
    {
        parse_str($text, $texts);
        $translation = $texts[$locale->text()] ?? null;

        return is_string($translation) ? $translation : $text;
    }
}
