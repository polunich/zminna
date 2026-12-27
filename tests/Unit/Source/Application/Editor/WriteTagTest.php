<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Application\Editor;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Source\Application\Editor\WriteTag;
use Polunich\Zminna\Source\Application\Report\Notification;
use Polunich\Zminna\Source\Application\Report\WrongUse;
use Polunich\Zminna\Tag\Domain\Scanner\Scanner;

final class WriteTagTest extends TestCase
{
    /**
     * @return iterable<string, array{
     *     string,
     *     array<string, string>,
     *     string|null,
     *     array<string, string>,
     *     bool,
     *     string,
     * }>
     */
    public static function parts(): iterable
    {
        yield 'a source alone' => [
            'post',
            [],
            null,
            [],
            false,
            '((zminna source=post /))',
        ];
        yield 'arguments in their order' => [
            'my-plugin/pet',
            ['id' => '10', 'field' => 'name'],
            null,
            [],
            false,
            '((zminna source=my-plugin/pet id=10 field=name /))',
        ];
        yield 'a formatter with an argument' => [
            'post',
            ['meta' => 'price'],
            'my-plugin/price',
            ['decimals' => '2'],
            false,
            '((zminna source=post meta=price format=my-plugin/price'
                . ' format_decimals=2 /))',
        ];
        yield 'an argument for the formatter of the type' => [
            'post',
            [],
            null,
            ['pattern' => 'j F Y'],
            false,
            '((zminna source=post format_pattern=j F Y /))',
        ];
        yield 'an argument of a formatter under a reserved name' => [
            'post',
            [],
            null,
            ['source' => 'a', 'format' => 'b'],
            false,
            '((zminna source=post format_source=a format_format=b /))',
        ];
        yield 'characters that mean more than text' => [
            'post',
            ['meta' => 'a b=1 [c] "d"'],
            null,
            ['pattern' => '((H'],
            false,
            '((zminna source=post meta=a b&amp;#061;1 &amp;#091;c&amp;#093;'
                . ' &amp;#034;d&amp;#034; format_pattern=&amp;#040;&amp;#040;H'
                . ' /))',
        ];
        yield 'an opening tag' => [
            'post',
            ['id' => '5'],
            'number',
            [],
            true,
            '((zminna source=post id=5 format=number))',
        ];
    }

    /**
     * the scanner reads the same parts from the text
     *
     * @param array<string, string> $arguments
     * @param array<string, string> $formatArguments
     */
    #[Test]
    #[DataProvider('parts')]
    public function writesATagThatHoldsItsParts(
        string $source,
        array $arguments,
        ?string $format,
        array $formatArguments,
        bool $opensFallback,
        string $tagText,
    ): void {
        $notification = new Notification();

        self::assertSame(
            $tagText,
            (new WriteTag())(
                $source,
                $arguments,
                $format,
                $formatArguments,
                $opensFallback,
                $notification,
            ),
        );
        self::assertSame([], $notification->wrongUses());

        $tag = (new Scanner())->tags($tagText)[0];

        self::assertSame($tagText, $tag->text());
        self::assertSame($source, $tag->source());
        self::assertEquals($arguments, $tag->arguments());
        self::assertSame($format, $tag->format());
        self::assertEquals($formatArguments, $tag->formatArguments());
        self::assertSame($opensFallback, $tag->opensFallback());
    }

    /**
     * each part that no tag holds, with the wrong use that it is
     *
     * @return iterable<string, array{
     *     string,
     *     array<mixed>,
     *     string|null,
     *     array<mixed>,
     *     WrongUse,
     *     list<string>,
     * }>
     */
    public static function wrongParts(): iterable
    {
        foreach (['', 'My-Plugin/pet', 'a b', '2x3'] as $name) {
            yield "source \"{$name}\"" => [
                $name,
                [],
                null,
                [],
                WrongUse::InvalidSourceName,
                [$name],
            ];
            yield "formatter \"{$name}\"" => [
                'post',
                [],
                $name,
                [],
                WrongUse::InvalidFormatterName,
                [$name],
            ];
        }

        $reserved = ['source', 'format', 'format_pattern'];

        foreach (['', 'Id', '7', 'a-b', ...$reserved] as $name) {
            yield "argument \"{$name}\"" => [
                'post',
                [$name => 'a'],
                null,
                [],
                WrongUse::InvalidArgumentName,
                [$name],
            ];
        }

        foreach (['', 'Id', '7', 'a-b'] as $name) {
            yield "argument \"{$name}\" of a formatter" => [
                'post',
                [],
                'number',
                [$name => 'a'],
                WrongUse::InvalidFormatArgumentName,
                [$name],
            ];
        }

        yield 'argument that is no string' => [
            'post',
            ['id' => 10],
            null,
            [],
            WrongUse::NonStringArgument,
            ['id', 'int'],
        ];
        yield 'argument of a formatter that is no string' => [
            'post',
            [],
            'number',
            ['decimals' => null],
            WrongUse::NonStringFormatArgument,
            ['decimals', 'null'],
        ];

        foreach (['', ' a', "a\nb", 'a &amp; b', "\xFF"] as $value) {
            $written = rawurlencode($value);

            yield "value \"{$written}\" of an argument" => [
                'post',
                ['id' => $value],
                null,
                [],
                WrongUse::InvalidArgumentValue,
                ['id', $value],
            ];
            yield "value \"{$written}\" of an argument of a formatter" => [
                'post',
                [],
                'number',
                ['decimals' => $value],
                WrongUse::InvalidFormatArgumentValue,
                ['decimals', $value],
            ];
        }
    }

    /**
     * @param array<mixed> $arguments
     * @param array<mixed> $formatArguments
     * @param list<string> $wrongUseArguments
     */
    #[Test]
    #[DataProvider('wrongParts')]
    public function refusesAPartThatNoTagHolds(
        string $source,
        array $arguments,
        ?string $format,
        array $formatArguments,
        WrongUse $wrongUse,
        array $wrongUseArguments,
    ): void {
        $notification = new Notification();

        self::assertNull((new WriteTag())(
            $source,
            $arguments,
            $format,
            $formatArguments,
            false,
            $notification,
        ));
        self::assertSame(
            [[$wrongUse, $wrongUseArguments]],
            $notification->wrongUses(),
        );
    }

    /**
     * the form of an editor shows every mistake of its author at once
     */
    #[Test]
    public function notesEveryWrongPartInTheOrderOfTheTag(): void
    {
        $notification = new Notification();

        self::assertNull((new WriteTag())(
            'a b',
            ['id' => '', 'field' => 'name', 'Meta' => 'a'],
            'c d',
            ['decimals' => ' 2', 'Mode' => 'a'],
            true,
            $notification,
        ));
        self::assertSame(
            [
                [WrongUse::InvalidSourceName, ['a b']],
                [WrongUse::InvalidArgumentValue, ['id', '']],
                [WrongUse::InvalidArgumentName, ['Meta']],
                [WrongUse::InvalidFormatterName, ['c d']],
                [WrongUse::InvalidFormatArgumentValue, ['decimals', ' 2']],
                [WrongUse::InvalidFormatArgumentName, ['Mode']],
            ],
            $notification->wrongUses(),
        );
    }
}
