<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Presentation\Hook;

use Polunich\Zminna\Replacement\Application\Trimming\DropCutPlaceholder;
use Polunich\Zminna\Shared\Presentation\Hook\GuardedCallback;

/**
 * gives the texts that `wp_trim_words()` trimmed
 * without what is left of a placeholder that the trim cut
 *
 * @internal
 */
final readonly class WordTrimmingCallbacks
{
    public function __construct(
        private DropCutPlaceholder $dropCutPlaceholder,
    ) {}

    public function addHooks(): void
    {
        GuardedCallback::add(
            'wp_trim_words',
            $this->withoutCutPlaceholder(...),
            PHP_INT_MIN,
            4,
        );
    }

    /**
     * other code may apply the filter with an argument of another type
     * than `wp_trim_words()` gives it: its text stays as it is
     */
    private function withoutCutPlaceholder(
        mixed $text,
        mixed $wordCount,
        mixed $more,
        mixed $originalText,
    ): mixed {
        if (
            !is_string($text)
            || !is_int($wordCount)
            || !is_string($more)
            || !is_string($originalText)
        ) {
            return $text;
        }

        return ($this->dropCutPlaceholder)(
            $text,
            $wordCount,
            $more,
            $originalText,
        );
    }
}
