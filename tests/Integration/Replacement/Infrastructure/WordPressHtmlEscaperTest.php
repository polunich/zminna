<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Replacement\Infrastructure;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Replacement\Infrastructure\WordPressHtmlEscaper;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

final class WordPressHtmlEscaperTest extends WordPressTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function values(): iterable
    {
        yield 'words' => ['Rex the dog'];
        yield 'markup' => ['<script>alert("a")</script>'];
        yield 'quotes' => ['"a" \'b\''];
        yield 'an ampersand' => ['cats & dogs'];
        yield 'a shortcode' => ['[gallery ids="1"]'];
        yield 'a tag of zminna' => ['((zminna source=a /))'];
        yield 'the end of a comment' => ['a --> b --!> c'];
        yield 'a backslash at the end' => ['a\\'];
        yield 'line breaks and tabs' => ["a\nb\tc"];
        yield 'another script' => [
            "\u{0420}\u{0435}\u{043A}\u{0441} \u{1F436}",
        ];
        yield 'nothing' => [''];
    }

    #[Test]
    #[DataProvider('values')]
    public function escapesAValueThatABrowserShowsAsItIs(string $value): void
    {
        $escaped = (new WordPressHtmlEscaper())->escaped($value);

        self::assertDoesNotMatchRegularExpression(
            '/[<>"\'\[\]]|zminna/',
            $escaped,
        );
        self::assertSame($value, self::shown($escaped));
    }

    /**
     * WordPress decodes the JSON of the delimiter,
     * and the block prints the string as HTML
     */
    #[Test]
    #[DataProvider('values')]
    public function escapesAValueInTheDelimiterOfABlock(string $value): void
    {
        $escaped = (new WordPressHtmlEscaper())
            ->escapedInBlockDelimiter($value);

        self::assertDoesNotMatchRegularExpression(
            '/[<>"&\'\[\]]|--|zminna/',
            $escaped,
        );

        $attributes = parse_blocks(
            "<!-- wp:acme/pet {\"name\":\"{$escaped}\"} /-->",
        )[0]['attrs'] ?? null;

        self::assertIsArray($attributes);

        $html = $attributes['name'] ?? null;

        self::assertIsString($html);
        self::assertSame($value, self::shown($html));
        self::assertDoesNotMatchRegularExpression('/[<>\[\]]|zminna/', $html);
    }

    /**
     * the script shows the string as text, so that it holds no reference
     */
    #[Test]
    #[DataProvider('values')]
    public function escapesAValueInTheJsonOfAnAttribute(string $value): void
    {
        $escaped = (new WordPressHtmlEscaper())
            ->escapedInInteractivityContext($value);

        self::assertDoesNotMatchRegularExpression(
            '/[<>"&\'\[\]]|zminna/',
            $escaped,
        );
        self::assertSame($value, json_decode("\"{$escaped}\""));
    }

    /**
     * an entity that a value holds already stays one, as `esc_html()` has it
     */
    #[Test]
    public function escapesNoEntityTwice(): void
    {
        self::assertSame(
            'cats &amp; dogs',
            (new WordPressHtmlEscaper())->escaped('cats &amp; dogs'),
        );
    }

    private static function shown(string $html): string
    {
        return html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
