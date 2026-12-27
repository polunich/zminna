<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Application;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Replacement\Application\DisplayFilters;
use Polunich\Zminna\Replacement\Application\Report\WrongUse;
use Polunich\Zminna\Replacement\Domain\DisplayFilter;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Tests\Unit\Replacement\Application\Report\WrongUseReportsSpy;

final class DisplayFiltersTest extends TestCase
{
    private HooksSpy $hooks;

    private WrongUseReportsSpy $wrongUseReports;

    private DisplayFilters $displayFilters;

    protected function setUp(): void
    {
        $this->hooks = new HooksSpy();
        $this->wrongUseReports = new WrongUseReportsSpy();
        $this->displayFilters = new DisplayFilters(
            $this->hooks,
            $this->wrongUseReports,
        );
    }

    #[Test]
    public function holdTheFiltersOfPostTextByDefault(): void
    {
        self::assertEquals(
            [
                new DisplayFilter('the_content', 7, TextKind::Html),
                new DisplayFilter('get_the_excerpt', 9, TextKind::Html),
                new DisplayFilter('the_title', 9, TextKind::Html),
                new DisplayFilter('single_post_title', 9, TextKind::Html),
                new DisplayFilter('list_pages', 9, TextKind::Html),
                new DisplayFilter(
                    'render_block_core/page-list',
                    9,
                    TextKind::Html,
                ),
            ],
            DisplayFilters::defaults(),
        );
    }

    #[Test]
    public function giveTheDefaultToTheFilterAndTakeItsAnswer(): void
    {
        $title = new DisplayFilter('widget_title', 9, TextKind::Html);
        $this->hooks->displayFilters = [$title];

        self::assertSame([$title], $this->displayFilters->all());
        self::assertEquals(
            [DisplayFilters::defaults()],
            $this->hooks->displayFiltersArguments,
        );
        self::assertSame([], $this->wrongUseReports->wrongUses);
    }

    #[Test]
    public function countEqualEntriesOfOneNameOnce(): void
    {
        $this->hooks->displayFilters = [
            new DisplayFilter('widget_title', 9, TextKind::Html),
            new DisplayFilter('widget_title', 9, TextKind::Html),
        ];

        self::assertEquals(
            [new DisplayFilter('widget_title', 9, TextKind::Html)],
            $this->displayFilters->all(),
        );
        self::assertSame([], $this->wrongUseReports->wrongUses);
    }

    /**
     * nothing tells which kind the text of the filter is of,
     * or before which callback its tags are safe,
     * so they stay as written
     */
    #[Test]
    public function leaveOutAndReportTheEntriesOfOneNameThatDiffer(): void
    {
        $this->hooks->displayFilters = [
            ...DisplayFilters::defaults(),
            new DisplayFilter('the_content', 7, TextKind::PlainText),
            new DisplayFilter('get_the_excerpt', 10, TextKind::Html),
        ];

        self::assertEquals(
            [
                new DisplayFilter('the_title', 9, TextKind::Html),
                new DisplayFilter('single_post_title', 9, TextKind::Html),
                new DisplayFilter('list_pages', 9, TextKind::Html),
                new DisplayFilter(
                    'render_block_core/page-list',
                    9,
                    TextKind::Html,
                ),
            ],
            $this->displayFilters->all(),
        );
        self::assertSame(
            [
                [
                    DisplayFilters::class . '::filtered',
                    WrongUse::ConflictingDisplayFilters,
                    ['the_content'],
                ],
                [
                    DisplayFilters::class . '::filtered',
                    WrongUse::ConflictingDisplayFilters,
                    ['get_the_excerpt'],
                ],
            ],
            $this->wrongUseReports->wrongUses,
        );
    }

    #[Test]
    public function leaveOutAndReportAnEntryThatIsNoDisplayFilter(): void
    {
        $title = new DisplayFilter('widget_title', 9, TextKind::Html);
        $this->hooks->displayFilters = ['the_content', $title, null];

        self::assertSame([$title], $this->displayFilters->all());
        self::assertSame(
            [
                [
                    DisplayFilters::class . '::filtered',
                    WrongUse::InvalidDisplayFiltersEntry,
                    ['string'],
                ],
                [
                    DisplayFilters::class . '::filtered',
                    WrongUse::InvalidDisplayFiltersEntry,
                    ['null'],
                ],
            ],
            $this->wrongUseReports->wrongUses,
        );
    }

    #[Test]
    public function keepTheDefaultAndReportAnAnswerThatIsNoArray(): void
    {
        $this->hooks->displayFilters = new DisplayFilter(
            'widget_title',
            9,
            TextKind::Html,
        );

        self::assertEquals(
            DisplayFilters::defaults(),
            $this->displayFilters->all(),
        );
        self::assertSame(
            [
                [
                    DisplayFilters::class . '::filtered',
                    WrongUse::NonArrayDisplayFilters,
                    [DisplayFilter::class],
                ],
            ],
            $this->wrongUseReports->wrongUses,
        );
    }

    #[Test]
    public function holdNoneWhereTheFilterLeavesNone(): void
    {
        $this->hooks->displayFilters = [];

        self::assertSame([], $this->displayFilters->all());
    }

    #[Test]
    public function readTheFilterOnce(): void
    {
        $this->displayFilters->all();
        $this->displayFilters->valueHoldingHookNames();
        $this->displayFilters->all();

        self::assertCount(1, $this->hooks->displayFiltersArguments);
    }
}
