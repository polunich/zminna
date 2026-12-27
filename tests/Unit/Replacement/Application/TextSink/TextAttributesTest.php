<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Application\TextSink;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Replacement\Application\Report\WrongUse;
use Polunich\Zminna\Replacement\Application\TextSink\TextAttributes;
use Polunich\Zminna\Tests\Unit\Replacement\Application\HooksSpy;
use Polunich\Zminna\Tests\Unit\Replacement\Application\Report\WrongUseReportsSpy;
use Polunich\Zminna\Tests\Unit\Shared\Application\LifecycleStub;

final class TextAttributesTest extends TestCase
{
    private LifecycleStub $lifecycle;

    private HooksSpy $hooks;

    private WrongUseReportsSpy $wrongUseReports;

    protected function setUp(): void
    {
        $this->lifecycle = new LifecycleStub();
        $this->hooks = new HooksSpy();
        $this->wrongUseReports = new WrongUseReportsSpy();
    }

    #[Test]
    public function givesTheDefaultToTheFilterAndTakesItsAnswer(): void
    {

        $names = $this->textAttributes()->names();

        self::assertSame(TextAttributes::DEFAULT_NAMES, $names);
        self::assertSame(
            [TextAttributes::DEFAULT_NAMES],
            $this->hooks->textAttributesArguments,
        );
        self::assertSame([], $this->wrongUseReports->wrongUses);
    }

    /**
     * a callback of the filter may show a text with a tag in an attribute
     */
    #[Test]
    public function givesTheDefaultToACallbackOfTheFilter(): void
    {
        $textAttributes = $this->textAttributes();
        $inside = null;
        $this->hooks->textAttributes = static function () use (
            $textAttributes,
            &$inside,
        ): array {
            $inside = $textAttributes->names();

            return ['title'];
        };

        $names = $textAttributes->names();

        self::assertSame(TextAttributes::DEFAULT_NAMES, $inside);
        self::assertSame(['title'], $names);
        self::assertSame(['title'], $textAttributes->names());
        self::assertCount(1, $this->hooks->textAttributesArguments);
    }

    #[Test]
    public function takesTheNamesThatTheFilterLeaves(): void
    {
        $this->hooks->textAttributes = ['title', 'alt', 'title'];

        $names = $this->textAttributes()->names();

        self::assertSame(['title', 'alt'], $names);
        self::assertSame([], $this->wrongUseReports->wrongUses);
    }

    #[Test]
    public function showsAValueInNoAttributeWhereTheFilterLeavesNone(): void
    {
        $this->hooks->textAttributes = [];

        self::assertSame([], $this->textAttributes()->names());
    }

    /**
     * escaping for HTML makes no value safe in an address, a style
     * or an event handler,
     * and a name in another case is no name that the tag processor gives
     */
    #[Test]
    public function leavesOutAndReportsWhatTheDefaultDoesNotHold(): void
    {
        $this->hooks->textAttributes = ['alt', 'href', 'Title', 7];

        $names = $this->textAttributes()->names();

        self::assertSame(['alt'], $names);
        self::assertSame(
            [
                [
                    TextAttributes::class . '::narrowed',
                    WrongUse::InvalidTextAttributesEntry,
                    ['href'],
                ],
                [
                    TextAttributes::class . '::narrowed',
                    WrongUse::InvalidTextAttributesEntry,
                    ['Title'],
                ],
                [
                    TextAttributes::class . '::narrowed',
                    WrongUse::InvalidTextAttributesEntry,
                    ['int'],
                ],
            ],
            $this->wrongUseReports->wrongUses,
        );
    }

    #[Test]
    public function keepsTheDefaultAndReportsAFilterThatReturnsNoArray(): void
    {
        $this->hooks->textAttributes = 'alt';

        $names = $this->textAttributes()->names();

        self::assertSame(TextAttributes::DEFAULT_NAMES, $names);
        self::assertSame(
            [[
                TextAttributes::class . '::narrowed',
                WrongUse::NonArrayTextAttributes,
                ['string'],
            ]],
            $this->wrongUseReports->wrongUses,
        );
    }

    #[Test]
    public function readsTheFilterOnceInARequest(): void
    {
        $this->hooks->textAttributes = ['alt', 'href'];
        $textAttributes = $this->textAttributes();

        $textAttributes->names();
        $textAttributes->names();

        self::assertCount(1, $this->hooks->textAttributesArguments);
        self::assertCount(1, $this->wrongUseReports->wrongUses);
    }

    /**
     * the filter that threw has given no names,
     * so the next read asks it again
     */
    #[Test]
    public function appliesTheFilterAgainAfterItThrew(): void
    {
        $textAttributes = $this->textAttributes();
        $this->hooks->textAttributes = static function (): never {
            throw new \RuntimeException('no database.');
        };

        try {
            $textAttributes->names();
            self::fail('the filter did not throw.');
        } catch (\RuntimeException) {
        }

        $this->hooks->textAttributes = ['alt'];

        self::assertSame(['alt'], $textAttributes->names());
    }

    /**
     * a theme adds its callbacks after the plugins are loaded,
     * so a read before the end of `init` does not decide the names
     * of the rest of the request
     */
    #[Test]
    public function keepsNoNamesThatItReadsBeforeInit(): void
    {
        $this->lifecycle->hasCompletedInit = false;
        $textAttributes = $this->textAttributes();
        $early = $textAttributes->names();
        $this->lifecycle->hasCompletedInit = true;
        $this->hooks->textAttributes = ['alt'];

        self::assertSame(TextAttributes::DEFAULT_NAMES, $early);
        self::assertSame(['alt'], $textAttributes->names());
        self::assertSame(['alt'], $textAttributes->names());
        self::assertCount(2, $this->hooks->textAttributesArguments);
    }

    private function textAttributes(): TextAttributes
    {
        return new TextAttributes(
            $this->lifecycle,
            $this->hooks,
            $this->wrongUseReports,
        );
    }
}
