<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Infrastructure\Formatting;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Source\Infrastructure\Formatting\IcuNumberingSystems;
use Polunich\Zminna\Source\Infrastructure\WordPressFailureReports;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

#[RequiresPhpExtension('intl')]
final class IcuNumberingSystemsTest extends WordPressTestCase
{
    /**
     * a locale, the one that its numbers are written in,
     * and the one that its dates are written in
     *
     * @return iterable<string, array{string, string, string}>
     */
    public static function writtenLocales(): iterable
    {
        yield 'locale that names no system' => ['ar-EG', 'ar-EG', 'ar-EG'];
        yield 'system with digits' => [
            'ja-u-nu-hanidec',
            'ja-u-nu-hanidec',
            'ja-u-nu-hanidec',
        ];
        yield 'system with rules' => ['ja-u-nu-jpan', 'ja', 'ja-u-nu-jpan'];
        yield 'system that ICU does not know' => ['ja-u-nu-zzzz', 'ja', 'ja'];
    }

    /**
     * a site may have intl throw its errors,
     * and otherwise intl returns `false` for some of them
     */
    #[Test]
    #[DataProvider('writtenLocales')]
    public function givesTheLocalesOfASiteThatHasIntlThrowItsErrors(
        string $identifier,
        string $numberIdentifier,
        string $dateIdentifier,
    ): void {
        $locale = Locale::fromIdentifier($identifier);
        $numberingSystems
            = new IcuNumberingSystems(new WordPressFailureReports());
        $locales = [];
        $setting = ini_set('intl.use_exceptions', '1');
        self::assertIsString($setting);

        try {
            self::triggeredErrors(
                static function () use (
                    $numberingSystems,
                    $locale,
                    &$locales,
                ): void {
                    $locales[] = $numberingSystems->numberLocale($locale);
                    $locales[] = $numberingSystems->dateLocale($locale);
                },
            );
        } finally {
            ini_set('intl.use_exceptions', $setting);
        }

        self::assertSame(
            [$numberIdentifier, $dateIdentifier],
            array_map(
                static fn(Locale $written): string => $written->identifier(),
                $locales,
            ),
        );
    }

    /**
     * one page may show numbers in several locales of a language
     */
    #[Test]
    public function writesTheNumbersOfATextInTheDigitsOfEachLocale(): void
    {
        $numberingSystems
            = new IcuNumberingSystems(new WordPressFailureReports());

        $texts = [
            $numberingSystems
                ->numbersText(Locale::fromIdentifier('ar-EG'), '1-2'),
            $numberingSystems
                ->numbersText(Locale::fromIdentifier('ar-AE'), '1-2'),
        ];

        self::assertSame(["\u{0661}-\u{0662}", '1-2'], $texts);
    }

    /**
     * the pattern that the data of ICU have for a number of Azerbaijani
     * in Arabic-Indic digits holds words before the digits
     */
    #[Test]
    public function writesDigitsAloneInALocaleWhosePatternHoldsWords(): void
    {
        $text = (new IcuNumberingSystems(new WordPressFailureReports()))
            ->numbersText(Locale::fromIdentifier('az-u-nu-arab'), '12');

        self::assertSame("\u{0661}\u{0662}", $text);
    }

    #[Test]
    public function namesTheNumberAndTheLocaleOfATextThatIcuDoesNotWrite(
    ): void {
        $numberingSystems
            = new IcuNumberingSystems(new WordPressFailureReports());

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage(
            'intl does not write the number 12 in the locale "ja-u-nu-zzzz": "',
        );

        $numberingSystems
            ->numbersText(Locale::fromIdentifier('ja-u-nu-zzzz'), '12');
    }
}
