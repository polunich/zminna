<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Infrastructure\TranslationPlugin;

use Polunich\Zminna\Locale\Application\TranslationPlugin\TranslationPlugin;
use Polunich\Zminna\Locale\Domain\Code;
use Polunich\Zminna\Locale\Infrastructure\PluginFunction\PluginFunctions;
use Polunich\Zminna\Locale\Infrastructure\PluginFunction\PluginLocales;

/**
 * WPGlobus, which sets the locale of WordPress to the language of the request,
 * so that WordPress gives the locale of the page;
 * its locales are those of the enabled languages,
 * which the property `enabled_locale` of `WPGlobus::Config()` holds
 *
 * @internal
 */
final readonly class WpGlobus implements TranslationPlugin
{
    public function __construct(private PluginFunctions $functions) {}

    public function isActive(): bool
    {
        return $this->functions->has('WPGlobus::Config');
    }

    public function pageLocaleCode(): ?Code
    {
        return null;
    }

    public function locales(): ?array
    {
        $config = $this->functions->call('WPGlobus::Config');

        return PluginLocales::fromCodes(
            is_object($config)
                ? get_object_vars($config)['enabled_locale'] ?? null
                : null,
        );
    }
}
