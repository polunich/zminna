<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Domain\Replacer;

use Polunich\Zminna\Replacement\Domain\Finding\KeptReason;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Replacement\Domain\TextSink;
use Polunich\Zminna\Tag\Domain\Scanner\TagKind;
use Polunich\Zminna\Tag\Domain\Scanner\Tokens;

/**
 * the tags of a text of a kind, each by its index among the tokens:
 * the matching tag at the other end of its fallback,
 * and why it stays as written, where it does
 *
 * @internal
 */
final readonly class TextTags
{
    /**
     * the index of the opening and of the closing tag of each pair,
     * in the order of the opening tags
     *
     * @var list<array{int, int}>
     */
    public array $pairs;

    /**
     * the index of the matching tag, by the index of a tag
     *
     * @var array<int, int>
     */
    private array $matchingTagIndices;

    /**
     * @param array<int, TextSink> $sinks the text sinks of the tags, by index
     */
    public function __construct(
        private TextKind $textKind,
        string $text,
        public Tokens $tokens,
        private array $sinks,
    ) {
        $this->pairs = Fallbacks::pairs(
            $text,
            $tokens->ends,
            array_intersect_key($tokens->kinds, $sinks),
            $sinks,
        );
        $matchingTagIndices = [];

        foreach ($this->pairs as [$openingTagIndex, $closingTagIndex]) {
            $matchingTagIndices[$openingTagIndex] = $closingTagIndex;
            $matchingTagIndices[$closingTagIndex] = $openingTagIndex;
        }

        $this->matchingTagIndices = $matchingTagIndices;
    }

    /**
     * the index of the closing tag of an opening tag,
     * or of the opening tag of a closing tag,
     * or null for a tag without a matching one
     */
    public function matchingTagIndex(int $tagIndex): ?int
    {
        return $this->matchingTagIndices[$tagIndex] ?? null;
    }

    /**
     * why the page shows the tag as written, or null where it is replaced
     */
    public function keptReason(int $tagIndex): ?KeptReason
    {
        if ($this->textKind === TextKind::Verbatim) {
            return KeptReason::Verbatim;
        }

        if (!isset($this->sinks[$tagIndex])) {
            return KeptReason::NoTextSink;
        }

        if (
            $this->tokens->kinds[$tagIndex] !== TagKind::SelfClosingTag
            && $this->matchingTagIndex($tagIndex) === null
        ) {
            return KeptReason::NoMatchingTag;
        }

        return null;
    }
}
