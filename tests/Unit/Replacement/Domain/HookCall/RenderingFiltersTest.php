<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Domain\HookCall;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Replacement\Domain\HookCall\RenderingFilters;

final class RenderingFiltersTest extends TestCase
{
    /**
     * the filter, whether it belongs to the rendering of a block
     * or a shortcode,
     * and how many of the renderings in progress it finishes
     *
     * @return iterable<string, array{string, bool, int}>
     */
    public static function filters(): iterable
    {
        yield 'of a shortcode' => ['do_shortcode_tag', true, 1];
        yield 'in place of a shortcode' => ['pre_do_shortcode_tag', true, 1];
        yield 'of a block' => ['render_block', true, 1];
        yield 'of the blocks of one name' => [
            'render_block_core/paragraph',
            true,
            1,
        ];
        yield 'in place of a block, before its rendering' => [
            'pre_render_block',
            true,
            0,
        ];
        yield 'of the content of a post' => ['the_content', false, 0];
        yield 'of the data of a block' => ['render_block_data', true, 0];
        yield 'of the context of a block' => ['render_block_context', true, 0];
        yield 'that only ends like one' => ['acme_render_block', false, 0];
    }

    #[Test]
    #[DataProvider('filters')]
    public function tellsTheFiltersOfBlocksAndShortcodes(
        string $filter,
        bool $isOfRendering,
        int $renderingCount,
    ): void {
        self::assertSame($isOfRendering, RenderingFilters::contain($filter));
        self::assertSame(
            $renderingCount,
            RenderingFilters::renderingCount($filter),
        );
    }
}
