<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Replacement\Application\Replacer;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Application\TranslationPlugin\Plugins;
use Polunich\Zminna\Locale\Application\TranslationPlugin\ShownValues;
use Polunich\Zminna\Placeholder\Application\Placeholders;
use Polunich\Zminna\Placeholder\Domain\MeaningKind;
use Polunich\Zminna\Placeholder\Domain\Placeholder;
use Polunich\Zminna\Replacement\Application\Finding\TagFinder;
use Polunich\Zminna\Replacement\Application\Replacer\TagReplacer;
use Polunich\Zminna\Replacement\Application\Replacer\TagResolver;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Replacement\Infrastructure\WordPressHtmlEscaper;
use Polunich\Zminna\Shared\Infrastructure\WordPressSites;
use Polunich\Zminna\Source\Application\Registry\Registry;
use Polunich\Zminna\Source\Domain\Lookup\Reason;
use Polunich\Zminna\Tests\Extensions;
use Polunich\Zminna\Tests\Integration\ActionSpy;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;
use Polunich\Zminna\Tests\Integration\Source\Application\InMemorySource;

/**
 * the placeholders that take the place of the tags of a text
 */
final class TagReplacerTest extends WordPressTestCase
{
    private InMemorySource $source;

    private Placeholders $placeholders;

    private TagReplacer $tagReplacer;

    private ActionSpy $unresolved;

    protected function setUp(): void
    {
        parent::setUp();

        $this->source = new InMemorySource(['a' => 'one', 'b' => 'two']);
        add_action(
            'zminna_register',
            function (Registry $registry): void {
                $registry->registerSource($this->source);
            },
        );
        $this->unresolved = self::reportsOf('zminna_tag_unresolved');
        $this->placeholders = self::placeholders();
        $this->tagReplacer = new TagReplacer(
            new TagFinder(self::textSinks()),
            new TagResolver(
                self::reader(),
                new WordPressSites(),
                self::replacementHooks(),
                new WordPressHtmlEscaper(),
                new ShownValues(new Plugins([], Extensions::calls())),
            ),
            $this->placeholders,
        );
    }

    /**
     * code that cuts a text by its length, or that holds the offsets
     * of its parts, works on a text of the same length
     */
    #[Test]
    public function putsAPlaceholderOfItsLengthInPlaceOfATag(): void
    {
        $text = 't ' . InMemorySource::tag('a') . '.';

        $replaced = $this->tagReplacer
            ->replaceWithPlaceholders($text, TextKind::PlainText, 7);

        $placeholders = $this->placeholdersOf($replaced);
        self::assertStringMatchesFormat('t ZmInNa%sZ.', $replaced);
        self::assertSame(strlen($text), strlen($replaced));
        self::assertSame(
            [[MeaningKind::Value, InMemorySource::tag('a'), 7]],
            self::told($placeholders),
        );
    }

    /**
     * the value of a tag is read where its placeholder is replaced
     */
    #[Test]
    public function readsNoValueForATagWithoutAFallback(): void
    {
        $this->tagReplacer->replaceWithPlaceholders(
            InMemorySource::tag('a') . InMemorySource::tag('missing'),
            TextKind::PlainText,
            get_current_blog_id(),
        );

        self::assertSame([], $this->source->lookups);
        self::assertSame([], $this->unresolved->calls);
    }

    #[Test]
    public function keepsATagThatAPageShowsAsWritten(): void
    {
        $replaced = $this->tagReplacer->replaceWithPlaceholders(
            '<a href="' . InMemorySource::tag('a') . '">'
                . InMemorySource::tag('b') . '</a>',
            TextKind::Html,
            get_current_blog_id(),
        );

        self::assertStringMatchesFormat(
            '<a href="' . InMemorySource::tag('a') . '">ZmInNa%sZ</a>',
            $replaced,
        );
        self::assertSame(
            [InMemorySource::tag('b')],
            array_column(self::told($this->placeholdersOf($replaced)), 1),
        );
    }

    /**
     * the callbacks that follow work on the text that a page shows,
     * without the fallback and the tags in it
     */
    #[Test]
    public function putsOnePlaceholderInPlaceOfATagAndItsHiddenFallback(): void
    {
        $text = 't ' . InMemorySource::withFallback(
            'a',
            'f ' . InMemorySource::tag('b') . InMemorySource::tag('missing'),
        ) . '.';

        $replaced = $this->tagReplacer
            ->replaceWithPlaceholders(
                $text,
                TextKind::PlainText,
                get_current_blog_id(),
            );

        self::assertMatchesRegularExpression(
            '/\At ZmInNa[0-9A-Za-z]+Z\.\z/',
            $replaced,
        );
        self::assertSame(strlen($text), strlen($replaced));
        self::assertSame(
            [[
                MeaningKind::Value,
                InMemorySource::tag('a'),
                get_current_blog_id(),
            ]],
            self::told($this->placeholdersOf($replaced)),
        );
        self::assertSame([['a']], $this->source->lookups);
        self::assertSame([], $this->unresolved->calls);
    }

    /**
     * a placeholder with the length of both tags stands before the fallback,
     * so that the text keeps its length
     */
    #[Test]
    public function leavesAFallbackThatShowsInPlaceOfItsTags(): void
    {
        $text = 't ' . InMemorySource::withFallback(
            'missing',
            'f ' . InMemorySource::tag('b'),
        ) . '.';

        $replaced = $this->tagReplacer
            ->replaceWithPlaceholders(
                $text,
                TextKind::PlainText,
                get_current_blog_id(),
            );

        self::assertMatchesRegularExpression(
            '/\At ZmInNa[0-9A-Za-z]+Zf ZmInNa[0-9A-Za-z]+Z\.\z/',
            $replaced,
        );
        self::assertSame(strlen($text), strlen($replaced));
        self::assertSame(
            [
                [MeaningKind::Nothing, '', null],
                [
                    MeaningKind::Value,
                    InMemorySource::tag('b'),
                    get_current_blog_id(),
                ],
            ],
            self::told($this->placeholdersOf($replaced)),
        );
    }

    #[Test]
    public function announcesATagWhoseFallbackShows(): void
    {
        $this->tagReplacer->replaceWithPlaceholders(
            InMemorySource::withFallback('missing', 'f')
                . InMemorySource::withFallback('a', 'g'),
            TextKind::PlainText,
            get_current_blog_id(),
        );

        self::assertSame(
            [[InMemorySource::openingTag('missing'), Reason::ValueNotFound]],
            $this->unresolved->calls,
        );
    }

    /**
     * no source may be read before the end of `init`,
     * so whoever finishes the text decides its fallbacks
     */
    #[Test]
    public function leavesTheFallbacksUndecidedBeforeInit(): void
    {
        $text = 't ' . InMemorySource::withFallback('a', 'f') . '.';
        self::rewindBeforeInit();

        $replaced = $this->tagReplacer
            ->replaceWithPlaceholders(
                $text,
                TextKind::PlainText,
                get_current_blog_id(),
            );

        self::assertSame(
            [MeaningKind::FallbackStart, MeaningKind::FallbackEnd],
            array_column(self::told($this->placeholdersOf($replaced)), 0),
        );
        self::assertSame([], $this->source->lookups);
    }

    /**
     * whoever finishes the text may give its tags back as they were written
     */
    #[Test]
    public function putsAPlaceholderInPlaceOfEachTagOfAnUndecidedFallback(): void
    {
        $text = 't ' . InMemorySource::tag('b')
            . InMemorySource::withFallback('a', 'f') . '.';

        $replaced = $this->tagReplacer->replaceWithUndecidedPlaceholders(
            $text,
            TextKind::PlainText,
            get_current_blog_id(),
        );

        self::assertMatchesRegularExpression(
            '/\At (ZmInNa[0-9A-Za-z]+Z){2}f(ZmInNa[0-9A-Za-z]+Z)\.\z/',
            $replaced,
        );
        self::assertSame(
            [
                [
                    MeaningKind::Value,
                    InMemorySource::tag('b'),
                    get_current_blog_id(),
                ],
                [
                    MeaningKind::FallbackStart,
                    InMemorySource::openingTag('a'),
                    get_current_blog_id(),
                ],
                [MeaningKind::FallbackEnd, '((/zminna))', null],
            ],
            self::told($this->placeholdersOf($replaced)),
        );
        self::assertSame([], $this->source->lookups);
    }

    /**
     * a closing tag is shorter than any placeholder,
     * so the placeholder of the opening tag leaves it the length it needs
     */
    #[Test]
    public function keepsTheLengthOfAnUndecidedFallbackWhoseTagHasRoom(): void
    {
        $text = 't ' . InMemorySource::tag('b') . '((zminna'
            . str_repeat(' ', 12) . 'source=' . InMemorySource::NAME
            . ' key=a))f((/zminna)).';

        $replaced = $this->tagReplacer->replaceWithUndecidedPlaceholders(
            $text,
            TextKind::PlainText,
            get_current_blog_id(),
        );

        self::assertSame(strlen($text), strlen($replaced));
        self::assertSame(
            [
                MeaningKind::Value,
                MeaningKind::FallbackStart,
                MeaningKind::FallbackEnd,
            ],
            array_column(self::told($this->placeholdersOf($replaced)), 0),
        );
    }

    #[Test]
    public function keepsATagOfAnUndecidedTextThatAPageShowsAsWritten(): void
    {
        $html = '<a href="' . InMemorySource::tag('a') . '">t</a> '
            . InMemorySource::openingTag('b');

        self::assertSame(
            $html,
            $this->tagReplacer->replaceWithUndecidedPlaceholders(
                $html,
                TextKind::Html,
                get_current_blog_id(),
            ),
        );
    }

    /**
     * the placeholders of the text, as another request reads them
     *
     * @return list<Placeholder>
     */
    private function placeholdersOf(string $text): array
    {
        return self::placeholders()->in($text)->placeholders;
    }

    /**
     * what each placeholder stands for, the tag that it took the place of
     * and the site of the tag
     *
     * @param list<Placeholder> $placeholders
     *
     * @return list<array{MeaningKind, string, int|null}>
     */
    private static function told(array $placeholders): array
    {
        return array_map(
            static fn(Placeholder $placeholder): array => [
                $placeholder->meaning->kind,
                $placeholder->meaning->tagText(),
                $placeholder->meaning->siteTag?->siteId,
            ],
            $placeholders,
        );
    }
}
