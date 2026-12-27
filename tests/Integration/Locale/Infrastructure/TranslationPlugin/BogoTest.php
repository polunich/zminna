<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Locale\Infrastructure\TranslationPlugin;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Locale\Infrastructure\TranslationPlugin\Bogo;
use Polunich\Zminna\Tests\Integration\Locale\Infrastructure\PluginFunction\PluginFunctionsSpy;

final class BogoTest extends TestCase
{
    #[Test]
    public function isActiveWhereItsListOfLocalesIsDeclared(): void
    {
        self::assertFalse((new Bogo(new PluginFunctionsSpy()))->isActive());
        self::assertTrue(self::bogo([])->isActive());
    }

    #[Test]
    public function leavesTheLocaleOfThePageToWordPress(): void
    {
        self::assertNull(self::bogo([])->pageLocaleCode());
    }

    /**
     * Bogo removes duplicates and keeps the keys of the locales left
     */
    #[Test]
    public function givesItsLocalesAsOnesThatWordPressTranslates(): void
    {
        $bogo = self::bogo([0 => 'uk', 2 => 'en_US']);

        self::assertSame(
            [['uk', true], ['en_US', true]],
            LocaleRows::of($bogo->locales()),
        );
    }

    #[Test]
    public function givesNoLocalesWhereItsListIsNoArray(): void
    {
        self::assertNull(self::bogo(null)->locales());
    }

    private static function bogo(mixed $locales): Bogo
    {
        return new Bogo(new PluginFunctionsSpy([
            'bogo_available_locales' => static fn(): mixed => $locales,
        ]));
    }
}
