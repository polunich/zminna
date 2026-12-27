<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\Replacer;

use Polunich\Zminna\Placeholder\Application\Placeholders;
use Polunich\Zminna\Placeholder\Domain\Meaning;
use Polunich\Zminna\Placeholder\Domain\SiteTag;
use Polunich\Zminna\Replacement\Application\Finding\TagFinder;
use Polunich\Zminna\Replacement\Domain\Replacer\TextTags;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Source\Domain\Lookup\Result;
use Polunich\Zminna\Tag\Domain\Scanner\Tokens;

/**
 * puts placeholders in place of the tags of a text of a site.
 * the text keeps its length,
 * unless a placeholder takes more than its tag has.
 * a tag that a page shows as written stays (`TextTags::keptReason()`)
 *
 * @internal
 */
final readonly class TagReplacer
{
    public function __construct(
        private TagFinder $tagFinder,
        private TagResolver $tagResolver,
        private Placeholders $placeholders,
    ) {}

    /**
     * the text with its fallbacks decided:
     * the tags that a fallback follows are read here,
     * so that the code that gets the text next works on what a page shows,
     * and those without a value are announced as unresolved.
     * before the end of `init`, when no source may be read,
     * the fallbacks stay undecided for whoever finishes the text
     */
    public function replaceWithPlaceholders(
        string $text,
        TextKind $textKind,
        int $siteId,
    ): string {
        $textTags = $this->tagFinder->tags($text, $textKind);
        $siteTags = self::siteTags($textTags, $siteId);
        $results = $this->tagResolver->results(array_intersect_key(
            $siteTags,
            array_column($textTags->pairs, 1, 0),
        ));

        if ($results === null) {
            return $this->withUndecidedFallbacks($text, $textTags, $siteTags);
        }

        return $this->withDecidedFallbacks(
            $text,
            $textTags,
            $siteTags,
            $results,
        );
    }

    /**
     * whether a page replaces a tag of the text
     */
    public function replacesATag(string $text, TextKind $textKind): bool
    {
        $textTags = $this->tagFinder->tags($text, $textKind);

        foreach (array_keys($textTags->tokens->tags) as $i) {
            if ($textTags->keptReason($i) === null) {
                return true;
            }
        }

        return false;
    }

    /**
     * the text with a placeholder in place of each tag
     * and with each fallback as it is,
     * so that whoever finishes the text may give the tags back
     * as well as the value or the fallback
     */
    public function replaceWithUndecidedPlaceholders(
        string $text,
        TextKind $textKind,
        int $siteId,
    ): string {
        $textTags = $this->tagFinder->tags($text, $textKind);

        return $this->withUndecidedFallbacks(
            $text,
            $textTags,
            self::siteTags($textTags, $siteId),
        );
    }

    /**
     * one placeholder takes the place of a tag
     * together with the fallback that its value hides;
     * where the fallback shows, one takes the place of the opening tag,
     * with the length of both tags, and nothing that of the closing tag
     *
     * @param array<int, SiteTag> $siteTags by the index of the tag
     * @param array<int, Result> $results those of the opening tags
     *        of the pairs, by the index of the tag
     */
    private function withDecidedFallbacks(
        string $text,
        TextTags $textTags,
        array $siteTags,
        array $results,
    ): string {
        $tokens = $textTags->tokens;
        $replaced = '';
        $announced = [];
        // a tag that starts before this offset stands in a hidden fallback
        $copied = 0;

        foreach ($tokens->starts as $i => $start) {
            if ($start < $copied || $textTags->keptReason($i) !== null) {
                continue;
            }

            $end = $tokens->ends[$i];
            $matchingTagIndex = $textTags->matchingTagIndex($i);
            $result = $results[$i] ?? null;

            if ($matchingTagIndex === null) {
                $placeholder = $this->placeholders
                    ->of(Meaning::value($siteTags[$i]), $end - $start);
            } elseif ($result === null) {
                $placeholder = '';
            } elseif (TagResolver::hidesFallback($result)) {
                $end = $tokens->ends[$matchingTagIndex];
                $placeholder = $this->placeholders
                    ->of(Meaning::value($siteTags[$i]), $end - $start);
            } else {
                $placeholder = $this->placeholders->of(
                    Meaning::nothing(),
                    $end - $start + $tokens->length($matchingTagIndex),
                );
                $announced[] = [$siteTags[$i], $result];
            }

            $replaced .= substr($text, $copied, $start - $copied)
                . $placeholder;
            $copied = $end;
        }

        $this->tagResolver->announceUnresolved($announced);

        return $replaced . substr($text, $copied);
    }

    /**
     * a placeholder takes the place of each tag;
     * that of an opening tag leaves the length that its closing tag needs.
     * a closing tag is shorter than any placeholder,
     * so the text gets longer unless its opening tag has room to spare
     *
     * @param array<int, SiteTag> $siteTags by the index of the tag
     */
    private function withUndecidedFallbacks(
        string $text,
        TextTags $textTags,
        array $siteTags,
    ): string {
        $tokens = $textTags->tokens;
        $replaced = '';
        $copied = 0;

        foreach ($tokens->starts as $i => $start) {
            if ($textTags->keptReason($i) !== null) {
                continue;
            }

            $siteTag = $siteTags[$i] ?? null;
            $matchingTagIndex = $textTags->matchingTagIndex($i);
            $length = $tokens->length($i);

            if ($siteTag === null) {
                $placeholder = $this->fallbackEnd($text, $tokens, $i);
            } elseif ($matchingTagIndex === null) {
                $placeholder = $this->placeholders
                    ->of(Meaning::value($siteTag), $length);
            } else {
                $placeholder = $this->placeholders->of(
                    Meaning::fallbackStart($siteTag),
                    $length + $tokens->length($matchingTagIndex)
                        - strlen(
                            $this->fallbackEnd($text, $tokens, $matchingTagIndex),
                        ),
                );
            }

            $replaced .= substr($text, $copied, $start - $copied)
                . $placeholder;
            $copied = $start + $length;
        }

        return $replaced . substr($text, $copied);
    }

    /**
     * the placeholder of the closing tag of the index
     */
    private function fallbackEnd(string $text, Tokens $tokens, int $i): string
    {
        return $this->placeholders->of(Meaning::fallbackEnd(
            substr($text, $tokens->starts[$i], $tokens->length($i)),
        ));
    }

    /**
     * the self-closing and the opening tags of the text,
     * by their indexes, as tags of the site
     *
     * @return array<int, SiteTag>
     */
    private static function siteTags(TextTags $textTags, int $siteId): array
    {
        $siteTags = [];

        foreach ($textTags->tokens->tags as $i => $tag) {
            if ($tag !== null) {
                $siteTags[$i] = new SiteTag($tag, $siteId);
            }
        }

        return $siteTags;
    }
}
