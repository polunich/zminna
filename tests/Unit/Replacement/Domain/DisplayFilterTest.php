<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Domain;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Replacement\Domain\DisplayFilter;
use Polunich\Zminna\Replacement\Domain\TextKind;

final class DisplayFilterTest extends TestCase
{
    #[Test]
    public function keepsTheNameThePriorityAndTheKind(): void
    {
        $displayFilter = new DisplayFilter(
            'widget_title',
            9,
            TextKind::PlainText,
        );

        self::assertSame('widget_title', $displayFilter->hookName());
        self::assertSame(9, $displayFilter->priority());
        self::assertSame(TextKind::PlainText, $displayFilter->textKind());
    }

    /**
     * the values that pass through the filters of the public API
     * are never read as tags,
     * and a display filter of a verbatim text would replace nothing
     *
     * @return iterable<string, array{string, TextKind, string}>
     */
    public static function wrongArguments(): iterable
    {
        yield 'no name' => [
            '',
            TextKind::Html,
            'the name of a display filter is empty.',
        ];
        yield 'a hook of the public API' => [
            'zminna_value_text',
            TextKind::Html,
            'the hook "zminna_value_text" cannot be a display filter: the values'
                . ' that it passes are never read as tags.',
        ];
        yield 'a verbatim text' => [
            'widget_title',
            TextKind::Verbatim,
            'the display filter "widget_title" has the text kind verbatim,'
                . ' which replaces no tag; a display filter has the text kind'
                . ' HTML or plain text.',
        ];
    }

    #[Test]
    #[DataProvider('wrongArguments')]
    public function refusesAFilterThatReplacesNoTag(
        string $hookName,
        TextKind $textKind,
        string $message,
    ): void {
        $this->expectExceptionObject(new \InvalidArgumentException($message));

        new DisplayFilter($hookName, 10, $textKind);
    }

    /**
     * an add-on may start the name of a filter with `zminna_` as well
     *
     * @return iterable<string, array{string}>
     */
    public static function filtersOfOtherCode(): iterable
    {
        yield 'of an add-on' => ['zminna_shop_card'];
        yield 'that starts with `zminna`' => ['zminnafied_title'];
    }

    #[Test]
    #[DataProvider('filtersOfOtherCode')]
    public function takesAFilterWhoseNameOnlyStartsLikeAHookOfThePublicApi(
        string $hookName,
    ): void {
        $displayFilter = new DisplayFilter($hookName, 10, TextKind::Html);

        self::assertSame($hookName, $displayFilter->hookName());
    }
}
