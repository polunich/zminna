<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Application\Finding;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Replacement\Application\Finding\FindTags;
use Polunich\Zminna\Replacement\Application\Finding\TagFinder;
use Polunich\Zminna\Replacement\Application\Report\Notification;
use Polunich\Zminna\Replacement\Application\Report\WrongUse;
use Polunich\Zminna\Replacement\Application\TextSink\TextSinks;
use Polunich\Zminna\Replacement\Domain\Finding\Finding;
use Polunich\Zminna\Replacement\Domain\Finding\FindingKind;
use Polunich\Zminna\Replacement\Domain\Finding\KeptReason;
use Polunich\Zminna\Replacement\Domain\Finding\PositionEncoding;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Replacement\Domain\TextSink;
use Polunich\Zminna\Tag\Domain\Scanner\Defect;
use Polunich\Zminna\Tag\Domain\Tag;
use Polunich\Zminna\Tests\Unit\Replacement\Application\TextSink\TextSinkFinderStub;
use Polunich\Zminna\Tests\Unit\Shared\Application\LifecycleStub;

final class FindTagsTest extends TestCase
{
    /**
     * a letter of two bytes and one unit of UTF-16,
     * then a self-closing tag, an opening tag with its closing tag,
     * and a text that starts as a tag and is none
     */
    private const TEXT = "\u{0446}: ((zminna source=a id=1 /))"
        . ' ((zminna source=b))x((/zminna)) ((zminna x';

    private LifecycleStub $lifecycle;

    protected function setUp(): void
    {
        $this->lifecycle = new LifecycleStub();
    }

    /**
     * each tag of a plain text shows its value,
     * and an opening tag and its closing tag name each other;
     * the bounds count code units of UTF-16
     */
    #[Test]
    public function findsEveryTagOfAPlainTextWithItsBounds(): void
    {
        self::assertEquals(
            [
                new Finding(
                    FindingKind::SelfClosingTag,
                    3,
                    29,
                    tag: new Tag(
                        '((zminna source=a id=1 /))',
                        'a',
                        ['id' => '1'],
                        false,
                    ),
                ),
                new Finding(
                    FindingKind::OpeningTag,
                    30,
                    49,
                    tag: new Tag('((zminna source=b))', 'b', [], true),
                    matchingTagIndex: 2,
                ),
                new Finding(FindingKind::ClosingTag, 50, 61, matchingTagIndex: 1),
                new Finding(
                    FindingKind::Defect,
                    62,
                    71,
                    defect: Defect::MissingEqualsSign,
                ),
            ],
            $this->find(
                self::TEXT,
                TextKind::PlainText,
                PositionEncoding::Utf16,
            ),
        );
    }

    #[Test]
    public function countsTheBoundsInTheEncoding(): void
    {
        $findings = $this->find(
            self::TEXT,
            TextKind::PlainText,
            PositionEncoding::Utf8,
        );

        self::assertSame(
            [[4, 30], [31, 50], [51, 62], [63, 72]],
            array_map(
                static fn(Finding $finding): array
                    => [$finding->start(), $finding->end()],
                $findings,
            ),
        );
    }

    #[Test]
    public function keepsEveryTagOfAVerbatimText(): void
    {
        $findings = $this->find(
            self::TEXT,
            TextKind::Verbatim,
            PositionEncoding::Utf8,
        );

        self::assertSame(
            [
                KeptReason::Verbatim,
                KeptReason::Verbatim,
                KeptReason::Verbatim,
                null,
            ],
            array_map(
                static fn(Finding $finding): ?KeptReason
                    => $finding->keptReason(),
                $findings,
            ),
        );
        self::assertSame(
            [null, null, null, null],
            array_map(
                static fn(Finding $finding): ?int => $finding->matchingTagIndex(),
                $findings,
            ),
        );
    }

    /**
     * in HTML a tag outside every text sink stays as written,
     * and an opening tag whose closing tag stands in no text sink
     * has no matching tag
     */
    #[Test]
    public function keepsTheTagsOfHtmlOutsideASinkOrWithoutAMatchingTag(): void
    {
        $findings = (new FindTags(
            new TagFinder(new TextSinks(new TextSinkFinderStub([
                0 => TextSink::inText(0, 0),
                1 => TextSink::inText(0, 0),
            ]))),
            $this->lifecycle,
        ))(
            self::TEXT,
            TextKind::Html,
            PositionEncoding::Utf8,
            new Notification(),
        );

        self::assertSame(
            [null, KeptReason::NoMatchingTag, KeptReason::NoTextSink, null],
            array_map(
                static fn(Finding $finding): ?KeptReason
                    => $finding->keptReason(),
                $findings,
            ),
        );
    }

    /**
     * as where the tag processor of WordPress
     * does not tell where its tokens stand
     */
    #[Test]
    public function keepsEveryTagOfHtmlWhoseTextSinksNothingTells(): void
    {
        $findings = (new FindTags(
            new TagFinder(new TextSinks(new TextSinkFinderStub(null))),
            $this->lifecycle,
        ))(
            self::TEXT,
            TextKind::Html,
            PositionEncoding::Utf8,
            new Notification(),
        );

        self::assertSame(
            [
                KeptReason::NoTextSink,
                KeptReason::NoTextSink,
                KeptReason::NoTextSink,
                null,
            ],
            array_map(
                static fn(Finding $finding): ?KeptReason
                    => $finding->keptReason(),
                $findings,
            ),
        );
    }

    /**
     * the matching tag is given by its place among all the findings,
     * the defects before it included
     */
    #[Test]
    public function findsTheTagsAfterADefect(): void
    {
        $findings = $this->find(
            '((zminna x ((zminna source=a))b((/zminna)) ((zminna y'
                . ' ((zminna source=c /))',
            TextKind::PlainText,
            PositionEncoding::Utf8,
        );

        self::assertSame(
            [
                [FindingKind::Defect, 0, 9, null],
                [FindingKind::OpeningTag, 11, 30, 2],
                [FindingKind::ClosingTag, 31, 42, 1],
                [FindingKind::Defect, 43, 52, null],
                [FindingKind::SelfClosingTag, 54, 75, null],
            ],
            array_map(
                static fn(Finding $finding): array => [
                    $finding->kind(),
                    $finding->start(),
                    $finding->end(),
                    $finding->matchingTagIndex(),
                ],
                $findings,
            ),
        );
    }

    #[Test]
    public function keepsAClosingTagWithoutAnOpeningTag(): void
    {
        $findings = $this->find(
            'a ((/zminna)) b',
            TextKind::PlainText,
            PositionEncoding::Utf8,
        );

        self::assertEquals(
            [
                new Finding(
                    FindingKind::ClosingTag,
                    2,
                    13,
                    keptReason: KeptReason::NoMatchingTag,
                ),
            ],
            $findings,
        );
    }

    /**
     * the text sinks of HTML depend on the attributes
     * that a plugin or the theme may narrow up to `init`;
     * a plain text is one text sink
     */
    #[Test]
    public function findsTheTagsOfHtmlOnlyAfterInit(): void
    {
        $this->lifecycle->hasCompletedInit = false;
        $notification = new Notification();
        $findTags = new FindTags(
            new TagFinder(new TextSinks(new TextSinkFinderStub([]))),
            $this->lifecycle,
        );

        $html = $findTags(
            self::TEXT,
            TextKind::Html,
            PositionEncoding::Utf8,
            $notification,
        );
        $plainText = $findTags(
            self::TEXT,
            TextKind::PlainText,
            PositionEncoding::Utf8,
            $notification,
        );

        self::assertSame([], $html);
        self::assertCount(4, $plainText);
        self::assertSame(
            [[WrongUse::EarlyRead, []]],
            $notification->wrongUses(),
        );
    }

    #[Test]
    public function findsNothingInATextWithoutTags(): void
    {
        self::assertSame(
            [],
            $this->find('price: 5', TextKind::Html, PositionEncoding::Utf16),
        );
    }

    /**
     * @return list<Finding>
     */
    private function find(
        string $text,
        TextKind $textKind,
        PositionEncoding $encoding,
    ): array {
        $findTags = new FindTags(
            new TagFinder(new TextSinks(new TextSinkFinderStub([]))),
            $this->lifecycle,
        );

        return $findTags(
            $text,
            $textKind,
            $encoding,
            new Notification(),
        );
    }
}
