<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Application;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Replacement\Application\Report\WrongUse;
use Polunich\Zminna\Replacement\Application\RestTexts;
use Polunich\Zminna\Replacement\Domain\RouteTexts;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Tests\Unit\Replacement\Application\Report\WrongUseReportsSpy;

final class RestTextsTest extends TestCase
{
    private HooksSpy $hooks;

    private WrongUseReportsSpy $wrongUseReports;

    private RestTexts $restTexts;

    protected function setUp(): void
    {
        $this->hooks = new HooksSpy();
        $this->wrongUseReports = new WrongUseReportsSpy();
        $this->restTexts = new RestTexts($this->hooks, $this->wrongUseReports);
    }

    /**
     * each plugin names its own parts of the data of a route,
     * as WordPress lets each register its own fields of an object
     */
    #[Test]
    public function keepEveryEntryOfOneRoute(): void
    {
        $note = new RouteTexts('/a/v1/b', ['$.note' => TextKind::PlainText]);
        $text = new RouteTexts('/a/v1/b', ['$.text' => TextKind::Html]);
        $this->hooks->restTexts = [$note, $text];

        self::assertSame([$note, $text], $this->restTexts->read());
        self::assertSame([], $this->wrongUseReports->wrongUses);
    }

    #[Test]
    public function leaveOutAndReportAnEntryThatIsNoRouteTexts(): void
    {
        $note = new RouteTexts('/a/v1/b', ['$.note' => TextKind::PlainText]);
        $this->hooks->restTexts = ['/a/v1/b', $note, null];

        self::assertSame([$note], $this->restTexts->read());
        self::assertSame(
            [
                [
                    RestTexts::class . '::read',
                    WrongUse::InvalidRestTextsEntry,
                    ['string'],
                ],
                [
                    RestTexts::class . '::read',
                    WrongUse::InvalidRestTextsEntry,
                    ['null'],
                ],
            ],
            $this->wrongUseReports->wrongUses,
        );
    }

    #[Test]
    public function nameNoneAndReportAnAnswerThatIsNoArray(): void
    {
        $this->hooks->restTexts = new RouteTexts('/a/v1/b', []);

        self::assertSame([], $this->restTexts->read());
        self::assertSame(
            [
                [
                    RestTexts::class . '::read',
                    WrongUse::NonArrayRestTexts,
                    [RouteTexts::class],
                ],
            ],
            $this->wrongUseReports->wrongUses,
        );
    }
}
