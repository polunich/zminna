<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Domain\Replacer;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Replacement\Domain\Finding\KeptReason;
use Polunich\Zminna\Replacement\Domain\Replacer\TextTags;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Replacement\Domain\TextSink;
use Polunich\Zminna\Tag\Domain\Scanner\Scanner;

final class TextTagsTest extends TestCase
{
    /**
     * a self-closing tag, a fallback between an opening and a closing tag,
     * and an opening tag that nothing closes
     */
    private const TEXT = '((zminna source=a /))'
        . '((zminna source=b))x((/zminna))'
        . '((zminna source=c))';

    #[Test]
    public function givesTheMatchingTagOfEachTag(): void
    {
        $textTags = self::textTags(TextKind::Html, self::sinks());

        self::assertSame([[1, 2]], $textTags->pairs);
        self::assertSame(
            [null, 2, 1, null],
            array_map($textTags->matchingTagIndex(...), range(0, 3)),
        );
    }

    /**
     * the kind of the text, the text sinks of its tags,
     * and why each tag stays as written, or null where it is replaced
     *
     * @return iterable<string, array{
     *     TextKind,
     *     array<int, TextSink>,
     *     list<KeptReason|null>,
     * }>
     */
    public static function keptReasons(): iterable
    {
        yield 'every tag in one text sink' => [
            TextKind::Html,
            self::sinks(),
            [null, null, null, KeptReason::NoMatchingTag],
        ];
        yield 'no tag in a text sink' => [
            TextKind::Html,
            [],
            array_fill(0, 4, KeptReason::NoTextSink),
        ];
        yield 'closing tag outside every text sink' => [
            TextKind::Html,
            array_diff_key(self::sinks(), [2 => true]),
            [
                null,
                KeptReason::NoMatchingTag,
                KeptReason::NoTextSink,
                KeptReason::NoMatchingTag,
            ],
        ];
        yield 'verbatim text' => [
            TextKind::Verbatim,
            [],
            array_fill(0, 4, KeptReason::Verbatim),
        ];
    }

    /**
     * @param array<int, TextSink> $sinks
     * @param list<KeptReason|null> $keptReasons
     */
    #[Test]
    #[DataProvider('keptReasons')]
    public function tellsWhyATagStaysAsWritten(
        TextKind $textKind,
        array $sinks,
        array $keptReasons,
    ): void {
        $textTags = self::textTags($textKind, $sinks);

        self::assertSame(
            $keptReasons,
            array_map($textTags->keptReason(...), range(0, 3)),
        );
    }

    /**
     * the tags of the text, all in the same text sink
     *
     * @return array<int, TextSink>
     */
    private static function sinks(): array
    {
        return array_fill(0, 4, TextSink::inText(1, 0));
    }

    /**
     * @param array<int, TextSink> $sinks
     */
    private static function textTags(TextKind $textKind, array $sinks): TextTags
    {
        return new TextTags(
            $textKind,
            self::TEXT,
            (new Scanner())->tokens(self::TEXT),
            $sinks,
        );
    }
}
