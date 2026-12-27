<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Infrastructure\TranslationPlugin;

use Polunich\Zminna\Locale\Application\TranslationPlugin\TranslationPlugin;
use Polunich\Zminna\Locale\Domain\Code;
use Polunich\Zminna\Locale\Infrastructure\PluginFunction\PluginFunctions;
use Polunich\Zminna\Locale\Infrastructure\PluginFunction\PluginLocales;

/**
 * Bogo, which sets the locale of WordPress to that of the request,
 * so that WordPress gives the locale of the page;
 * its locales are those of `bogo_available_locales()`
 *
 * @internal
 */
final readonly class Bogo implements TranslationPlugin
{
    public function __construct(private PluginFunctions $functions) {}

    public function isActive(): bool
    {
        return $this->functions->has('bogo_available_locales');
    }

    public function pageLocaleCode(): ?Code
    {
        return null;
    }

    public function locales(): ?array
    {
        return PluginLocales::fromCodes(
            $this->functions->call('bogo_available_locales'),
        );
    }
}
