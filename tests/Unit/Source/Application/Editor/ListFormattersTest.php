<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Application\Editor;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Source\Application\Editor\ListFormatters;
use Polunich\Zminna\Source\Application\Formatter;
use Polunich\Zminna\Source\Application\Registry\FormatterDeclarations;
use Polunich\Zminna\Source\Application\Registry\RegisteredEntries;
use Polunich\Zminna\Source\Application\Registry\Registry;
use Polunich\Zminna\Source\Application\Report\Failure;
use Polunich\Zminna\Source\Application\Report\Notification;
use Polunich\Zminna\Source\Application\Report\WrongUse;
use Polunich\Zminna\Source\Domain\Description\Description;
use Polunich\Zminna\Source\Domain\Description\RegisteredFormatter;
use Polunich\Zminna\Source\Domain\Formatting\Formatting;
use Polunich\Zminna\Source\Domain\Lookup\Result;
use Polunich\Zminna\Tests\Extensions;
use Polunich\Zminna\Tests\Unit\Shared\Application\LifecycleStub;
use Polunich\Zminna\Tests\Unit\Source\Application\FormatterSpy;
use Polunich\Zminna\Tests\Unit\Source\Application\HooksSpy;
use Polunich\Zminna\Tests\Unit\Source\Application\Report\FailureReportsSpy;
use Polunich\Zminna\Tests\Unit\Source\Application\Report\WrongUseReportsSpy;

final class ListFormattersTest extends TestCase
{
    private LifecycleStub $lifecycle;

    private HooksSpy $hooks;

    private WrongUseReportsSpy $wrongUseReports;

    private FailureReportsSpy $failureReports;

    private Notification $notification;

    protected function setUp(): void
    {
        $this->lifecycle = new LifecycleStub();
        $this->hooks = new HooksSpy();
        $this->wrongUseReports = new WrongUseReportsSpy();
        $this->failureReports = new FailureReportsSpy();
        $this->notification = new Notification();
    }

    /**
     * the built-in formatters first, then the custom ones
     */
    #[Test]
    public function listsEveryFormatterWithItsDescription(): void
    {
        $own = FormatterSpy::bracketing(
            'number',
            [],
            new Description('number'),
        );
        $registered = FormatterSpy::bracketing(
            'acme/stars',
            [],
            new Description('stars'),
        );

        self::assertEquals(
            [
                new RegisteredFormatter('number', new Description('number')),
                new RegisteredFormatter(
                    'acme/stars',
                    new Description('stars'),
                ),
            ],
            $this->list([$own], $registered),
        );
        self::assertSame([], $this->notification->wrongUses());
    }

    /**
     * PHP turns a string key such as `2` into an integer,
     * and the filter of formatters accepts such a name
     */
    #[Test]
    public function listsAFormatterWhoseNameLooksLikeANumber(): void
    {
        $formatter = FormatterSpy::bracketing('2', [], new Description('two'));
        $this->hooks->formatters = static fn(): array => [$formatter];

        self::assertEquals(
            [new RegisteredFormatter('2', new Description('two'))],
            $this->list([]),
        );
    }

    /**
     * the tags that it formats have no value,
     * so an editor gets no formatter to offer
     */
    #[Test]
    public function leavesOutAFormatterThatFailsToDeclareItself(): void
    {
        $formatter = new FormatterSpy(
            'acme/stars',
            static fn(): array => ['NoSuchClass'],
            static fn(): Description => new Description('stars'),
            static fn(Formatting $formatting): Result
                => Result::withValue('*'),
        );

        self::assertSame([], $this->list([], $formatter));
        self::assertSame(
            [Failure::FormatterGaveWrongTypes],
            array_column($this->failureReports->failures, 1),
        );
    }

    #[Test]
    public function listsNothingBeforeInit(): void
    {
        $this->lifecycle->hasCompletedInit = false;

        self::assertSame(
            [],
            $this->list([FormatterSpy::bracketing('number')]),
        );
        self::assertSame(
            [[WrongUse::EarlyRead, []]],
            $this->notification->wrongUses(),
        );
    }

    /**
     * the formatters listed, the built-in ones and the custom one
     *
     * @param list<Formatter> $own
     *
     * @return list<RegisteredFormatter>
     */
    private function list(array $own, ?Formatter $registered = null): array
    {
        $this->hooks->listeners[] = static function (
            Registry $registry,
        ) use ($registered): void {
            if ($registered !== null) {
                $registry->registerFormatter($registered);
            }
        };
        $registeredEntries = new RegisteredEntries(
            $this->lifecycle,
            $this->hooks,
            Extensions::calls(),
            $this->wrongUseReports,
            $this->failureReports,
            [],
            $own,
        );

        return (new ListFormatters(
            $registeredEntries,
            new FormatterDeclarations($this->failureReports),
            $this->lifecycle,
        ))($this->notification);
    }
}
