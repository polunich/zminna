<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\Trimming;

use Polunich\Zminna\Placeholder\Application\Placeholders;

/**
 * drops what is left of a placeholder that a trim of WordPress cut,
 * so that its tag shows nothing, like one that the trim dropped whole
 *
 * @internal
 */
final readonly class DropCutPlaceholder
{
    public function __construct(
        private Placeholders $placeholders,
        private WordTrimming $wordTrimming,
    ) {}

    /**
     * the text that WordPress trimmed to the number of characters,
     * without what is left of a placeholder that the trim cut.
     * a trim by words keeps or drops a placeholder whole,
     * since it holds no space.
     * a trimmed text that is not what the trim keeps of the original one
     * with `$more` after it comes from other code, and stays as it is
     *
     * @param string $more what the trim appends to a text that it cuts
     */
    public function __invoke(
        string $trimmedText,
        int $characterCount,
        string $more,
        string $originalText,
    ): string {
        if (
            !$this->wordTrimming->countsCharacters()
            || !$this->placeholders->mayBeIn($originalText)
        ) {
            return $trimmedText;
        }

        $cutText = $this->wordTrimming->cutText($originalText, $characterCount);

        if ($cutText === null || $trimmedText !== $cutText->kept . $more) {
            return $trimmedText;
        }

        $start = $this->cutPlaceholderStart($cutText);

        return $start === null
            ? $trimmedText
            : substr($cutText->kept, 0, $start) . $more;
    }

    /**
     * the offset of the placeholder that the cut parts, or null without one:
     * only both parts of the text together hold such a placeholder whole
     */
    private function cutPlaceholderStart(CutText $cutText): ?int
    {
        $cut = strlen($cutText->kept);
        $occurrences = $this->placeholders
            ->in($cutText->kept . $cutText->dropped);

        foreach ($occurrences->starts as $i => $start) {
            if ($start < $cut && $occurrences->ends[$i] > $cut) {
                return $start;
            }
        }

        return null;
    }
}
