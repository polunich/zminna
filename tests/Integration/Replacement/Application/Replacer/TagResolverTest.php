<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Replacement\Application\Replacer;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Application\TranslationPlugin\Plugins;
use Polunich\Zminna\Locale\Application\TranslationPlugin\ShownValues;
use Polunich\Zminna\Placeholder\Domain\SiteTag;
use Polunich\Zminna\Replacement\Application\Replacer\TagResolver;
use Polunich\Zminna\Replacement\Domain\TextSink;
use Polunich\Zminna\Replacement\Infrastructure\WordPressHtmlEscaper;
use Polunich\Zminna\Shared\Infrastructure\WordPressSites;
use Polunich\Zminna\Source\Application\Registry\Registry;
use Polunich\Zminna\Source\Domain\Lookup\Reason;
use Polunich\Zminna\Source\Domain\Lookup\Result;
use Polunich\Zminna\Tag\Domain\Scanner\Scanner;
use Polunich\Zminna\Tests\Extensions;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;
use Polunich\Zminna\Tests\Integration\Source\Application\InMemorySource;
use Polunich\Zminna\Tests\Unit\Locale\Application\TranslationPlugin\TranslationPluginSpy;

final class TagResolverTest extends WordPressTestCase
{
    private InMemorySource $source;

    private ShownValues $shownValues;

    private TagResolver $tagResolver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->source = new InMemorySource(['quantity' => '12']);
        add_action(
            'zminna_register',
            function (Registry $registry): void {
                $registry->registerSource($this->source);
            },
        );
        $this->shownValues = new ShownValues(
            new Plugins([new TranslationPluginSpy()], Extensions::calls()),
        );
        $this->tagResolver = new TagResolver(
            self::reader(),
            new WordPressSites(),
            self::replacementHooks(),
            new WordPressHtmlEscaper(),
            $this->shownValues,
        );
    }

    #[Test]
    public function givesTheResultOfEachTagUnderItsKey(): void
    {
        $results = $this->tagResolver->results([
            'b' => self::siteTag('missing'),
            'a' => self::siteTag('quantity'),
        ]);

        self::assertSame(['b', 'a'], array_keys($results ?? []));
        self::assertSame(
            Reason::ValueNotFound,
            ($results['b'] ?? null)?->reason(),
        );
        self::assertSame('12', ($results['a'] ?? null)?->value());
        self::assertSame([['missing', 'quantity']], $this->source->lookups);
    }

    /**
     * a kept text may hold the placeholder of a tag of a site
     * that the network has no more
     */
    #[Test]
    public function readsNoTagOfASiteThatIsGone(): void
    {
        $results = $this->tagResolver->results([
            self::siteTag('quantity', 999_999),
            self::siteTag('quantity'),
        ]);

        self::assertSame(
            Reason::ObjectNotFound,
            ($results[0] ?? null)?->reason(),
        );
        self::assertSame('12', ($results[1] ?? null)?->value());
        self::assertSame([['quantity']], $this->source->lookups);
    }

    #[Test]
    public function readsEachTagOnItsSite(): void
    {
        self::skipWithoutNetwork();
        $siteId = self::factory()->blog->create();
        $readOn = [];
        add_filter(
            'zminna_value_text',
            static function (string $text) use (&$readOn): string {
                $readOn[] = get_current_blog_id();

                return $text;
            },
        );

        $this->tagResolver->results([
            self::siteTag('quantity', $siteId),
            self::siteTag('quantity'),
        ]);

        self::assertSame([$siteId, get_current_blog_id()], $readOn);
    }

    /**
     * the result of a tag, and whether the tag shows it
     * in place of its fallback
     *
     * @return iterable<string, array{Result, bool}>
     */
    public static function results(): iterable
    {
        yield 'a value' => [Result::withValue('12'), true];
        yield 'an empty value' => [Result::withValue(''), false];
        yield 'no value' => [
            Result::withoutValue(Reason::ValueNotFound),
            false,
        ];
    }

    #[Test]
    #[DataProvider('results')]
    public function tellsWhetherAValueHidesTheFallbackOfItsTag(
        Result $result,
        bool $hidesFallback,
    ): void {
        self::assertSame($hidesFallback, TagResolver::hidesFallback($result));
    }

    #[Test]
    public function encodesAValueForEachKindOfTextSink(): void
    {
        $insertion = $this->tagResolver
            ->prepareInsertion(Result::withValue('<b> & "c"'));

        self::assertSame(
            [
                '<b> & "c"',
                '&lt;b&gt; &amp; &quot;c&quot;',
                '&lt;b&gt; &amp; &quot;c&quot;',
                '\u0026lt;b\u0026gt; \u0026amp; \u0026quot;c\u0026quot;',
                '\u003Cb\u003E \u0026 \u0022c\u0022',
            ],
            [
                $insertion->in(TextSink::inPlainText()),
                $insertion->in(TextSink::inText(0, 0)),
                $insertion->in(TextSink::inAttribute(0, 'title')),
                $insertion->in(TextSink::inBlockDelimiter(0)),
                $insertion->in(TextSink::inInteractivityContext(
                    0,
                    'data-wp-context',
                    "$['alt']",
                )),
            ],
        );
    }

    /**
     * @return iterable<string, array{Result, list<string>}>
     */
    public static function recordedTexts(): iterable
    {
        yield 'localized, in a plain text and in HTML' => [
            Result::withLocalizedValue('5 cats & dogs'),
            ['5 cats & dogs', '5 cats &amp; dogs'],
        ];
        yield 'without a letter' => [Result::withValue('1234.5'), ['1234.5']];
        yield 'words to translate' => [Result::withValue('cats'), []];
        yield 'words of another script' => [Result::withValue("\u{732B}"), []];
    }

    /**
     * a plugin that translates the output keeps the recorded texts as they are
     *
     * @param list<string> $texts
     */
    #[Test]
    #[DataProvider('recordedTexts')]
    public function recordsAValueThatHoldsNothingToTranslate(
        Result $result,
        array $texts,
    ): void {
        $this->tagResolver->prepareInsertion($result);

        self::assertSame($texts, $this->shownValues->texts());
    }

    #[Test]
    public function putsNothingInPlaceOfATagWithoutAValue(): void
    {
        $insertion = $this->tagResolver
            ->prepareInsertion(Result::withoutValue(Reason::ValueNotFound));

        self::assertSame('', $insertion->in(TextSink::inText(0, 0)));
        self::assertSame([], $this->shownValues->texts());
    }

    /**
     * the same tag stands for the same value however it is written
     */
    #[Test]
    public function announcesEachDifferentTagWithoutAValueOnce(): void
    {
        $unresolved = self::reportsOf('zminna_tag_unresolved');
        $first = self::siteTagOf(
            '((zminna source=acme/a b=1 format=number format_decimals=2'
                . ' format_sign=always a=2 /))',
        );
        $same = self::siteTagOf(
            '((zminna  format_sign=always source=acme/a a=2 b=1'
                . ' format_decimals=2 format=number))',
        );
        $others = array_map(self::siteTagOf(...), [
            '((zminna source=acme/a b=1 format=number format_decimals=3'
                . ' format_sign=always a=2 /))',
            '((zminna source=acme/a b=1 format=currency format_decimals=2'
                . ' format_sign=always a=2 /))',
            '((zminna source=acme/b b=1 format=number format_decimals=2'
                . ' format_sign=always a=2 /))',
            '((zminna source=acme/a b=2 format=number format_decimals=2'
                . ' format_sign=always a=2 /))',
        ]);
        $other = self::siteTag('missing');
        $resolved = self::siteTag('quantity');

        $this->tagResolver->announceUnresolved([
            [$first, Result::withoutValue(Reason::SourceNotRegistered)],
            [$resolved, Result::withValue('12')],
            [$same, Result::withoutValue(Reason::SourceNotRegistered)],
            ...array_map(
                static fn(SiteTag $siteTag): array => [
                    $siteTag,
                    Result::withoutValue(Reason::SourceNotRegistered),
                ],
                $others,
            ),
            [$other, Result::withoutValue(Reason::ValueNotFound)],
        ]);

        self::assertSame(
            [
                [$first->tag->text(), Reason::SourceNotRegistered],
                ...array_map(
                    static fn(SiteTag $siteTag): array => [
                        $siteTag->tag->text(),
                        Reason::SourceNotRegistered,
                    ],
                    $others,
                ),
                [$other->tag->text(), Reason::ValueNotFound],
            ],
            $unresolved->calls,
        );
    }

    /**
     * a listener may log the title of the post, whose tag has no value
     */
    #[Test]
    public function announcesNoTagAgainInATextThatItsListenerShows(): void
    {
        $missing = self::siteTag('missing');
        $other = self::siteTag('other');
        $entries = [
            [$missing, Result::withoutValue(Reason::ValueNotFound)],
            [$other, Result::withoutValue(Reason::ValueNotFound)],
        ];
        $announced = [];
        add_action(
            'zminna_tag_unresolved',
            function (string $tagText) use (&$announced, $entries): void {
                $announced[] = $tagText;

                if (count($announced) === 1) {
                    $this->tagResolver->announceUnresolved($entries);
                }
            },
        );

        $this->tagResolver->announceUnresolved($entries);

        self::assertSame(
            [
                InMemorySource::tag('missing'),
                InMemorySource::tag('other'),
                InMemorySource::tag('other'),
            ],
            $announced,
        );
    }

    /**
     * a listener finds what the tag names on its site
     */
    #[Test]
    public function announcesATagOnItsSite(): void
    {
        self::skipWithoutNetwork();
        $siteId = self::factory()->blog->create();
        $announcedOn = [];
        add_action(
            'zminna_tag_unresolved',
            static function () use (&$announcedOn): void {
                $announcedOn[] = get_current_blog_id();
            },
        );

        $this->tagResolver->announceUnresolved([
            [
                self::siteTag('missing', $siteId),
                Result::withoutValue(Reason::ValueNotFound),
            ],
            [
                self::siteTag('missing', 999_999),
                Result::withoutValue(Reason::ObjectNotFound),
            ],
        ]);

        self::assertSame([$siteId, get_current_blog_id()], $announcedOn);
    }

    /**
     * the tag of the key on the site, the current one by default
     */
    private static function siteTag(string $key, ?int $siteId = null): SiteTag
    {
        return self::siteTagOf(InMemorySource::tag($key), $siteId);
    }

    /**
     * the tag of the text on the site, the current one by default
     */
    private static function siteTagOf(
        string $tagText,
        ?int $siteId = null,
    ): SiteTag {
        return new SiteTag(
            (new Scanner())->tags($tagText)[0],
            $siteId ?? get_current_blog_id(),
        );
    }
}
