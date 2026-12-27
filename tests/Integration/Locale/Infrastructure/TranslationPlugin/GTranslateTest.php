<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Locale\Infrastructure\TranslationPlugin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Infrastructure\TranslationPlugin\GTranslate;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;
use Polunich\Zminna\Tests\Integration\Locale\Infrastructure\PluginFunction\PluginFunctionsSpy;

final class GTranslateTest extends WordPressTestCase
{
    protected function tearDown(): void
    {
        unset($_SERVER['HTTP_X_GT_LANG']);

        parent::tearDown();
    }

    #[Test]
    public function isActiveWhereItsWidgetIsDeclared(): void
    {
        self::assertFalse(
            (new GTranslate(new PluginFunctionsSpy()))->isActive(),
        );
        self::assertTrue(self::active()->isActive());
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function headers(): iterable
    {
        yield 'language' => ['de', 'de'];
        yield 'language and region' => ['zh-CN', 'zh_CN'];
        yield 'region in small letters' => ['zh-tw', 'zh_TW'];
        yield 'code that ISO 639 withdrew' => ['iw', 'he'];
        yield 'other code that ISO 639 withdrew' => ['jw', 'jv'];
        yield 'withdrawn code in capitals' => ['IW', 'he'];
        yield 'text that is no code' => ['<b>de</b>', null];
        yield 'empty text' => ['', null];
    }

    #[Test]
    #[DataProvider('headers')]
    public function givesTheLocaleCodeOfTheHeaderOfTheLanguage(
        string $header,
        ?string $code,
    ): void {
        $_SERVER['HTTP_X_GT_LANG'] = $header;

        self::assertSame(
            $code,
            self::active()->pageLocaleCode()?->text(),
        );
    }

    /**
     * the free widget translates in the browser,
     * and a page in the original language comes without the header
     */
    #[Test]
    public function leavesTheLocaleOfAPageWithoutTheHeaderToWordPress(): void
    {
        self::assertNull(self::active()->pageLocaleCode());
    }

    #[Test]
    public function namesTheHeaderOfTheLocale(): void
    {
        self::assertSame('X-GT-Lang', self::active()->localeHeader());
    }

    #[Test]
    public function offersNoListOfLocales(): void
    {
        self::assertNull(self::active()->locales());
    }

    private static function active(): GTranslate
    {
        return new GTranslate(new PluginFunctionsSpy([
            'GTranslate::get_widget_code' => static fn(): string => '',
        ]));
    }
}
