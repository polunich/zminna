<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Infrastructure;

use Polunich\Zminna\Replacement\Application\Report\Failure;
use Polunich\Zminna\Replacement\Application\Report\FailureReports;
use Polunich\Zminna\Replacement\Domain\Replacer\SetAsideText;
use Polunich\Zminna\Shared\Application\Report\Failure as SharedFailure;
use Polunich\Zminna\Shared\Infrastructure\Report\WordPressFailureReports as SharedWordPressFailureReports;

/**
 * words the failures of what the replacement of tags relies on
 *
 * @internal
 *
 * @extends SharedWordPressFailureReports<Failure>
 */
final class WordPressFailureReports extends SharedWordPressFailureReports implements FailureReports
{
    protected function message(
        SharedFailure $failure,
        array $arguments,
    ): string {
        return match ($failure) {
            Failure::TagProcessorGaveNoBounds => __(
                'the tag processor of WordPress does not tell where its tokens stand, so no tag in HTML shows a value and its placeholders stay in it. update zminna to a version that supports this version of WordPress.',
                'zminna',
            ),
            Failure::TextHeldUnreadablePlaceholder => __(
                'a text holds a placeholder that is cut, has its letters in another case or is not signed with the keys of this site, so nothing shows in its place. cut a text by words, as wp_trim_words() does, change the case of its letters after zminna()->replacePlaceholders() puts the values into it, and empty the caches of rendered texts after the keys in wp-config.php change.',
                'zminna',
            ),
            Failure::RegularExpressionFailed => vsprintf(
                /* translators: %s: a message of PHP, such as "Backtrack limit exhausted" */
                __(
                    'PHP gave up a search of a text by a regular expression (%s), so no tag of that text shows a value and its placeholders stay in it. raise the limit that the message names in the configuration of PHP, pcre.backtrack_limit or pcre.recursion_limit, or turn pcre.jit off where it names the stack of the JIT.',
                    'zminna',
                ),
                $arguments,
            ),
            Failure::TextHeldTooManyCopies => sprintf(
                /* translators: %s: a number of bytes, such as 1,000,000 */
                __(
                    'a text repeats placeholders of tags with long values, and the repeated values would add more than %s bytes to it, so some of them show nothing. look for a text that a visitor or a source gives with copies of a placeholder.',
                    'zminna',
                ),
                esc_html(number_format_i18n(SetAsideText::MAX_COPIES_LENGTH)),
            ),
        };
    }
}
