<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Replacement\Application\Replacer;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Application\TranslationPlugin\Plugins;
use Polunich\Zminna\Locale\Application\TranslationPlugin\ShownValues;
use Polunich\Zminna\Placeholder\Application\Placeholders;
use Polunich\Zminna\Placeholder\Domain\Meaning;
use Polunich\Zminna\Placeholder\Domain\SiteTag;
use Polunich\Zminna\Replacement\Application\Replacer\PlaceholderReplacer;
use Polunich\Zminna\Replacement\Application\Replacer\TagResolver;
use Polunich\Zminna\Replacement\Application\Replacer\WrittenCharacterReferences;
use Polunich\Zminna\Replacement\Application\Report\Failure;
use Polunich\Zminna\Replacement\Application\Report\Notification;
use Polunich\Zminna\Replacement\Application\Report\WrongUse;
use Polunich\Zminna\Replacement\Application\TextSink\TextSinks;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Replacement\Infrastructure\WordPressHtmlEscaper;
use Polunich\Zminna\Shared\Infrastructure\WordPressSites;
use Polunich\Zminna\Source\Application\Registry\Registry;
use Polunich\Zminna\Source\Domain\Lookup\Reason;
use Polunich\Zminna\Tag\Domain\Scanner\Scanner;
use Polunich\Zminna\Tests\BacktrackLimit;
use Polunich\Zminna\Tests\Extensions;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;
use Polunich\Zminna\Tests\Integration\Source\Application\InMemorySource;
use Polunich\Zminna\Tests\Unit\Locale\Application\TranslationPlugin\TranslationPluginSpy;
use Polunich\Zminna\Tests\Unit\Replacement\Application\Report\FailureReportsSpy;
use Polunich\Zminna\Tests\Unit\Replacement\Application\TextSink\TextSinkFinderStub;

/**
 * what takes the place of the placeholders of a text
 */
final class PlaceholderReplacerTest extends WordPressTestCase
{
    /**
     * a string in the form of a placeholder that the site did not sign
     */
    private const UNREADABLE = 'ZmInNa0123456789abcdefghijZ';

    private InMemorySource $source;

    private Placeholders $placeholders;

    private FailureReportsSpy $failureReports;

    private ShownValues $shownValues;

    private PlaceholderReplacer $placeholderReplacer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->source = new InMemorySource([
            'a' => 'one',
            'b' => 'two',
            'markup' => '<b>Tom & Jerry</b>',
            'long' => str_repeat('a', 100_000),
        ]);
        add_action(
            'zminna_register',
            function (Registry $registry): void {
                $registry->registerSource($this->source);
            },
        );
        $this->placeholders = self::placeholders();
        $this->failureReports = new FailureReportsSpy();
        $this->shownValues = new ShownValues(
            new Plugins([new TranslationPluginSpy()], Extensions::calls()),
        );
        $this->placeholderReplacer
            = $this->placeholderReplacer(self::textSinks());
    }

    #[Test]
    public function putsTheValueOfATagInPlaceOfItsPlaceholder(): void
    {
        $replaced = $this->placeholderReplacer->replaceWithValues(
            't ' . $this->value('markup') . '.',
            TextKind::PlainText,
            new Notification(),
        );

        self::assertSame('t <b>Tom & Jerry</b>.', $replaced);
    }

    #[Test]
    public function encodesAValueForTheTextSinkOfItsPlaceholder(): void
    {
        $placeholder = $this->value('markup');

        $replaced = $this->placeholderReplacer->replaceWithValues(
            "<p title=\"{$placeholder}\">{$placeholder}</p>",
            TextKind::Html,
            new Notification(),
        );

        self::assertSame(
            '<p title="&lt;b&gt;Tom &amp; Jerry&lt;/b&gt;">'
                . '&lt;b&gt;Tom &amp; Jerry&lt;/b&gt;</p>',
            $replaced,
        );
    }

    /**
     * code may keep a text with its placeholders, as in a cache,
     * and show it in a later request
     */
    #[Test]
    public function putsTheValueInPlaceOfAPlaceholderOfAnotherRequest(): void
    {
        $kept = 't ' . self::placeholders()->of(Meaning::value(
            self::siteTag(InMemorySource::tag('a')),
        ));

        self::assertSame(
            't one',
            $this->placeholderReplacer->replaceWithValues(
                $kept,
                TextKind::PlainText,
                new Notification(),
            ),
        );
    }

    /**
     * a value in an address would lead a reader where its source says
     */
    #[Test]
    public function readsNoValueForAPlaceholderOutsideEveryTextSink(): void
    {
        $replaced = $this->placeholderReplacer->replaceWithValues(
            '<a href="/' . $this->value('a') . '">' . $this->value('b')
                . '</a>',
            TextKind::Html,
            new Notification(),
        );

        self::assertSame('<a href="/">two</a>', $replaced);
        self::assertSame([['b']], $this->source->lookups);
    }

    #[Test]
    public function showsAFallbackWhoseTagHasNoValue(): void
    {
        $replaced = $this->placeholderReplacer->replaceWithValues(
            '<p>' . $this->fallbackStart('missing') . 'f ' . $this->value('a')
                . $this->fallbackEnd() . '</p>',
            TextKind::Html,
            new Notification(),
        );

        self::assertSame('<p>f one</p>', $replaced);
    }

    /**
     * a tag in a fallback that no reader sees is not read
     */
    #[Test]
    public function hidesAFallbackWhoseTagHasAValue(): void
    {
        $replaced = $this->placeholderReplacer->replaceWithValues(
            '<p>' . $this->fallbackStart('a') . 'f ' . $this->value('b')
                . $this->fallbackEnd() . '</p>',
            TextKind::Html,
            new Notification(),
        );

        self::assertSame('<p>one</p>', $replaced);
        self::assertSame([['a']], $this->source->lookups);
    }

    #[Test]
    public function announcesTheTagsWithoutAValueThatDecideWhatAReaderSees(): void
    {
        $unresolved = self::reportsOf('zminna_tag_unresolved');

        $this->placeholderReplacer->replaceWithValues(
            '<p>' . $this->value('missing') . $this->fallbackStart('other')
                . 'f' . $this->fallbackEnd() . $this->value('a') . '</p>'
                . '<a href="' . $this->value('gone') . '">t</a>',
            TextKind::Html,
            new Notification(),
        );

        self::assertEqualsCanonicalizing(
            [
                [InMemorySource::tag('missing'), Reason::ValueNotFound],
                [InMemorySource::openingTag('other'), Reason::ValueNotFound],
            ],
            $unresolved->calls,
        );
    }

    /**
     * a visitor may write such a string, and other code may cut a placeholder
     */
    #[Test]
    public function showsNothingInPlaceOfAStringThatNobodyCanRead(): void
    {
        $replaced = $this->placeholderReplacer->replaceWithValues(
            '<p>t ' . self::UNREADABLE . '.</p><p>' . self::UNREADABLE . '</p>',
            TextKind::Html,
            new Notification(),
        );

        self::assertSame('<p>t .</p><p></p>', $replaced);
        self::assertSame(
            [Failure::TextHeldUnreadablePlaceholder],
            array_column($this->failureReports->failures, 1),
        );
    }

    /**
     * the string may be the author's own, as a part of an address
     */
    #[Test]
    public function keepsAStringThatNobodyCanReadWhereNoReaderSeesIt(): void
    {
        $html = '<a href="/' . self::UNREADABLE . '">t</a>';

        self::assertSame(
            $html,
            $this->placeholderReplacer
                ->replaceWithValues($html, TextKind::Html, new Notification()),
        );
        self::assertSame([], $this->failureReports->failures);
    }

    #[Test]
    public function showsNothingInPlaceOfTheCopiesThatMakeATextTooLong(): void
    {
        $replaced = $this->placeholderReplacer->replaceWithValues(
            str_repeat($this->value('long') . ' ', 12),
            TextKind::PlainText,
            new Notification(),
        );

        self::assertSame(
            str_repeat(str_repeat('a', 100_000) . ' ', 11) . ' ',
            $replaced,
        );
        self::assertSame(
            [Failure::TextHeldTooManyCopies],
            array_column($this->failureReports->failures, 1),
        );
    }

    #[Test]
    public function reportsNoTextThatItsValuesMakeNoLongerThanTheLimit(): void
    {
        $replaced = $this->placeholderReplacer->replaceWithValues(
            str_repeat($this->value('long') . ' ', 11),
            TextKind::PlainText,
            new Notification(),
        );

        self::assertSame(11 * 100_001, strlen($replaced));
        self::assertSame([], $this->failureReports->failures);
    }

    /**
     * the state of an interactive block holds a text that a script shows
     * beside strings that it uses otherwise, such as an address
     */
    #[Test]
    public function putsNoValueIntoAPlainTextThatNoReaderSees(): void
    {
        $replaced = $this->placeholderReplacer->replaceWithValuesInTexts([
            ['t ' . $this->value('a'), true],
            ['https://example.org/' . $this->value('b'), false],
        ], new Notification());

        self::assertSame(['t one', 'https://example.org/'], $replaced);
        self::assertSame([['a']], $this->source->lookups);
    }

    #[Test]
    public function readsTheTagsOfAllThePlainTextsAtOnce(): void
    {
        $replaced = $this->placeholderReplacer->replaceWithValuesInTexts([
            [$this->value('a'), true],
            [$this->value('b'), true],
        ], new Notification());

        self::assertSame(['one', 'two'], $replaced);
        self::assertSame([['a', 'b']], $this->source->lookups);
    }

    /**
     * a text that ends up inside the tag of an element holds no value:
     * what is around it there is unknown
     */
    #[Test]
    public function putsNoValueIntoHtmlThatGoesIntoTheTagOfAnElement(): void
    {
        $replaced = $this->placeholderReplacer->replaceWithNothing(
            '<p>t ' . $this->value('a') . '.</p>',
            new Notification(),
        );

        self::assertSame('<p>t .</p>', $replaced);
        self::assertSame([], $this->source->lookups);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function fallbackTags(): iterable
    {
        yield 'a value that hides the fallback' => ['a', '<p></p>'];
        yield 'no value' => ['missing', '<p>f</p>'];
    }

    #[Test]
    #[DataProvider('fallbackTags')]
    public function decidesTheFallbacksOfHtmlThatHoldsNoValue(
        string $key,
        string $replaced,
    ): void {
        self::assertSame(
            $replaced,
            $this->placeholderReplacer->replaceWithNothing(
                '<p>' . $this->fallbackStart($key) . 'f' . $this->fallbackEnd()
                    . '</p>',
                new Notification(),
            ),
        );
    }

    /**
     * a plugin that translates the output keeps the shown values as they are,
     * and a value that only decides a fallback is not shown
     */
    #[Test]
    public function recordsNoValueThatNoReaderSees(): void
    {
        $this->placeholderReplacer->replaceWithNothing(
            '<p>' . $this->fallbackStart('a') . 'f' . $this->fallbackEnd()
                . '</p>',
            new Notification(),
        );

        self::assertSame([], $this->shownValues->texts());
    }

    /**
     * the author of the text wrote each tag where it stands
     */
    #[Test]
    public function putsTheTagsBackWhereverTheirPlaceholdersStand(): void
    {
        $replaced = $this->placeholderReplacer->replaceWithTags(
            '<a href="' . $this->value('a') . '">'
                . $this->fallbackStart('b') . 'f' . $this->fallbackEnd()
                . '</a>',
            TextKind::Html,
        );

        self::assertSame(
            '<a href="' . InMemorySource::tag('a') . '">'
                . InMemorySource::withFallback('b', 'f') . '</a>',
            $replaced,
        );
        self::assertSame([], $this->source->lookups);
    }

    /**
     * the placeholder of a tag whose value hid its fallback
     * stands for both: the fallback is gone
     */
    #[Test]
    public function writesATagWithoutItsHiddenFallbackAsSelfClosing(): void
    {
        $placeholder = $this->placeholders->of(Meaning::value(
            self::siteTag(InMemorySource::openingTag('a')),
        ));

        self::assertSame(
            't ' . InMemorySource::tag('a'),
            $this->placeholderReplacer
                ->replaceWithTags("t {$placeholder}", TextKind::PlainText),
        );
    }

    #[Test]
    public function putsNothingBackInPlaceOfAPlaceholderThatTellsNoTag(): void
    {
        $replaced = $this->placeholderReplacer->replaceWithTags(
            '<p>t ' . $this->placeholders->of(Meaning::nothing()) . '.</p>'
                . '<p>' . self::UNREADABLE . '</p>'
                . '<a href="/' . self::UNREADABLE . '">'
                . $this->value('a') . '</a>',
            TextKind::Html,
        );

        self::assertSame(
            '<p>t .</p><p></p><a href="/' . self::UNREADABLE . '">'
                . InMemorySource::tag('a') . '</a>',
            $replaced,
        );
        self::assertSame(
            [Failure::TextHeldUnreadablePlaceholder],
            array_column($this->failureReports->failures, 1),
        );
    }

    /**
     * in a text that is kept such a string may be the author's own
     */
    #[Test]
    public function keepsAStringThatNobodyCanReadInATextWithReadableValues(): void
    {
        $replaced = $this->placeholderReplacer->replaceReadableWithValues(
            '<p>' . self::UNREADABLE . ' ' . $this->value('markup') . '</p>',
            TextKind::Html,
            new Notification(),
        );

        self::assertSame(
            '<p>' . self::UNREADABLE
                . ' &lt;b&gt;Tom &amp; Jerry&lt;/b&gt;</p>',
            $replaced,
        );
        self::assertSame([], $this->failureReports->failures);
    }

    #[Test]
    public function keepsAStringThatNobodyCanReadInATextWithReadableTags(): void
    {
        $replaced = $this->placeholderReplacer->replaceReadableWithTags(
            '<p>' . self::UNREADABLE . ' ' . $this->value('a')
                . $this->placeholders->of(Meaning::nothing()) . '</p>',
        );

        self::assertSame(
            '<p>' . self::UNREADABLE . ' ' . InMemorySource::tag('a') . '</p>',
            $replaced,
        );
        self::assertSame([], $this->failureReports->failures);
    }

    /**
     * without a placeholder the text around it may make a tag of HTML,
     * and nothing tells there whether a reader sees the place as text
     */
    #[Test]
    public function keepsThePlaceholdersOfHtmlWhoseTextSinksNothingTells(): void
    {
        $html = '<p><' . $this->value('a') . 'script>'
            . $this->placeholders->of(Meaning::nothing()) . '</p>';

        $replaced = $this->placeholderReplacerWithoutTextSinks()
            ->replaceWithValues($html, TextKind::Html, new Notification());

        self::assertSame($html, $replaced);
        self::assertSame([], $this->source->lookups);
    }

    #[Test]
    public function putsOnlyTheTagsBackIntoHtmlWhoseTextSinksNothingTells(): void
    {
        $nothing = $this->placeholders->of(Meaning::nothing());

        $replaced = $this->placeholderReplacerWithoutTextSinks()->replaceWithTags(
            '<p>' . $this->value('a') . " <{$nothing}script></p>",
            TextKind::Html,
        );

        self::assertSame(
            '<p>' . InMemorySource::tag('a') . " <{$nothing}script></p>",
            $replaced,
        );
    }

    /**
     * nothing tells then what a value makes of the text around it.
     * the callback of `esc_html` exhausts the limit once the value is escaped,
     * so that the engine gives up the search after that
     */
    #[Test]
    public function keepsThePlaceholdersOfATextWhenPhpGivesUpASearch(): void
    {
        $html = '<p><' . $this->value('a') . 'script></p>';
        add_filter('esc_html', static function (string $text): string {
            BacktrackLimit::exhaust();

            return $text;
        });

        $replaced = BacktrackLimit::restoredAfter(
            fn(): string => $this->placeholderReplacer
                ->replaceWithValues($html, TextKind::Html, new Notification()),
        );

        self::assertSame($html, $replaced);
        self::assertSame([['a']], $this->source->lookups);
        self::assertSame(
            [[Failure::RegularExpressionFailed, ['Backtrack limit exhausted']]],
            array_map(
                static fn(array $failure): array => [$failure[1], $failure[2]],
                $this->failureReports->failures,
            ),
        );
    }

    /**
     * no source may be read before the end of `init`
     */
    #[Test]
    public function putsTheTagsBackBeforeInit(): void
    {
        $html = '<p>' . $this->value('a') . $this->fallbackStart('b') . 'f'
            . $this->fallbackEnd() . '</p>';
        self::rewindBeforeInit();
        $notification = new Notification();

        $replaced = $this->placeholderReplacer
            ->replaceWithValues($html, TextKind::Html, $notification);

        self::assertSame(
            '<p>' . InMemorySource::tag('a')
                . InMemorySource::withFallback('b', 'f') . '</p>',
            $replaced,
        );
        self::assertSame([], $this->source->lookups);
        self::assertSame(
            [[WrongUse::EarlyRead, []]],
            $notification->wrongUses(),
        );
    }

    /**
     * no value is asked for in place of a string that tells no tag
     */
    #[Test]
    public function notesNoEarlyReadOfATextWithoutATag(): void
    {
        self::rewindBeforeInit();
        $notification = new Notification();

        $this->placeholderReplacer->replaceWithValues(
            't ' . self::placeholders()->of(Meaning::nothing()),
            TextKind::Html,
            $notification,
        );

        self::assertSame([], $notification->wrongUses());
    }

    /**
     * the replacer of a site whose HTML cannot be read,
     * as where the tag processor of WordPress
     * does not tell where its tokens stand
     */
    private function placeholderReplacerWithoutTextSinks(): PlaceholderReplacer
    {
        return $this->placeholderReplacer(
            new TextSinks(new TextSinkFinderStub(null)),
        );
    }

    private function placeholderReplacer(
        TextSinks $textSinks,
    ): PlaceholderReplacer {
        return new PlaceholderReplacer(
            $this->placeholders,
            $textSinks,
            new TagResolver(
                self::reader(),
                new WordPressSites(),
                self::replacementHooks(),
                new WordPressHtmlEscaper(),
                $this->shownValues,
            ),
            $this->failureReports,
            new WrittenCharacterReferences(),
        );
    }

    /**
     * the placeholder of the self-closing tag of the key
     */
    private function value(string $key): string
    {
        return $this->placeholders->of(Meaning::value(
            self::siteTag(InMemorySource::tag($key)),
        ));
    }

    /**
     * the placeholder of the tag of the key that opens a fallback
     */
    private function fallbackStart(string $key): string
    {
        return $this->placeholders->of(Meaning::fallbackStart(
            self::siteTag(InMemorySource::openingTag($key)),
        ));
    }

    private function fallbackEnd(): string
    {
        return $this->placeholders->of(Meaning::fallbackEnd('((/zminna))'));
    }

    /**
     * the tag of the text on the current site
     */
    private static function siteTag(string $tagText): SiteTag
    {
        return new SiteTag(
            (new Scanner())->tags($tagText)[0],
            get_current_blog_id(),
        );
    }
}
