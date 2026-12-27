<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Presentation\Hook;

use Polunich\Zminna\Replacement\Application\HookCall\FilterCallback;
use Polunich\Zminna\Replacement\Application\Replacer\Replacer;
use Polunich\Zminna\Replacement\Application\Report\Notification;
use Polunich\Zminna\Replacement\Application\Report\WrongUseReports;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Shared\Presentation\Hook\GuardedCallback;

/**
 * finishes the HTML of a block or a shortcode at its end:
 * the text of a display filter that its code has kept, as in a cache,
 * brings placeholders there. no tag of the HTML is read
 *
 * @internal
 */
final class RenderingCallbacks
{
    /**
     * the last callback of each filter, by the filter
     *
     * @var array<string, FilterCallback>
     */
    private array $finishers = [];

    public function __construct(
        private readonly Replacer $replacer,
        private readonly WrongUseReports $wrongUseReports,
    ) {}

    public function addHooks(): void
    {
        GuardedCallback::add(
            'render_block',
            $this->finishAtBlockName(...),
            PHP_INT_MAX,
            2,
        );
        GuardedCallback::add(
            'do_shortcode_tag',
            $this->finisher('do_shortcode_tag'),
            PHP_INT_MAX,
        );
        // those that give the HTML in place of a shortcode or a block
        GuardedCallback::add(
            'pre_do_shortcode_tag',
            $this->finisher('pre_do_shortcode_tag'),
            PHP_INT_MAX,
        );
        GuardedCallback::add(
            'pre_render_block',
            $this->finisher('pre_render_block'),
            PHP_INT_MAX,
        );
    }

    /**
     * finishes the HTML of the block at the end of the last filter
     * that WordPress applies to it, which has the name of the block in its own
     */
    private function finishAtBlockName(mixed $html, mixed $block): mixed
    {
        $name = is_array($block) ? $block['blockName'] ?? '' : '';

        if (is_string($name)) {
            GuardedCallback::add(
                "render_block_{$name}",
                $this->finisher("render_block_{$name}"),
                PHP_INT_MAX,
            );
        }

        return $html;
    }

    /**
     * the callback that finishes the HTML that the filter gives,
     * after its other callbacks: one for each filter,
     * since WordPress keeps one callback once, however often it is added
     */
    private function finisher(string $hookName): FilterCallback
    {
        return $this->finishers[$hookName] ??= new FilterCallback(
            $hookName,
            TextKind::Html,
            $this->finish(...),
        );
    }

    private function finish(FilterCallback $callback, mixed $html): mixed
    {
        if (!is_string($html)) {
            return $html;
        }

        $notification = new Notification();
        $finished = $this->replacer->finish($callback, $html, $notification);
        $notification->reportThrough($this->wrongUseReports, __METHOD__);

        return $finished;
    }
}
