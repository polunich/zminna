<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Locale\Infrastructure\TranslationPlugin;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Infrastructure\TranslationPlugin\TranslatePress;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;
use Polunich\Zminna\Tests\Integration\Locale\Infrastructure\PluginFunction\PluginFunctionsSpy;

final class TranslatePressTest extends WordPressTestCase
{
    #[Test]
    public function isActiveWhereItsLanguageSwitcherIsDeclared(): void
    {
        self::assertFalse(
            (new TranslatePress(new PluginFunctionsSpy()))->isActive(),
        );
        self::assertTrue(self::translatePress([])->isActive());
    }

    #[Test]
    public function leavesTheLocaleOfThePageToWordPress(): void
    {
        self::assertNull(self::translatePress([])->pageLocaleCode());
    }

    #[Test]
    public function givesTheCodesOfItsPublishedLanguages(): void
    {
        $locales = self::translatePress([
            'en_US' => ['language_code' => 'en_US', 'flag_link' => 'en.png'],
            'de_DE' => ['language_code' => 'de_DE', 'flag_link' => 'de.png'],
            'xx' => ['flag_link' => 'xx.png'],
            'yy' => 'no language',
        ])->locales();

        self::assertSame(
            [['en_US', true], ['de_DE', true]],
            LocaleRows::of($locales),
        );
    }

    #[Test]
    public function givesNoLocalesWhereItsSwitcherIsNoArray(): void
    {
        self::assertNull(self::translatePress(false)->locales());
    }

    #[Test]
    public function alwaysKeepsTheWordsOfItsFilter(): void
    {
        $translatePress = self::translatePress([]);

        self::assertSame(
            'trp_exclude_words_from_automatic_translation',
            $translatePress->preservedWordsFilter(),
        );
        self::assertNull($translatePress->preservedWordsSwitch());
    }

    #[Test]
    public function keepsEveryTextFromItsMachineTranslation(): void
    {
        self::assertSame(
            ['Tom & Jerry', 'Tom &amp; Jerry'],
            self::translatePress([])->textsPreservedBeside(
                ['kept'],
                ['Tom & Jerry', 'Tom &amp; Jerry'],
            ),
        );
    }

    private static function translatePress(mixed $switcher): TranslatePress
    {
        return new TranslatePress(
            new PluginFunctionsSpy([
                'trp_custom_language_switcher' => static fn(): mixed
                    => $switcher,
            ]),
        );
    }
}
