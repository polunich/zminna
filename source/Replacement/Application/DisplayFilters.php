<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application;

use Polunich\Zminna\Replacement\Application\Report\WrongUse;
use Polunich\Zminna\Replacement\Application\Report\WrongUseReports;
use Polunich\Zminna\Replacement\Domain\DisplayFilter;
use Polunich\Zminna\Replacement\Domain\TextKind;

/**
 * the display filters whose tags are replaced: by default those
 * that render the title, the content and the excerpt of posts.
 * a site changes them through the filter `zminna_display_filters`
 *
 * @internal
 */
final class DisplayFilters
{
    /**
     * the filters in which WordPress renders blocks,
     * those that show other posts among them,
     * and then runs the shortcodes of the whole text:
     * a value that the text held by then would run as one
     */
    public const SHORTCODE_FILTERS = ['the_content', 'widget_block_content'];

    /**
     * the display filters that the site leaves, read once in a request
     *
     * @var list<DisplayFilter>|null
     */
    private ?array $displayFilters = null;

    public function __construct(
        private readonly Hooks $hooks,
        private readonly WrongUseReports $wrongUseReports,
    ) {}

    /**
     * the filters of post text, each of HTML whose tags are set aside
     * before everything that WordPress renders into the text:
     * before the hooked blocks and the embeds at priority 8 of `the_content`,
     * and before the callbacks at the default priority of the other filters.
     * the block Page List and `wp_dropdown_pages()`
     * show the titles of pages without `the_title`:
     * the one passes them through the filter of the block alone,
     * the other through `list_pages`
     *
     * @return list<DisplayFilter>
     */
    public static function defaults(): array
    {
        return [
            new DisplayFilter('the_content', 7, TextKind::Html),
            new DisplayFilter('get_the_excerpt', 9, TextKind::Html),
            new DisplayFilter('the_title', 9, TextKind::Html),
            new DisplayFilter('single_post_title', 9, TextKind::Html),
            new DisplayFilter('list_pages', 9, TextKind::Html),
            new DisplayFilter('render_block_core/page-list', 9, TextKind::Html),
        ];
    }

    /**
     * the display filters, one for each name
     *
     * @return list<DisplayFilter>
     */
    public function all(): array
    {
        return $this->displayFilters ??= $this->filtered();
    }

    /**
     * the names of the filters that hold every value back to their ends:
     * of the display filters and of those that run shortcodes
     *
     * @return list<string>
     */
    public function valueHoldingHookNames(): array
    {
        return array_values(array_unique([
            ...self::SHORTCODE_FILTERS,
            ...array_map(
                static fn(DisplayFilter $displayFilter): string
                    => $displayFilter->hookName(),
                $this->all(),
            ),
        ]));
    }

    /**
     * the display filters that the site returns.
     * an answer that is no array leaves the default;
     * an entry that is no display filter is left out;
     * those of one name that differ in their priority or their kind
     * are left out, so that the tags of the filter stay as written,
     * as nothing tells which of them is right,
     * and those that are equal count once
     *
     * @return list<DisplayFilter>
     */
    private function filtered(): array
    {
        $filtered = $this->hooks->displayFilters(self::defaults());

        if (!is_array($filtered)) {
            $this->report(
                WrongUse::NonArrayDisplayFilters,
                get_debug_type($filtered),
            );

            return self::defaults();
        }

        $displayFiltersByName = [];

        foreach ($filtered as $displayFilter) {
            if ($displayFilter instanceof DisplayFilter) {
                $displayFiltersByName[$displayFilter->hookName()][]
                    = $displayFilter;
            } else {
                $this->report(
                    WrongUse::InvalidDisplayFiltersEntry,
                    get_debug_type($displayFilter),
                );
            }
        }

        $displayFilters = [];

        foreach ($displayFiltersByName as $sameName) {
            $first = $sameName[0];

            if (!self::areEqual($first, array_slice($sameName, 1))) {
                $this->report(
                    WrongUse::ConflictingDisplayFilters,
                    $first->hookName(),
                );

                continue;
            }

            $displayFilters[] = $first;
        }

        return $displayFilters;
    }

    /**
     * whether each of the others has the priority and the kind of the first
     *
     * @param list<DisplayFilter> $others
     */
    private static function areEqual(DisplayFilter $first, array $others): bool
    {
        foreach ($others as $other) {
            if (
                $other->priority() !== $first->priority()
                || $other->textKind() !== $first->textKind()
            ) {
                return false;
            }
        }

        return true;
    }

    private function report(WrongUse $wrongUse, string ...$arguments): void
    {
        $this->wrongUseReports->report(
            self::class . '::filtered',
            $wrongUse,
            ...$arguments,
        );
    }
}
