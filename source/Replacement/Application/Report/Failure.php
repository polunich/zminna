<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\Report;

use Polunich\Zminna\Shared\Application\Report\Failure as SharedFailure;

/**
 * a failure of what the replacement of tags relies on
 *
 * @internal
 */
enum Failure implements SharedFailure
{
    /**
     * the tag processor of WordPress does not tell where its tokens stand,
     * so that no tag of HTML shows a value and its placeholders stay;
     * no arguments
     */
    case TagProcessorGaveNoBounds;

    /**
     * a text that a reader sees holds a placeholder that is cut,
     * that has its letters in another case,
     * or that the keys of the site did not sign; no arguments
     */
    case TextHeldUnreadablePlaceholder;

    /**
     * the engine of regular expressions of PHP gave up a search of a text,
     * so that no tag of the text shows a value and its placeholders stay;
     * the message of the engine
     */
    case RegularExpressionFailed;

    /**
     * a text holds copies of the placeholders of its tags whose values
     * would make it too long, so that some of them show nothing;
     * no arguments
     */
    case TextHeldTooManyCopies;

    public function allowsValues(): bool
    {
        return false;
    }
}
