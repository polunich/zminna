<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Infrastructure\Formatting;

use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Source\Infrastructure\Formatting\IcuDates;
use Polunich\Zminna\Source\Infrastructure\Formatting\IcuNumberingSystems;
use Polunich\Zminna\Source\Infrastructure\WordPressFailureReports;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

#[RequiresPhpExtension('intl')]
final class IcuDatesTest extends WordPressTestCase
{
    /**
     * a pattern that is searched again for each of its characters
     * takes minutes at this length
     */
    #[Test]
    public function writesADateInALongPattern(): void
    {
        $marks = str_repeat('.', 100_000);

        $dates = new IcuDates(
            new IcuNumberingSystems(new WordPressFailureReports()),
        );
        $text = $dates->patternText(
            Locale::fromIdentifier('uk'),
            new \DateTimeImmutable('2026-03-05 00:00:00 UTC'),
            new \DateTimeZone('UTC'),
            "j{$marks}F",
        );

        // no message of a failure prints the text
        self::assertTrue(
            $text === "5{$marks}\u{0431}\u{0435}\u{0440}\u{0435}"
                . "\u{0437}\u{043D}\u{044F}",
        );
    }
}
