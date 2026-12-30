<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Infrastructure\Formatting;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Source\Infrastructure\Formatting\IcuLocales;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

final class IcuLocalesTest extends WordPressTestCase
{
    /**
     * a well-formed identifier,
     * longer than intl takes for the name of a locale
     */
    private const LONG_IDENTIFIER = 'de-x-aaaaaaaa-bbbbbbbb-cccccccc-dddddddd'
        . '-eeeeeeee-ffffffff-gggggggg-hhhhhhhh-iiiiiiii-jjjjjjjj-kkkkkkkk'
        . '-llllllll-mmmmmmmm-nnnnnnnn-oooooooo-pppppppp-qqqqqqqq-rrrrrrrr'
        . '-ssssssss';

    /**
     * @return iterable<string, array{string}>
     */
    public static function heldLocales(): iterable
    {
        yield 'locale of its own' => ['de-DE'];
        yield 'language alone' => ['uk'];
        yield 'variant over a locale of the data' => ['de-DE-formal'];
        yield 'keyword over a locale of the data' => ['de-DE-u-nu-latn'];
        yield 'language that ICU names otherwise' => ['tl'];
    }

    #[Test]
    #[RequiresPhpExtension('intl')]
    #[DataProvider('heldLocales')]
    public function holdsALocaleOfTheDataOrAMoreGeneralOne(
        string $identifier,
    ): void {
        self::assertTrue(
            (new IcuLocales())->holds(Locale::fromIdentifier($identifier)),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function localesOutsideTheData(): iterable
    {
        yield 'language that ICU does not hold' => ['arg'];
        yield 'another language that ICU does not hold' => ['azb'];
        yield 'undetermined language' => ['und'];
        yield 'undetermined language with a private use' => ['und-x-formal'];
        yield 'identifier longer than intl takes' => [
            self::LONG_IDENTIFIER,
        ];
    }

    #[Test]
    #[DataProvider('localesOutsideTheData')]
    public function holdsNoLocaleOutsideTheData(string $identifier): void
    {
        self::assertFalse(
            (new IcuLocales())->holds(Locale::fromIdentifier($identifier)),
        );
    }

    /**
     * a site may have intl throw its errors (`intl.use_exceptions`)
     */
    #[Test]
    #[RequiresPhpExtension('intl')]
    public function holdsNoLocaleThatIntlRefusesWithAnException(): void
    {
        ini_set('intl.use_exceptions', '1');

        try {
            self::assertFalse(
                (new IcuLocales())->holds(
                    Locale::fromIdentifier(self::LONG_IDENTIFIER),
                ),
            );
        } finally {
            ini_restore('intl.use_exceptions');
        }
    }

    #[Test]
    public function holdsNoLocaleWithoutIntl(): void
    {
        self::skipWithIntl();

        self::assertFalse(
            (new IcuLocales())->holds(Locale::fromIdentifier('de-DE')),
        );
    }
}
