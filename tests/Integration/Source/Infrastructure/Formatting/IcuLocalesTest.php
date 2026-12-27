<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Infrastructure\Formatting;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Source\Infrastructure\Formatting\IcuLocales;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

/**
 * runs where intl is loaded, as the image of the tests holds it
 */
final class IcuLocalesTest extends WordPressTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function heldLocales(): iterable
    {
        yield 'locale of its own' => ['de_DE'];
        yield 'language alone' => ['uk'];
        yield 'variant of WordPress over a locale of the data' => [
            'de_DE_formal',
        ];
        yield 'language that ICU names otherwise' => ['tl'];
    }

    #[Test]
    #[DataProvider('heldLocales')]
    public function holdsALocaleOfTheDataOrAMoreGeneralOne(
        string $code,
    ): void {
        self::assertTrue((new IcuLocales())->holds(self::locale($code)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function localesOutsideTheData(): iterable
    {
        yield 'language that ICU does not hold' => ['arg'];
        yield 'another language that ICU does not hold' => ['azb'];
        yield 'root of the data' => ['root'];
        yield 'undetermined language' => ['und'];
        yield 'no language' => ['x'];
        yield 'code longer than a locale of ICU' => [str_repeat('a', 200)];
    }

    #[Test]
    #[DataProvider('localesOutsideTheData')]
    public function holdsNoLocaleOutsideTheData(string $code): void
    {
        self::assertFalse((new IcuLocales())->holds(self::locale($code)));
    }

    /**
     * a site may have intl throw its errors (`intl.use_exceptions`)
     */
    #[Test]
    public function holdsNoLocaleThatIntlRefusesWithAnException(): void
    {
        ini_set('intl.use_exceptions', '1');

        try {
            self::assertFalse(
                (new IcuLocales())->holds(self::locale(str_repeat('a', 200))),
            );
        } finally {
            ini_restore('intl.use_exceptions');
        }
    }

    private static function locale(string $code): Locale
    {
        return new Locale($code, isLoadedByWordPress: false);
    }
}
