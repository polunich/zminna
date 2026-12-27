<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Domain\Replacer;

use Polunich\Zminna\Replacement\Domain\TextSink;
use Polunich\Zminna\Replacement\Domain\TextSinkKind;

/**
 * what takes the place of a tag in a text,
 * encoded for each kind of text sink
 *
 * @internal
 */
final readonly class Insertion
{
    /**
     * @param string $plainText for a plain text
     * @param string $html for HTML
     * @param string $blockJson for a string of the JSON
     *        in the delimiter of a block of HTML
     * @param string $contextJson for a string of the JSON
     *        of a context of the Interactivity API,
     *        which an attribute of HTML holds
     */
    public function __construct(
        private string $plainText,
        private string $html,
        private string $blockJson,
        private string $contextJson,
    ) {}

    /**
     * the insertion of a tag without a value
     */
    public static function nothing(): self
    {
        return new self('', '', '', '');
    }

    public function in(TextSink $sink): string
    {
        return match ($sink->kind) {
            TextSinkKind::PlainText => $this->plainText,
            TextSinkKind::BlockDelimiter => $this->blockJson,
            TextSinkKind::InteractivityContext => $this->contextJson,
            TextSinkKind::Text,
            TextSinkKind::Comment,
            TextSinkKind::BogusComment,
            TextSinkKind::Attribute => $this->html,
        };
    }
}
