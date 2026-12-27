<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Replacement\Infrastructure\TextSink;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Replacement\Domain\Replacer\Fallbacks;
use Polunich\Zminna\Replacement\Domain\TextSink;
use Polunich\Zminna\Replacement\Domain\TextSinkKind;
use Polunich\Zminna\Replacement\Infrastructure\TextSink\HtmlTagProcessor;
use Polunich\Zminna\Replacement\Infrastructure\TextSink\WordPressTextSinkFinder;
use Polunich\Zminna\Replacement\Infrastructure\WordPressFailureReports;
use Polunich\Zminna\Tag\Domain\Scanner\Scanner;
use Polunich\Zminna\Tests\BacktrackLimit;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

/**
 * finds the text sinks of the tags and pairs the tags of fallbacks
 * by the tokens that the tag processor of the WordPress under test finds
 */
final class WordPressTextSinkFinderTest extends WordPressTestCase
{
    private const TAG = '((zminna source=t /))';

    private const OPENING_TAG = '((zminna source=a))';

    private const SECOND_OPENING_TAG = '((zminna source=b))';

    private const CLOSING_TAG = '((/zminna))';

    /**
     * texts, each with its pairs:
     * the index of the opening tag and of the closing tag
     * among all the tags of the text
     *
     * @return iterable<string, array{string, list<array{int, int}>}>
     */
    public static function texts(): iterable
    {
        $o = self::OPENING_TAG;
        $p = self::SECOND_OPENING_TAG;
        $c = self::CLOSING_TAG;

        yield 'text outside every element' => ["{$o}x{$c}", [[0, 1]]];
        yield 'text with inline markup' => [
            "<p>a {$o}unknown <strong>pet</strong>{$c} z</p>",
            [[0, 1]],
        ];
        yield 'element without content between' => [
            "<p>{$o}a<br>b<br/>c<span/>d{$c}</p>",
            [[0, 1]],
        ];
        $atomicElements = [
            'iframe',
            'noembed',
            'noframes',
            'script',
            'style',
            'textarea',
            'title',
            'xmp',
        ];

        foreach ($atomicElements as $name) {
            yield "{$name} between" => [
                "<p>{$o}a<{$name}>x</{$name}>b{$c}</p>",
                [[0, 1]],
            ];
        }

        yield 'self-closing tag inside a fallback' => [
            "<p>{$o}see ((zminna source=c /)){$c}</p>",
            [[0, 2]],
        ];
        yield 'nested pairs' => [
            "<p>{$o}a{$p}b{$c}c{$c}</p>",
            [[0, 3], [1, 2]],
        ];
        yield 'quote in text' => ["<p>{$o}say \"hi\"{$c}</p>", [[0, 1]]];
        yield 'opening tag before a pair' => ["{$o} {$p}x{$c}", [[1, 2]]];
        yield 'two pairs' => ["{$o}x{$c} {$p}y{$c}", [[0, 1], [2, 3]]];
        yield 'string of the JSON of a block' => [
            '<!-- wp:x {"label":"' . $o . 'no \u0022pet\u0022' . $c
                . '"} /-->',
            [[0, 1]],
        ];
        yield 'comment' => ["<!-- {$o}x{$c} -->", [[0, 1]]];
        yield 'value of an attribute' => [
            "<img alt=\"{$o}no &quot;pet&quot;{$c}\" src=\"x.png\">",
            [[0, 1]],
        ];
        yield 'value of an attribute after another one' => [
            "<img alt=\"{$o}x{$c}\" title=\"{$p}y{$c}\">",
            [[0, 1], [2, 3]],
        ];
        yield 'paragraphs' => ["<p>{$o}x</p><p>y{$c}</p>", []];
        yield 'into a child element' => ["<p>{$o}x<em>{$c}</em></p>", []];
        yield 'out of a child element' => ["<p><em>{$o}x</em>{$c}</p>", []];
        yield 'out of an element into its parent' => [
            "<div><p>{$o}x</p>y{$c}</div>",
            [],
        ];
        yield 'stray closing tag between' => ["<p>{$o}a</em>b{$c}</p>", []];
        yield 'stray closing tag inside a child element' => [
            "<p>{$o}<b>x</i>{$c}</p>",
            [],
        ];
        yield 'closing tag without a name between' => [
            "<p>{$o}a</>b{$c}</p>",
            [[0, 1]],
        ];
        yield 'doctype between' => [
            "<p>{$o}a<!DOCTYPE html>b{$c}</p>",
            [[0, 1]],
        ];
        yield 'comment between' => ["<p>{$o}a<!-- x -->b{$c}</p>", []];
        yield 'block comments between' => [
            "{$o}<!-- wp:p --><p>x</p><!-- /wp:p -->{$c}",
            [],
        ];
        yield 'strings of the JSON of a block' => [
            '<!-- wp:x {"a":"' . $o . 'x","b":"y' . $c . '"} /-->',
            [],
        ];
        yield 'attributes' => ["<img alt=\"{$o}x\" title=\"y{$c}\">", []];
        yield 'attributes of two elements' => [
            "<img alt=\"{$o}x\"><img alt=\"y{$c}\">",
            [],
        ];
        yield 'two comments' => ["<!-- {$o}x --><!-- y{$c} -->", []];
        yield 'opening tag written with a character reference in an attribute' => [
            '<img alt="&#40;(zminna source=a))x' . $c . '" title="' . $o
                . 'y' . $c . '">',
            [[1, 2]],
        ];
        yield 'attribute repeated' => [
            "<img alt=\"{$o}x{$c}\" alt=\"{$o}y{$c}\">",
            [[0, 1]],
        ];
        yield 'tag outside every value of an attribute' => [
            "<img {$o} alt=\"x{$c}\">",
            [],
        ];
        yield 'address' => ["<a href=\"{$o}x{$c}\">y</a>", []];
        yield 'inside a script' => ["<script>{$o}x{$c}</script>", []];
        yield 'inside a text area' => ["<textarea>{$o}x{$c}</textarea>", []];
        yield 'closing tag without an opening tag' => ["<p>x{$c}</p>", []];
        yield 'opening tag without a closing tag' => ["<p>{$o}x</p>", []];
        yield 'closing tag before its opening tag' => ["{$c}x{$o}", []];
    }

    /**
     * @param list<array{int, int}> $pairs
     */
    #[Test]
    #[DataProvider('texts')]
    public function pairsTheTagsThatStandInOneSink(
        string $text,
        array $pairs,
    ): void {
        self::assertSame($pairs, self::pairs($text));
    }

    /**
     * texts, with the index of each tag that stands in a text sink
     *
     * @return iterable<string, array{string, list<int>}>
     */
    public static function placedTags(): iterable
    {
        $t = self::TAG;

        yield 'text' => ["<p>a {$t} b</p>", [0]];
        yield 'comment' => ["<!-- wp:x {\"a\":\"{$t}\"} /-->", [0]];
        $textAttributes = [
            'abbr',
            'alt',
            'aria-braillelabel',
            'aria-brailleroledescription',
            'aria-colindextext',
            'aria-description',
            'aria-label',
            'aria-placeholder',
            'aria-roledescription',
            'aria-rowindextext',
            'aria-valuetext',
            'label',
            'placeholder',
            'title',
            'TITLE',
        ];

        foreach ($textAttributes as $name) {
            yield "text attribute {$name}" => [
                "<b {$name}=\"{$t}\">x</b>",
                [0],
            ];
        }

        yield 'value in single quotes' => ["<b title='{$t}'>x</b>", [0]];
        $otherAttributes = [
            'action',
            'aria-keyshortcuts',
            'aria-labelledby',
            'cite',
            'class',
            'content',
            'data',
            'data-label',
            'data-wp-context',
            'formaction',
            'href',
            'HREF',
            'id',
            'imagesrcset',
            'integrity',
            'itemtype',
            'nonce',
            'onclick',
            'ping',
            'poster',
            'sandbox',
            'src',
            'srcdoc',
            'srcset',
            'style',
            'xlink:href',
        ];

        foreach ($otherAttributes as $name) {
            yield "other attribute {$name}" => [
                "<b {$name}=\"{$t}\">x</b>",
                [],
            ];
        }

        $contexts = [
            'text for a script' => ['core/image', '{"alt":"%s"}', [0]],
            'every text for a script' => [
                'core/image',
                '{"imgStyles":"%1$s","ariaLabel":"a %1$s","alt":"%1$s"}',
                [1, 2],
            ],
            'text for a script beside an escape' => [
                'core/image',
                '{"alt":"\\u003C\\\\%s\\n"}',
                [0],
            ],
            'member written twice' => [
                'core/image',
                '{"alt":"%1$s","alt":"%1$s"}',
                [1],
            ],
            'name of a member' => ['core/image', '{"alt":"a","%s":"b"}', []],
            'member of a member' => ['core/image', '{"a":{"alt":"%s"}}', []],
            'member of another store' => ['acme/image', '{"alt":"%s"}', []],
            'text for a script outside JSON' => ['core/image', 'alt: %s', []],
            'string of JSON' => ['core/image', '"%s"', []],
        ];

        foreach ($contexts as $name => [$store, $context, $placed]) {
            yield $name => [
                sprintf(
                    '<b data-wp-interactive="%s" data-wp-context="%s">x</b>',
                    $store,
                    esc_attr(sprintf($context, $t)),
                ),
                $placed,
            ];
        }

        yield 'text attribute of a store without a context' => [
            "<b data-wp-interactive=\"core/image\" title=\"{$t}\">x</b>",
            [0],
        ];
        yield 'text for a script of no store' => [
            "<b data-wp-context='{\"alt\":\"{$t}\"}'>x</b>",
            [],
        ];
        yield 'text for a script without quotes' => [
            '<b data-wp-interactive=core/image data-wp-context='
                . '{&quot;alt&quot;:&quot;((zminna&nbsp;source=t&nbsp;/))&quot;}'
                . '>x</b>',
            [],
        ];
        yield 'value of an input' => ["<input value=\"{$t}\">", []];

        foreach (['button', 'data', 'option'] as $name) {
            yield "value of {$name}" => [
                "<{$name} value=\"{$t}\">x</{$name}>",
                [],
            ];
        }

        yield 'value without quotes' => [
            '<b title=((zminna&nbsp;source=t&nbsp;/))>x</b>',
            [],
        ];
        yield 'second attribute of a name' => [
            "<b title=\"a\" title=\"{$t}\">x</b>",
            [],
        ];
        yield 'tag of another kind in a second attribute of a name' => [
            '<b alt="&#40;(zminna source=a /))" alt="((/zminna))">x</b>',
            [],
        ];
        yield 'tag outside every value after the same in a value' => [
            "<b title=\"{$t} &#40;(zminna source=a /))\" ((zminna source=a /))>"
                . 'x</b>',
            [0],
        ];
        yield 'span probe written in the value' => [
            "<b ((zminna source=a /)) title=\"zminnaprobe00000000 {$t}\">x</b>",
            [1],
        ];
        yield 'first attribute of a name' => [
            "<b title=\"{$t}\" title=\"b\" alt=\"{$t}\">x</b>",
            [0, 1],
        ];
        yield 'quoted value after one without quotes' => [
            "<b lang=uk title=\"{$t}\">x</b>",
            [0],
        ];
        yield 'address and text in one element' => [
            "<a href=\"{$t}\" title=\"{$t}\">{$t}</a>",
            [1, 2],
        ];
        yield 'address inside a value' => [
            "<a href=\"https://example.com/?q={$t}\">x</a>",
            [],
        ];

        foreach (['script', 'style', 'textarea', 'title', 'xmp'] as $name) {
            yield "text of {$name}" => ["<{$name}>{$t}</{$name}>", []];
        }

        yield 'script without its closing tag' => ["<script>{$t}", []];
        yield 'comment without its end' => ["<!-- {$t}", []];
    }

    /**
     * @param list<int> $placed
     */
    #[Test]
    #[DataProvider('placedTags')]
    public function placesATagOnlyWhereTheBrowserReadsText(
        string $text,
        array $placed,
    ): void {
        self::assertSame(
            $placed,
            array_keys(self::sinks(self::sinkFinder(), $text)),
        );
    }

    /**
     * a browser reads each of them as a comment.
     * the tag processor of WordPress 6.5
     * names all but the funky one `#comment`,
     * and a later one names a processing instruction apart
     *
     * @return iterable<string, array{string}>
     */
    public static function comments(): iterable
    {
        yield 'CDATA section' => ['<![CDATA[ %s ]]>'];
        yield 'processing instruction' => ['<?x %s ?>'];
        yield 'funky comment' => ['</3 %s>'];
    }

    #[Test]
    #[DataProvider('comments')]
    public function pairsTheTagsOfACommentOfEveryKind(string $comment): void
    {
        $text = sprintf($comment, self::OPENING_TAG . self::TAG . self::CLOSING_TAG);

        self::assertSame(
            [0, 1, 2],
            array_keys(self::sinks(self::sinkFinder(), $text)),
        );
        self::assertSame([[0, 2]], self::pairs($text));
    }

    /**
     * the delimiter of a block holds JSON, where a `"` ends a string,
     * and any other comment holds text
     *
     * @return iterable<string, array{string, list<array{int, int}>}>
     */
    public static function commentsWithAQuote(): iterable
    {
        yield 'delimiter of a block' => ['<!-- wp:acme/pet {"a":"%s"} -->', []];
        yield 'delimiter after a line break' => ["<!--\nwp:pet {\"a\":\"%s\"} /-->", []];
        yield 'delimiter after a megabyte of white space' => [
            '<!--' . str_repeat(' ', 1_048_576) . 'wp:pet {"a":"%s"} /-->',
            [],
        ];
        yield 'comment after a megabyte of white space' => [
            '<!--' . str_repeat(' ', 1_048_576) . 'a %s -->',
            [[0, 1]],
        ];
        yield 'comment' => ['<!-- %s -->', [[0, 1]]];
        yield 'comment that names a block' => ['<!-- a wp:pet %s -->', [[0, 1]]];
    }

    /**
     * @param list<array{int, int}> $pairs
     */
    #[Test]
    #[DataProvider('commentsWithAQuote')]
    public function pairsNoTagsOfTheDelimiterOfABlockAcrossAQuote(
        string $comment,
        array $pairs,
    ): void {
        $text = sprintf($comment, self::OPENING_TAG . '"' . self::CLOSING_TAG);

        self::assertSame($pairs, self::pairs($text));
    }

    /**
     * @return iterable<string, array{string, TextSinkKind}>
     */
    public static function kinds(): iterable
    {
        yield 'text' => ['<p>%s</p>', TextSinkKind::Text];
        yield 'comment' => ['<!-- %s -->', TextSinkKind::Comment];
        yield 'processing instruction' => [
            '<?x %s ?>',
            TextSinkKind::BogusComment,
        ];
        yield 'declaration' => ['<!x %s>', TextSinkKind::BogusComment];
        yield 'closing tag without a name' => [
            '</3 %s>',
            TextSinkKind::BogusComment,
        ];
        yield 'delimiter of a block' => [
            '<!-- wp:acme/pet {"a":"%s"} -->',
            TextSinkKind::BlockDelimiter,
        ];
        yield 'attribute' => ['<b title="%s">', TextSinkKind::Attribute];
        yield 'text for a script' => [
            '<b data-wp-interactive="core/image"'
                . ' data-wp-context=\'{"alt":"%s"}\'>',
            TextSinkKind::InteractivityContext,
        ];
    }

    /**
     * how a value is encoded follows from the kind of the text sink
     */
    #[Test]
    #[DataProvider('kinds')]
    public function tellsTheKindOfTheTextSink(
        string $text,
        TextSinkKind $kind,
    ): void {
        $sinks = self::sinks(self::sinkFinder(), sprintf($text, self::TAG));

        self::assertSame([$kind], array_column($sinks, 'kind'));
    }

    /**
     * @return iterable<string, array{string, string, TextSinkKind}>
     */
    public static function valuesInsideATextSink(): iterable
    {
        yield 'signs of markup in a text' => [
            '<p>%s</p>',
            '"a" > \'b\' < 3 -- > c',
            TextSinkKind::Text,
        ];
        yield 'the other quote and a greater-than sign in an attribute' => [
            '<b title="%s">',
            "a > 'b'",
            TextSinkKind::Attribute,
        ];
        yield 'a quote in an attribute between apostrophes' => [
            "<b title='%s'>",
            '"a" > b',
            TextSinkKind::Attribute,
        ];
        yield 'quotes and a greater-than sign in a comment' => [
            '<!-- %s -->',
            '"a" > \'b\' - > c',
            TextSinkKind::Comment,
        ];
        yield 'an apostrophe and a greater-than sign in a block' => [
            '<!-- wp:x {"a":"%s"} /-->',
            "a > 'b' &quot;c&quot; \\u0022d\\u0022",
            TextSinkKind::BlockDelimiter,
        ];
        yield 'an apostrophe in a text for a script' => [
            '<b data-wp-interactive="core/image" data-wp-context="'
                . esc_attr('{"alt":"%s"}') . '">',
            "a > 'b' &amp;quot;c&amp;quot;",
            TextSinkKind::InteractivityContext,
        ];
    }

    #[Test]
    #[DataProvider('valuesInsideATextSink')]
    public function tellsTheTextSinkOfATagThatStandsInItWhole(
        string $text,
        string $value,
        TextSinkKind $kind,
    ): void {
        $tag = "((zminna source=t a={$value} /))";
        $sinks = self::sinks(self::sinkFinder(), sprintf($text, $tag));

        self::assertSame([0 => $kind], array_map(
            static fn(TextSink $sink): TextSinkKind => $sink->kind,
            $sinks,
        ));
    }

    /**
     * each tag holds the end of the text sink that it starts in,
     * or starts in none and ends in one
     *
     * @return iterable<string, array{string}>
     */
    public static function tagsPastATextSink(): iterable
    {
        yield 'into another attribute' => [
            '<b alt="((zminna source=t a=x" title=\'y /))" onclick="z\'>',
        ];
        yield 'into another text attribute' => [
            '<b alt="((zminna source=t a=x" title="y /))">',
        ];
        yield 'out of the tag of an attribute' => [
            '<b alt="((zminna source=t a=x">y /))" onclick="z">',
        ];
        yield 'out of the tag of an attribute between apostrophes' => [
            "<b alt='((zminna source=t a=x'>y /))' onclick='z'>",
        ];
        yield 'into an attribute' => [
            '<b ((zminna source=t a=x alt="y /))">',
        ];
        yield 'out of a comment' => [
            '<!-- ((zminna source=t a=x --> y /)) -->',
        ];
        yield 'out of a processing instruction' => [
            '<?x ((zminna source=t a=x > y /)) ?>',
        ];
        yield 'out of a string of the JSON of a block' => [
            '<!-- wp:x {"a":"((zminna source=t a=x","b":"y /))"} /-->',
        ];
        yield 'out of the delimiter of a block' => [
            '<!-- wp:x {"a":"((zminna source=t a=x --> y /))"} /-->',
        ];
        yield 'out of a text for a script' => [
            '<b data-wp-interactive="core/image" data-wp-context=\''
                . '{"alt":"((zminna source=t a=x","ariaLabel":"y /))"}\'>',
        ];
    }

    /**
     * what takes the place of such a tag
     * would take the end of the text sink as well:
     * what follows it, which KSES let through as text,
     * would become markup, such as an attribute `onclick`
     */
    #[Test]
    #[DataProvider('tagsPastATextSink')]
    public function tellsNoTextSinkOfATagThatGoesOnPastItsEnd(
        string $text,
    ): void {
        self::assertCount(1, (new Scanner())->tags($text));
        self::assertSame([], self::sinks(self::sinkFinder(), $text));
    }

    /**
     * a tag that crosses the end of a text sink
     * takes the text sink of no tag after it
     */
    #[Test]
    public function tellsTheTextSinksAfterATagThatGoesOnPastItsEnd(): void
    {
        $sinks = self::sinks(
            self::sinkFinder(),
            '<b alt="((zminna source=t a=x">y /)) ' . self::TAG . '</b>'
                . '<b title="' . self::TAG . '">',
        );

        self::assertSame(
            [1 => TextSinkKind::Text, 2 => TextSinkKind::Attribute],
            array_map(
                static fn(TextSink $sink): TextSinkKind => $sink->kind,
                $sinks,
            ),
        );
    }

    /**
     * @return iterable<string, array{string, list<int>}>
     */
    public static function contextsOfAStore(): iterable
    {
        $context = esc_attr('{"pet":{"name":"%1$s","photo":"%1$s"}}');

        yield 'of the element' => [
            '<b data-wp-interactive="acme/pets"'
                . " data-wp-context=\"{$context}\">",
            [0],
        ];
        yield 'of an element around it' => [
            '<div data-wp-interactive="acme/pets"><p>'
                . "<b data-wp-context=\"{$context}\">",
            [0],
        ];
        yield 'of an element before it' => [
            '<div data-wp-interactive="acme/pets"></div>'
                . "<b data-wp-context=\"{$context}\">",
            [],
        ];
        yield 'named as an object' => [
            '<b data-wp-interactive=\'{"namespace":"acme/pets"}\''
                . " data-wp-context=\"{$context}\">",
            [0],
        ];
        yield 'that the context names itself' => [
            "<b data-wp-context=\"acme/pets::{$context}\">",
            [0],
        ];
        yield 'that the context names in place of that of the element' => [
            '<b data-wp-interactive="acme/pets"'
                . " data-wp-context=\"core/image::{$context}\">",
            [],
        ];
        yield 'in a context with an ID' => [
            '<b data-wp-interactive="acme/pets"'
                . " data-wp-context---more=\"{$context}\">",
            [0],
        ];
        yield 'in an attribute that only starts as a context' => [
            '<b data-wp-interactive="acme/pets"'
                . " data-wp-context--more=\"{$context}\">",
            [],
        ];
    }

    /**
     * @param list<int> $placed
     */
    #[Test]
    #[DataProvider('contextsOfAStore')]
    public function placesATagInTheTextsOfTheStoresThatTheSiteNames(
        string $text,
        array $placed,
    ): void {
        add_filter(
            'zminna_interactivity_texts',
            static fn(array $texts): array
                => [...$texts, 'acme/pets' => ['$.context.pet.name']],
        );

        self::assertSame($placed, array_keys(
            self::sinks(self::sinkFinder(), sprintf($text, self::TAG)),
        ));
    }

    /**
     * a query that selects an object names every string inside it
     */
    #[Test]
    public function placesATagInEveryTextInsideANamedValueOfAContext(): void
    {
        add_filter(
            'zminna_interactivity_texts',
            static fn(array $texts): array
                => [...$texts, 'acme/pets' => ['$.context.pet']],
        );
        $context = esc_attr(sprintf(
            '{"pet":{"name":"%1$s","notes":["%1$s"]},"photo":"%1$s"}',
            self::TAG,
        ));

        $sinks = self::sinks(
            self::sinkFinder(),
            '<b data-wp-interactive="acme/pets"'
                . " data-wp-context=\"{$context}\">",
        );

        self::assertSame([0, 1], array_keys($sinks));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function endsOfAnUnclosedScript(): iterable
    {
        yield 'hyphen' => ['-'];
        yield 'hyphens' => ['--'];
        yield 'less-than sign' => ['<'];
        yield 'start of a closing tag' => ['</'];
    }

    /**
     * WordPress before 6.7 never ends its search for the closing tag
     * where the text ends so, and neither would this test
     */
    #[Test]
    #[DataProvider('endsOfAnUnclosedScript')]
    public function readsATextThatEndsInAnUnclosedScript(string $end): void
    {
        $tags = self::OPENING_TAG . 'x' . self::CLOSING_TAG;

        self::assertSame(
            [[0, 1]],
            self::pairs("<p>{$tags}</p><script>{$tags}{$end}"),
        );
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function bookmarksOfAnotherShape(): iterable
    {
        yield 'no span' => [new \stdClass()];
        yield 'span of another class' => [new class {
            public int $start = 0;

            public int $length = 1;
        }];
        yield 'no bookmark' => [null];
        yield 'start as text' => [self::span(start: '0')];
        yield 'length as text' => [self::span(length: '1')];
    }

    /**
     * a tag processor whose bookmarks WordPress keeps in another shape
     * tells no text sinks, and the first text of the request reports it
     */
    #[Test]
    #[DataProvider('bookmarksOfAnotherShape')]
    public function tellsNoTextSinksWhenTheTagProcessorTellsNoSpan(
        mixed $bookmark,
    ): void {
        $text = '<p>' . self::TAG . self::OPENING_TAG . 'x' . self::CLOSING_TAG . '</p>';
        $sinkFinder = self::sinkFinder(
            static fn(string $html): HtmlTagProcessor
                => new HtmlTagProcessorStub($html, $bookmark),
        );
        $sinks = [];

        $errors = self::triggeredErrors(
            static function () use ($sinkFinder, $text, &$sinks): void {
                $sinks = self::toldSinks($sinkFinder, $text);
                self::toldSinks($sinkFinder, $text);
            },
        );

        self::assertNull($sinks);
        self::assertSame([E_USER_WARNING], array_column($errors, 'level'));
        self::assertStringContainsString(
            'the tag processor of WordPress does not tell where its tokens'
                . ' stand, so no tag in HTML shows a value and its'
                . ' placeholders stay in it. update zminna to a version that'
                . ' supports this version of WordPress.',
            $errors[0]['message'],
        );
    }

    /**
     * a tag processor that sets no bookmark after the first token
     * would leave the span of that token to the tokens after it
     */
    #[Test]
    public function tellsNoTextSinksWhenTheTagProcessorSetsNoBookmark(): void
    {
        $sinkFinder = self::sinkFinder(
            static fn(string $html): HtmlTagProcessor => new class ($html) extends
                HtmlTagProcessor {
                private bool $hasSetOne = false;

                /**
                 * @param string $name
                 */
                public function set_bookmark($name): bool
                {
                    if ($this->hasSetOne) {
                        return false;
                    }

                    $this->hasSetOne = true;

                    return (bool) parent::set_bookmark($name);
                }
            },
        );
        $sinks = [];

        $errors = self::triggeredErrors(
            static function () use ($sinkFinder, &$sinks): void {
                $sinks = self::toldSinks(
                    $sinkFinder,
                    self::TAG . '<p>' . self::TAG,
                );
            },
        );

        self::assertNull($sinks);
        self::assertSame([E_USER_WARNING], array_column($errors, 'level'));
    }

    /**
     * a search that the engine of regular expressions of PHP gives up
     * tells neither whether a comment is the delimiter of a block
     * nor which spans an attribute holds
     *
     * @return iterable<string, array{string}>
     */
    public static function textsThatARegularExpressionReads(): iterable
    {
        yield 'a comment' => ['<!-- wp:acme/pet {"a":"%s"} -->'];
        yield 'an attribute' => ['<img alt="%s">'];
    }

    #[Test]
    #[DataProvider('textsThatARegularExpressionReads')]
    public function tellsNoTextSinksWhenPhpGivesUpASearch(string $text): void
    {
        $sinkFinder = self::sinkFinder();
        $text = sprintf($text, self::TAG);
        $sinks = [];

        $errors = self::triggeredErrors(
            static function () use ($sinkFinder, $text, &$sinks): void {
                $sinks = BacktrackLimit::exhaustedIn(
                    static fn(): ?array
                        => self::toldSinks($sinkFinder, $text),
                );
            },
        );

        self::assertNull($sinks);
        self::assertSame([E_USER_WARNING], array_column($errors, 'level'));
        self::assertStringContainsString(
            'PHP gave up a search of a text by a regular expression'
                . ' (Backtrack limit exhausted)',
            $errors[0]['message'],
        );
    }

    #[Test]
    public function placesATagOnlyInTheAttributesThatTheFilterLeaves(): void
    {
        $t = self::TAG;
        add_filter(
            'zminna_text_attributes',
            static fn(): array => ['alt'],
        );

        $sinks = self::sinks(
            self::sinkFinder(),
            "<img alt=\"{$t}\" title=\"{$t}\"><p>{$t}</p>",
        );

        self::assertSame([0, 2], array_keys($sinks));
    }

    #[Test]
    public function readsNoTokenOfATextWithoutTags(): void
    {
        $sinkFinder = self::sinkFinder(
            static fn(string $html): never
                => throw new \LogicException('the text was read.'),
        );

        self::assertSame([], self::sinks($sinkFinder, '<p>((zminna x</p>'));
    }

    /**
     * the index of the opening and of the closing tag of each pair of the text
     *
     * @return list<array{int, int}>
     */
    private static function pairs(string $text): array
    {
        $tokens = (new Scanner())->tokens($text);
        $sinks = self::sinks(self::sinkFinder(), $text);

        return Fallbacks::pairs(
            $text,
            $tokens->ends,
            array_intersect_key($tokens->kinds, $sinks),
            $sinks,
        );
    }

    /**
     * the text sink of each tag of the text that stands in one,
     * by its index, in the order of the tags
     *
     * @return array<int, TextSink>
     */
    private static function sinks(
        WordPressTextSinkFinder $sinkFinder,
        string $text,
    ): array {
        $sinks = self::toldSinks($sinkFinder, $text);
        self::assertNotNull($sinks);
        ksort($sinks);

        return $sinks;
    }

    /**
     * what the finder tells of the text sinks of the tags of the text
     *
     * @return array<int, TextSink>|null
     */
    private static function toldSinks(
        WordPressTextSinkFinder $sinkFinder,
        string $text,
    ): ?array {
        $tokens = (new Scanner())->tokens($text);

        return $sinkFinder->sinks($text, $tokens->starts, $tokens->ends);
    }

    /**
     * the sink finder of the attributes that the filter of the site leaves,
     * with the tag processor of the closure, or `HtmlTagProcessor` itself
     *
     * @param (\Closure(string): HtmlTagProcessor)|null $processorOf
     */
    private static function sinkFinder(
        ?\Closure $processorOf = null,
    ): WordPressTextSinkFinder {
        return new WordPressTextSinkFinder(
            self::textAttributes(),
            new WordPressFailureReports(),
            self::interactivityTexts(),
            $processorOf,
        );
    }

    private static function span(mixed $start = 0, mixed $length = 1): object
    {
        $span = new \WP_HTML_Span(0, 1);
        // @phpstan-ignore assign.propertyType (a shape that WordPress lacks)
        $span->start = $start;
        // @phpstan-ignore assign.propertyType (a shape that WordPress lacks)
        $span->length = $length;

        return $span;
    }
}
