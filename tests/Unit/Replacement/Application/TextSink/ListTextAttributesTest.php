<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Application\TextSink;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Replacement\Application\Report\Notification;
use Polunich\Zminna\Replacement\Application\Report\WrongUse;
use Polunich\Zminna\Replacement\Application\TextSink\ListTextAttributes;
use Polunich\Zminna\Replacement\Application\TextSink\TextAttributes;
use Polunich\Zminna\Tests\Unit\Replacement\Application\HooksSpy;
use Polunich\Zminna\Tests\Unit\Replacement\Application\Report\WrongUseReportsSpy;
use Polunich\Zminna\Tests\Unit\Shared\Application\LifecycleStub;

final class ListTextAttributesTest extends TestCase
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
    public function listsTheNamesAsTheSiteNarrowedThem(): void
    {
        $this->hooks->textAttributes = ['title', 'alt'];
        $notification = new Notification();

        self::assertSame(
            ['title', 'alt'],
            $this->list($notification),
        );
        self::assertSame([], $notification->wrongUses());
    }

    #[Test]
    public function listsNothingBeforeInit(): void
    {
        $this->lifecycle->hasCompletedInit = false;
        $notification = new Notification();

        self::assertSame([], $this->list($notification));
        self::assertSame(
            [[WrongUse::EarlyRead, []]],
            $notification->wrongUses(),
        );
        self::assertSame([], $this->hooks->textAttributesArguments);
    }

    /**
     * @return list<string>
     */
    private function list(Notification $notification): array
    {
        return (new ListTextAttributes(
            new TextAttributes(
                $this->lifecycle,
                $this->hooks,
                $this->wrongUseReports,
            ),
            $this->lifecycle,
        ))($notification);
    }
}
