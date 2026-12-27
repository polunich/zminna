<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Shared\Application\Report;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Locale\Application\Report\Notification as LocaleNotification;
use Polunich\Zminna\Locale\Application\Report\WrongUse as LocaleWrongUse;
use Polunich\Zminna\Replacement\Application\Report\Notification as ReplacementNotification;
use Polunich\Zminna\Replacement\Application\Report\WrongUse as ReplacementWrongUse;
use Polunich\Zminna\Shared\Application\Report\Notification;
use Polunich\Zminna\Shared\Application\Report\WrongUse;
use Polunich\Zminna\Source\Application\Report\Notification as SourceNotification;
use Polunich\Zminna\Source\Application\Report\WrongUse as SourceWrongUse;
use Polunich\Zminna\Tests\Unit\Shared\Application\LifecycleStub;
use Polunich\Zminna\Tests\Unit\Source\Application\Report\WrongUseReportsSpy;

final class NotificationTest extends TestCase
{
    private WrongUseReportsSpy $wrongUseReports;

    protected function setUp(): void
    {
        $this->wrongUseReports = new WrongUseReportsSpy();
    }

    #[Test]
    public function reportsEachWrongUseInTheOrderFoundForTheFunction(): void
    {
        $notification = new SourceNotification();
        $notification->add(SourceWrongUse::NoTag, 'quantity');
        $notification->add(SourceWrongUse::UnknownLocale, 'fr', 'en_US, uk');

        $notification->reportThrough($this->wrongUseReports, 'tagPreview');

        self::assertSame(
            [
                ['tagPreview', SourceWrongUse::NoTag, ['quantity']],
                [
                    'tagPreview',
                    SourceWrongUse::UnknownLocale,
                    ['fr', 'en_US, uk'],
                ],
            ],
            $this->wrongUseReports->wrongUses,
        );
    }

    #[Test]
    public function reportsNothingWithoutAWrongUse(): void
    {
        (new SourceNotification())->reportThrough(
            $this->wrongUseReports,
            'tagPreview',
        );

        self::assertSame([], $this->wrongUseReports->wrongUses);
    }

    /**
     * each module notes its own case, whose words say what was read
     *
     * @return iterable<string, array{Notification<covariant WrongUse>, WrongUse}>
     */
    public static function notifications(): iterable
    {
        yield 'locales' => [
            new LocaleNotification(),
            LocaleWrongUse::EarlyRead,
        ];
        yield 'sources' => [
            new SourceNotification(),
            SourceWrongUse::EarlyRead,
        ];
        yield 'replacement' => [
            new ReplacementNotification(),
            ReplacementWrongUse::EarlyRead,
        ];
    }

    /**
     * @param Notification<covariant WrongUse> $notification
     */
    #[Test]
    #[DataProvider('notifications')]
    public function notesAReadBeforeInitAsAnEarlyRead(
        Notification $notification,
        WrongUse $earlyRead,
    ): void {
        $lifecycle = new LifecycleStub();
        $lifecycle->hasCompletedInit = false;

        $notification->requireInit($lifecycle);

        self::assertTrue($notification->hasEarlyRead());
        self::assertSame([[$earlyRead, []]], $notification->wrongUses());
    }

    #[Test]
    public function notesTheReadsOfAUseCaseBeforeInitOnce(): void
    {
        $notification = new SourceNotification();

        $notification->addEarlyRead();
        $notification->add(SourceWrongUse::NoTag, 'quantity');
        $notification->addEarlyRead();

        self::assertTrue($notification->hasEarlyRead());
        self::assertSame(
            [
                [SourceWrongUse::EarlyRead, []],
                [SourceWrongUse::NoTag, ['quantity']],
            ],
            $notification->wrongUses(),
        );
    }

    #[Test]
    public function notesNothingAfterInit(): void
    {
        $notification = new SourceNotification();
        $notification->add(SourceWrongUse::NoTag, 'quantity');

        $notification->requireInit(new LifecycleStub());

        self::assertFalse($notification->hasEarlyRead());
        self::assertSame(
            [[SourceWrongUse::NoTag, ['quantity']]],
            $notification->wrongUses(),
        );
    }
}
