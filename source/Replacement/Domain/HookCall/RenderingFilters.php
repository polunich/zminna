<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Domain\HookCall;

/**
 * the filters whose text is the HTML of a block or a shortcode
 * that WordPress renders, or HTML that takes its place,
 * and those of the data that WordPress renders a block from
 *
 * @internal
 */
final class RenderingFilters
{
    /**
     * by the filter, how many of the renderings in progress
     * are the one that it finishes: WordPress applies `pre_render_block`
     * and the filters of the data of a block before it renders the block,
     * and the others inside the rendering
     */
    private const RENDERING_COUNTS = [
        'do_shortcode_tag' => 1,
        'pre_do_shortcode_tag' => 1,
        'pre_render_block' => 0,
        'render_block' => 1,
        'render_block_context' => 0,
        'render_block_data' => 0,
    ];

    /**
     * the start of the filter of the blocks of one name,
     * which has a namespace, as in `core/paragraph`
     */
    private const BLOCK_PREFIX = 'render_block_';

    public static function contain(string $filterName): bool
    {
        return isset(self::RENDERING_COUNTS[$filterName])
            || str_starts_with($filterName, self::BLOCK_PREFIX);
    }

    /**
     * how many of the renderings in progress are the one
     * that the filter finishes: 0 or 1, and 0 for any other filter
     */
    public static function renderingCount(string $filterName): int
    {
        return self::RENDERING_COUNTS[$filterName]
            ?? (int) str_starts_with($filterName, self::BLOCK_PREFIX);
    }
}
