<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Placeholder\Domain;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Placeholder\Domain\Meaning;
use Polunich\Zminna\Placeholder\Domain\SiteTag;
use Polunich\Zminna\Tag\Domain\Scanner\Scanner;

final class MeaningTest extends TestCase
{
    /**
     * @return iterable<string, array{Meaning, string}>
     */
    public static function meanings(): iterable
    {
        yield 'the value of a self-closing tag' => [
            Meaning::value(self::siteTag('((zminna source=a id=1/))')),
            '((zminna source=a id=1/))',
        ];
        yield 'the value of a tag that hides its fallback' => [
            Meaning::value(self::siteTag('((zminna source=a id=1))')),
            '((zminna source=a id=1 /))',
        ];
        yield 'the start of a fallback' => [
            Meaning::fallbackStart(self::siteTag('((zminna source=a id=1))')),
            '((zminna source=a id=1))',
        ];
        yield 'the value of a tag with quotes' => [
            Meaning::value(self::siteTag('((zminna source=a id="1"/))')),
            '((zminna source=a id=&amp;#034;1&amp;#034; /))',
        ];
        yield 'the start of a fallback of a tag with quotes' => [
            Meaning::fallbackStart(self::siteTag('((zminna source=a id="))')),
            '((zminna source=a id=&amp;#034;))',
        ];
        yield 'the end of a fallback' => [
            Meaning::fallbackEnd('(( /zminna ))'),
            '(( /zminna ))',
        ];
        yield 'nothing' => [Meaning::nothing(), ''];
        yield 'an unreadable one' => [Meaning::unreadable(), ''];
    }

    #[Test]
    #[DataProvider('meanings')]
    public function givesTheTagWhosePlaceIsTaken(
        Meaning $meaning,
        string $tagText,
    ): void {
        self::assertSame($tagText, $meaning->tagText());
    }

    private static function siteTag(string $tagText): SiteTag
    {
        return new SiteTag((new Scanner())->tags($tagText)[0], 1);
    }
}
