<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Locale\Infrastructure\TranslationPlugin;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Locale\Infrastructure\TranslationPlugin\Polylang;
use Polunich\Zminna\Tests\Integration\Locale\Infrastructure\PluginFunction\PluginFunctionsSpy;

final class PolylangTest extends TestCase
{
    #[Test]
    public function isActiveWhereItsListOfLanguagesIsDeclared(): void
    {
        self::assertFalse((new Polylang(new PluginFunctionsSpy()))->isActive());
        self::assertTrue(self::polylang(['de_DE'])->isActive());
    }

    #[Test]
    public function leavesTheLocaleOfThePageToWordPress(): void
    {
        self::assertNull(self::polylang(['de_DE'])->pageLocaleCode());
    }

    #[Test]
    public function givesItsLocalesAsOnesThatWordPressTranslates(): void
    {
        $functions = new PluginFunctionsSpy([
            'pll_languages_list' => static fn(): array => [
                'uk',
                '',
                5,
                'de_DE',
            ],
        ]);

        $locales = (new Polylang($functions))->locales();

        self::assertSame(
            [['uk', true], ['de_DE', true]],
            LocaleRows::of($locales),
        );
        self::assertSame(
            [['pll_languages_list', [['fields' => 'locale']]]],
            $functions->calls,
        );
    }

    #[Test]
    public function givesNoLocalesWhereItsListIsNoArray(): void
    {
        self::assertNull(self::polylang(false)->locales());
    }

    private static function polylang(mixed $locales): Polylang
    {
        return new Polylang(new PluginFunctionsSpy([
            'pll_languages_list' => static fn(): mixed => $locales,
        ]));
    }
}
