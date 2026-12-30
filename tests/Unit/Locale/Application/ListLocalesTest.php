<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Locale\Application;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Locale\Application\ListLocales;
use Polunich\Zminna\Locale\Application\Report\Notification;
use Polunich\Zminna\Locale\Application\Report\WrongUse;
use Polunich\Zminna\Locale\Application\SiteLocales;
use Polunich\Zminna\Locale\Application\TranslationPlugin\Plugins;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\SiteLocale;
use Polunich\Zminna\Tests\Extensions;
use Polunich\Zminna\Tests\Unit\Locale\Application\Report\WrongUseReportsSpy;
use Polunich\Zminna\Tests\Unit\Shared\Application\LifecycleStub;
use Polunich\Zminna\Tests\Unit\Shared\Application\SitesStub;

final class ListLocalesTest extends TestCase
{
    private LifecycleStub $lifecycle;

    private CoreTranslationsSpy $coreTranslations;

    private HooksSpy $localeHooks;

    private WrongUseReportsSpy $localeWrongUseReports;

    private Notification $notification;

    protected function setUp(): void
    {
        $this->lifecycle = new LifecycleStub();
        $this->coreTranslations = new CoreTranslationsSpy();
        $this->localeHooks = new HooksSpy();
        $this->localeWrongUseReports = new WrongUseReportsSpy();
        $this->notification = new Notification();
    }

    #[Test]
    public function listsTheLocalesOfTheSite(): void
    {
        self::assertEquals(
            [
                new SiteLocale(Locale::fromIdentifier('uk'), true),
                new SiteLocale(Locale::fromIdentifier('en-US'), true),
            ],
            $this->list(),
        );
        self::assertSame([], $this->notification->wrongUses());
    }

    /**
     * a translation plugin and the callbacks of the filter of locales
     * are ready once `init` has ended
     */
    #[Test]
    public function refusesAListingBeforeInit(): void
    {
        $this->lifecycle->hasCompletedInit = false;

        self::assertSame([], $this->list());
        self::assertSame(
            [[WrongUse::EarlyRead, []]],
            $this->notification->wrongUses(),
        );
        self::assertSame([], $this->localeHooks->localesArguments);
    }

    /**
     * @return list<SiteLocale>
     */
    private function list(): array
    {
        $listLocales = new ListLocales(
            new SiteLocales(
                new Plugins([], Extensions::calls()),
                $this->coreTranslations,
                $this->localeHooks,
                $this->localeWrongUseReports,
                new SitesStub(),
            ),
            $this->lifecycle,
        );

        return $listLocales($this->notification);
    }
}
