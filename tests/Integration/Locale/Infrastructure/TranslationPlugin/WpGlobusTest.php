<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Locale\Infrastructure\TranslationPlugin;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Locale\Infrastructure\TranslationPlugin\WpGlobus;
use Polunich\Zminna\Tests\Integration\Locale\Infrastructure\PluginFunction\PluginFunctionsSpy;

final class WpGlobusTest extends TestCase
{
    #[Test]
    public function isActiveWhereItsConfigurationIsDeclared(): void
    {
        self::assertFalse((new WpGlobus(new PluginFunctionsSpy()))->isActive());
        self::assertTrue(self::wpGlobus(null)->isActive());
    }

    #[Test]
    public function leavesTheLocaleOfThePageToWordPress(): void
    {
        self::assertNull(self::wpGlobus(null)->pageLocaleCode());
    }

    #[Test]
    public function givesTheLocalesOfItsEnabledLanguages(): void
    {
        $config = new \stdClass();
        $config->enabled_languages = ['uk', 'de'];
        $config->enabled_locale = ['uk', 'de_DE'];

        self::assertSame(
            [['uk', true], ['de_DE', true]],
            LocaleRows::of(self::wpGlobus($config)->locales()),
        );
    }

    #[Test]
    public function givesNoLocalesWithoutAConfigurationOfThem(): void
    {
        self::assertNull(self::wpGlobus(null)->locales());
        self::assertNull(self::wpGlobus(new \stdClass())->locales());
    }

    private static function wpGlobus(?object $config): WpGlobus
    {
        return new WpGlobus(new PluginFunctionsSpy([
            'WPGlobus::Config' => static fn(): ?object => $config,
        ]));
    }
}
