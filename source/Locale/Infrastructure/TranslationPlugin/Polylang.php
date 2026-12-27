<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Infrastructure\TranslationPlugin;

use Polunich\Zminna\Locale\Application\TranslationPlugin\TranslationPlugin;
use Polunich\Zminna\Locale\Domain\Code;
use Polunich\Zminna\Locale\Infrastructure\PluginFunction\PluginFunctions;
use Polunich\Zminna\Locale\Infrastructure\PluginFunction\PluginLocales;

/**
 * Polylang, which sets the locale of WordPress to the language of the request,
 * so that WordPress gives the locale of the page;
 * its locales are those of the languages of `pll_languages_list()`
 *
 * @internal
 */
final readonly class Polylang implements TranslationPlugin
{
    public function __construct(private PluginFunctions $functions) {}

    public function isActive(): bool
    {
        return $this->functions->has('pll_languages_list');
    }

    public function pageLocaleCode(): ?Code
    {
        return null;
    }

    public function locales(): ?array
    {
        return PluginLocales::fromCodes(
            $this->functions->call(
                'pll_languages_list',
                ['fields' => 'locale'],
            ),
        );
    }
}
