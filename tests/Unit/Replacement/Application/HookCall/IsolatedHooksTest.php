<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Application\HookCall;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Replacement\Application\DisplayFilters;
use Polunich\Zminna\Replacement\Application\HookCall\IsolatedHooks;
use Polunich\Zminna\Replacement\Application\Report\WrongUse;
use Polunich\Zminna\Replacement\Domain\DisplayFilter;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Tests\Unit\Replacement\Application\HooksSpy;
use Polunich\Zminna\Tests\Unit\Replacement\Application\Report\WrongUseReportsSpy;

final class IsolatedHooksTest extends TestCase
{
    private HooksSpy $hooks;

    private WrongUseReportsSpy $wrongUseReports;

    private IsolatedHooks $isolatedHooks;

    protected function setUp(): void
    {
        $this->hooks = new HooksSpy();
        $this->wrongUseReports = new WrongUseReportsSpy();
        $this->isolatedHooks = new IsolatedHooks(
            $this->hooks,
            $this->wrongUseReports,
            new DisplayFilters($this->hooks, $this->wrongUseReports),
        );
    }

    /**
     * a text that is rendered before a plugin could name a hook
     * follows the default
     */
    #[Test]
    public function holdsTheDefaultUntilTheNamesAreRead(): void
    {
        $this->hooks->isolatedHooks = ['query'];

        self::assertTrue($this->isolatedHooks->contain('doing_it_wrong_run'));
        self::assertTrue($this->isolatedHooks->contain('all'));
        self::assertFalse($this->isolatedHooks->contain('query'));
        self::assertFalse($this->isolatedHooks->contain('the_title'));
    }

    #[Test]
    public function givesTheDefaultToTheFilterAndTakesItsAnswer(): void
    {
        $given = null;
        $this->hooks->isolatedHooks = static function (
            array $default,
        ) use (&$given): array {
            $given = $default;

            return ['query'];
        };

        $this->isolatedHooks->read();

        self::assertSame(IsolatedHooks::DEFAULT_NAMES, $given);
        self::assertTrue($this->isolatedHooks->contain('query'));
        self::assertFalse($this->isolatedHooks->contain('doing_it_wrong_run'));
        self::assertSame([], $this->wrongUseReports->wrongUses);
    }

    #[Test]
    public function countsNoHookThatIsNamedAfterTheRead(): void
    {
        $this->isolatedHooks->read();
        $this->hooks->isolatedHooks = ['query'];

        self::assertFalse($this->isolatedHooks->contain('query'));
        self::assertTrue($this->isolatedHooks->contain('doing_it_wrong_run'));
    }

    #[Test]
    public function keepsTheDefaultAndReportsAnAnswerThatIsNoArray(): void
    {
        $this->hooks->isolatedHooks = 'query';

        $this->isolatedHooks->read();

        self::assertTrue($this->isolatedHooks->contain('doing_it_wrong_run'));
        self::assertFalse($this->isolatedHooks->contain('query'));
        self::assertSame(
            [[
                IsolatedHooks::class . '::filtered',
                WrongUse::NonArrayIsolatedHooks,
                ['string'],
            ]],
            $this->wrongUseReports->wrongUses,
        );
    }

    /**
     * what isolates no hook:
     * no name, or a filter whose text goes into the page
     *
     * @return iterable<string, array{string}>
     */
    public static function wrongNames(): iterable
    {
        yield 'no name' => [''];
        yield 'a display filter' => ['the_title'];
        yield 'a display filter of the site' => ['widget_title'];
        yield 'the filter of the content' => ['the_content'];
        yield 'the filter of the content of a widget' => [
            'widget_block_content',
        ];
        yield 'the filter of a block' => ['render_block'];
        yield 'the filter of the blocks of one name' => [
            'render_block_core/paragraph',
        ];
        yield 'the filter in place of a block' => ['pre_render_block'];
        yield 'the filter of a shortcode' => ['do_shortcode_tag'];
        yield 'the filter in place of a shortcode' => ['pre_do_shortcode_tag'];
    }

    /**
     * the callbacks that follow in such a filter
     * would read a value as markup
     */
    #[Test]
    #[DataProvider('wrongNames')]
    public function leavesOutAndReportsANameOfNoSuchHook(string $name): void
    {
        $this->hooks->displayFilters = [
            ...DisplayFilters::defaults(),
            new DisplayFilter('widget_title', 9, TextKind::Html),
        ];
        $this->hooks->isolatedHooks = ['query', $name, 'doing_it_wrong_run'];

        $this->isolatedHooks->read();

        self::assertFalse($this->isolatedHooks->contain($name));
        self::assertTrue($this->isolatedHooks->contain('query'));
        self::assertTrue($this->isolatedHooks->contain('doing_it_wrong_run'));
        self::assertSame(
            [[
                IsolatedHooks::class . '::filtered',
                WrongUse::InvalidIsolatedHooksEntry,
                [$name],
            ]],
            $this->wrongUseReports->wrongUses,
        );
    }

    #[Test]
    public function leavesOutAndReportsAnEntryThatIsNoString(): void
    {
        $this->hooks->isolatedHooks = ['query', 5, 'doing_it_wrong_run'];

        $this->isolatedHooks->read();

        self::assertTrue($this->isolatedHooks->contain('query'));
        self::assertTrue($this->isolatedHooks->contain('doing_it_wrong_run'));
        self::assertSame(
            [[
                IsolatedHooks::class . '::filtered',
                WrongUse::InvalidIsolatedHooksEntry,
                ['int'],
            ]],
            $this->wrongUseReports->wrongUses,
        );
    }
}
