<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Replacement\Presentation\Hook;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Replacement\Application\Report\WrongUse;
use Polunich\Zminna\Replacement\Presentation\Hook\RenderingCallbacks;
use Polunich\Zminna\Source\Application\Registry\Registry;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;
use Polunich\Zminna\Tests\Integration\Source\Application\InMemorySource;
use Polunich\Zminna\Tests\Unit\Replacement\Application\Report\WrongUseReportsSpy;

/**
 * the HTML of a block or a shortcode that WordPress renders
 * outside every call of a display filter, as in a template or a widget:
 * its code has kept the text of a display filter, as in a cache,
 * which brings its placeholders there
 */
final class RenderingCallbacksTest extends WordPressTestCase
{
    private const SHORTCODE = 'zminna_test_kept';

    private const BLOCK = 'zminna-test/kept';

    private const OUTER_BLOCK = 'zminna-test/outer';

    private WrongUseReportsSpy $wrongUseReports;

    protected function setUp(): void
    {
        parent::setUp();

        add_action(
            'zminna_register',
            static function (Registry $registry): void {
                $registry->registerSource(
                    new InMemorySource(['k' => 'Tom & Jerry']),
                );
            },
        );
        $this->wrongUseReports = new WrongUseReportsSpy();
        (new RenderingCallbacks(
            self::replacer(self::reader()),
            $this->wrongUseReports,
        ))->addHooks();
        add_shortcode(
            self::SHORTCODE,
            static fn(): string => 's ' . self::valuePlaceholder('k'),
        );
        register_block_type(self::BLOCK, [
            'render_callback' => static fn(): string
                => 'b ' . self::valuePlaceholder('k'),
        ]);
    }

    protected function tearDown(): void
    {
        remove_shortcode(self::SHORTCODE);
        $blockTypes = \WP_Block_Type_Registry::get_instance();

        foreach ([self::BLOCK, self::OUTER_BLOCK] as $name) {
            if ($blockTypes->is_registered($name)) {
                unregister_block_type($name);
            }
        }

        parent::tearDown();
    }

    #[Test]
    public function putsTheValuesIntoTheHtmlOfAShortcode(): void
    {
        self::assertSame(
            't s Tom &amp; Jerry.',
            do_shortcode('t [' . self::SHORTCODE . '].'),
        );
    }

    /**
     * the shortcode has kept the text from an earlier request
     */
    #[Test]
    public function givesTheTagsBackInHtmlRenderedBeforeInit(): void
    {
        self::rewindBeforeInit();

        $html = do_shortcode('[' . self::SHORTCODE . ']');

        self::assertSame('s ' . InMemorySource::tag('k'), $html);
        self::assertSame(
            [[RenderingCallbacks::class . '::finish', WrongUse::EarlyRead, []]],
            $this->wrongUseReports->wrongUses,
        );
    }

    #[Test]
    public function putsTheValuesIntoTheHtmlOfABlock(): void
    {
        self::assertSame(
            'b Tom &amp; Jerry',
            do_blocks('<!-- wp:' . self::BLOCK . ' /-->'),
        );
    }

    /**
     * WordPress renders the HTML between the blocks as a block without a name
     */
    #[Test]
    public function putsTheValuesIntoTheHtmlBetweenTheBlocks(): void
    {
        self::assertSame(
            '<p>t Tom &amp; Jerry</p>',
            do_blocks('<p>t ' . self::valuePlaceholder('k') . '</p>'),
        );
    }

    /**
     * a callback of a filter of the block may render a text into its HTML,
     * and reads placeholders there and no value,
     * since it may run the shortcodes and the blocks of what it reads
     */
    #[Test]
    public function finishesTheHtmlOfABlockAfterTheFiltersOfTheBlock(): void
    {
        $seen = [];

        foreach (['render_block', 'render_block_' . self::BLOCK] as $filter) {
            add_filter(
                $filter,
                static function (string $html) use (&$seen): string {
                    $seen[] = $html;

                    return $html . ' f ' . self::valuePlaceholder('k');
                },
                PHP_INT_MAX - 2,
            );
        }

        $html = do_blocks('<!-- wp:' . self::BLOCK . ' /-->');

        self::assertSame(
            'b Tom &amp; Jerry f Tom &amp; Jerry f Tom &amp; Jerry',
            $html,
        );
        self::assertSame(
            [
                'b ' . self::valuePlaceholder('k'),
                'b ' . self::valuePlaceholder('k')
                    . ' f ' . self::valuePlaceholder('k'),
            ],
            $seen,
        );
    }

    /**
     * as for a block: a callback of the filter of every shortcode
     * may render a text into the HTML of one
     */
    #[Test]
    public function finishesTheHtmlOfAShortcodeAfterTheFiltersOfShortcodes(
    ): void {
        $seen = null;
        add_filter(
            'do_shortcode_tag',
            static function (string $html) use (&$seen): string {
                $seen = $html;

                return $html . ' f ' . self::valuePlaceholder('k');
            },
            PHP_INT_MAX - 2,
        );

        $html = do_shortcode('[' . self::SHORTCODE . ']');

        self::assertSame('s Tom &amp; Jerry f Tom &amp; Jerry', $html);
        self::assertSame('s ' . self::valuePlaceholder('k'), $seen);
    }

    /**
     * the block around another one answers for the HTML of both:
     * its code may keep what the inner block gave
     */
    #[Test]
    public function showsNoValueOfABlockToTheBlockAroundIt(): void
    {
        $seen = null;
        register_block_type(self::OUTER_BLOCK, [
            'render_callback' => static function (
                array $attributes,
                string $content,
            ) use (&$seen): string {
                $seen = $content;

                return "<div>{$content}</div>";
            },
        ]);

        $html = do_blocks(
            '<!-- wp:' . self::OUTER_BLOCK . ' -->'
            . '<!-- wp:' . self::BLOCK . ' /-->'
            . '<!-- /wp:' . self::OUTER_BLOCK . ' -->',
        );

        self::assertSame('<div>b Tom &amp; Jerry</div>', $html);
        self::assertSame('b ' . self::valuePlaceholder('k'), $seen);
    }

    #[Test]
    public function addsOneCallbackForTheBlocksOfAName(): void
    {
        do_blocks(str_repeat('<!-- wp:' . self::BLOCK . ' /-->', 3));

        $hooks = $GLOBALS['wp_filter'];
        self::assertIsArray($hooks);
        $hook = $hooks['render_block_' . self::BLOCK] ?? null;
        self::assertInstanceOf(\WP_Hook::class, $hook);
        $callbacks = $hook->callbacks[PHP_INT_MAX] ?? null;
        self::assertIsArray($callbacks);
        self::assertCount(1, $callbacks);
    }

    /**
     * a filter that gives the HTML in place of a shortcode or a block,
     * and what WordPress renders through it
     *
     * @return iterable<string, array{string, \Closure(): string}>
     */
    public static function replacingFilters(): iterable
    {
        yield 'in place of a shortcode' => [
            'pre_do_shortcode_tag',
            static fn(): string => do_shortcode('[' . self::SHORTCODE . ']'),
        ];
        yield 'in place of a block' => [
            'pre_render_block',
            static fn(): string
                => do_blocks('<!-- wp:' . self::BLOCK . ' /-->'),
        ];
    }

    /**
     * @param \Closure(): string $render
     */
    #[Test]
    #[DataProvider('replacingFilters')]
    public function putsTheValuesIntoTheHtmlThatACallbackGives(
        string $filter,
        \Closure $render,
    ): void {
        add_filter(
            $filter,
            static fn(): string => 'p ' . self::valuePlaceholder('k'),
        );

        self::assertSame('p Tom &amp; Jerry', $render());
    }

    /**
     * the filters of what WordPress renders,
     * each with what a callback before the last may give in place of HTML
     *
     * @return iterable<string, array{string, mixed}>
     */
    public static function filters(): iterable
    {
        yield 'the HTML of a shortcode' => ['do_shortcode_tag', null];
        yield 'in place of a shortcode' => ['pre_do_shortcode_tag', false];
        yield 'in place of a block' => ['pre_render_block', null];
        yield 'the HTML of a block' => ['render_block_' . self::BLOCK, 7];
    }

    #[Test]
    #[DataProvider('filters')]
    public function keepsWhatIsNoHtml(string $filter, mixed $given): void
    {
        do_blocks('<!-- wp:' . self::BLOCK . ' /-->');

        // with the block that the callbacks of WordPress read
        $kept = apply_filters(
            $filter,
            $given,
            ['blockName' => self::BLOCK, 'attrs' => []],
            null,
            [],
        );

        self::assertSame($given, $kept);
    }

    /**
     * a filter of what WordPress renders and what renders through it
     *
     * @return iterable<string, array{string, \Closure(): string, string}>
     */
    public static function guardedFilters(): iterable
    {
        $shortcode = static fn(): string
            => do_shortcode('[' . self::SHORTCODE . ']');
        $block = static fn(): string
            => do_blocks('<!-- wp:' . self::BLOCK . ' /-->');

        yield 'the HTML of a shortcode' => [
            'do_shortcode_tag',
            $shortcode,
            's Tom &amp; Jerry',
        ];
        yield 'in place of a shortcode' => [
            'pre_do_shortcode_tag',
            self::withHtmlInPlace('pre_do_shortcode_tag', $shortcode),
            'p Tom &amp; Jerry',
        ];
        yield 'in place of a block' => [
            'pre_render_block',
            self::withHtmlInPlace('pre_render_block', $block),
            'p Tom &amp; Jerry',
        ];
        yield 'the HTML of every block' => [
            'render_block',
            $block,
            'b Tom &amp; Jerry',
        ];
        yield 'the HTML of the blocks of a name' => [
            'render_block_' . self::BLOCK,
            $block,
            'b Tom &amp; Jerry',
        ];
    }

    /**
     * @param \Closure(): string $render
     */
    #[Test]
    #[DataProvider('guardedFilters')]
    public function finishesTheHtmlAfterACallbackThatRemovedItself(
        string $filter,
        \Closure $render,
        string $html,
    ): void {
        // the filter of the blocks of one name gets its last callback
        // at the first block
        $render();
        self::addCallbackThatRemovesItself($filter, PHP_INT_MAX - 1);

        self::assertSame($html, $render());
    }

    /**
     * what renders once a callback of the filter gives the HTML
     * in place of the shortcode or the block
     *
     * @param \Closure(): string $render
     *
     * @return \Closure(): string
     */
    private static function withHtmlInPlace(
        string $filter,
        \Closure $render,
    ): \Closure {
        return static function () use ($filter, $render): string {
            add_filter(
                $filter,
                static fn(): string => 'p ' . self::valuePlaceholder('k'),
            );

            return $render();
        };
    }
}
