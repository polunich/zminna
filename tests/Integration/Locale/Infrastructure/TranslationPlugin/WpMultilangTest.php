<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Locale\Infrastructure\TranslationPlugin;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Locale\Infrastructure\TranslationPlugin\WpMultilang;
use Polunich\Zminna\Tests\Integration\Locale\Infrastructure\PluginFunction\PluginFunctionsSpy;

final class WpMultilangTest extends TestCase
{
    #[Test]
    public function isActiveWhereItsListOfLanguagesIsDeclared(): void
    {
        self::assertFalse(
            (new WpMultilang(new PluginFunctionsSpy()))->isActive(),
        );
        self::assertTrue(self::wpMultilang([])->isActive());
    }

    #[Test]
    public function leavesTheLocaleOfThePageToWordPress(): void
    {
        self::assertNull(self::wpMultilang([])->pageLocaleCode());
    }

    /**
     * the `translation` of a language is the locale
     * that WP Multilang sets in WordPress;
     * its `locale` is the value of the attribute `lang`
     */
    #[Test]
    public function givesTheTranslationsOfItsLanguages(): void
    {
        $locales = self::wpMultilang([
            'uk' => ['translation' => 'uk', 'locale' => 'uk'],
            'de' => ['translation' => 'de_DE', 'locale' => 'de-DE'],
            'xx' => ['translation' => '', 'locale' => 'xx'],
            'yy' => 'no language',
        ])->locales();

        self::assertSame(
            [['uk', true], ['de_DE', true]],
            LocaleRows::of($locales),
        );
    }

    #[Test]
    public function givesNoLocalesWhereItsListIsNoArray(): void
    {
        self::assertNull(self::wpMultilang('uk')->locales());
    }

    private static function wpMultilang(mixed $languages): WpMultilang
    {
        return new WpMultilang(new PluginFunctionsSpy([
            'wpm_get_languages' => static fn(): mixed => $languages,
        ]));
    }
}
