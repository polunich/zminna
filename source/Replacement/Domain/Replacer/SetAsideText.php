<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Domain\Replacer;

use Polunich\Zminna\Placeholder\Domain\Meaning;
use Polunich\Zminna\Placeholder\Domain\MeaningKind;
use Polunich\Zminna\Placeholder\Domain\Occurrences;
use Polunich\Zminna\Placeholder\Domain\Placeholder;
use Polunich\Zminna\Placeholder\Domain\SiteTag;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Replacement\Domain\TextSink;
use Polunich\Zminna\Shared\Domain\PcreException;
use Polunich\Zminna\Tag\Domain\Scanner\TagKind;

/**
 * a text whose tags stand as placeholders
 *
 * @internal
 */
final readonly class SetAsideText
{
    /**
     * how many bytes the repeats of its values may add to a text:
     * a short text of copies of one placeholder with a long value,
     * which a visitor may write as well, would fill the memory.
     * as many as libxml2 always lets the entities of a document add
     */
    public const MAX_COPIES_LENGTH = 1_000_000;

    /**
     * the index of the placeholder that ends each fallback,
     * by the index of the one that starts it
     *
     * @var array<int, int>
     */
    private array $fallbackEnds;

    /**
     * @param array<int, TextSink>|null $sinks the text sink
     *        of each placeholder that stands in one, by its index,
     *        or null where nothing tells them: no tag of the text is then read,
     *        and a placeholder stays or gives way to its tag,
     *        since nothing tells what the text around one makes without it
     */
    public function __construct(
        private string $text,
        private TextKind $textKind,
        private Occurrences $occurrences,
        private ?array $sinks,
    ) {
        $fallbacks = $sinks === null
            ? []
            : self::fallbacks($text, $occurrences, $sinks);
        $this->fallbackEnds = array_column($fallbacks, 1, 0);
    }

    /**
     * the tags whose fallbacks start and end in the text,
     * by their placeholders:
     * whether they have values decides what the text shows
     *
     * @return array<string, SiteTag>
     */
    public function fallbackTags(): array
    {
        return self::tags(array_intersect_key(
            $this->occurrences->placeholders,
            $this->fallbackEnds,
        ));
    }

    /**
     * the text in which the placeholder of a tag takes the place
     * of the fallback after it as well, with every placeholder in it,
     * for each of the tags
     *
     * @param array<string, mixed> $hidingTags by their placeholders,
     *        those of `fallbackTags()` whose values hide their fallbacks
     */
    public function withoutHiddenFallbacks(array $hidingTags): self
    {
        if ($this->fallbackEnds === []) {
            return $this;
        }

        $starts = [];
        $ends = [];
        $placeholders = [];
        $sinks = [];
        $hiddenUntil = 0;

        foreach ($this->occurrences->placeholders as $i => $placeholder) {
            $start = $this->occurrences->starts[$i];

            if ($start < $hiddenUntil) {
                continue;
            }

            $end = $this->occurrences->ends[$i];
            $fallbackEnd = $this->fallbackEnds[$i] ?? null;
            $siteTag = $placeholder->meaning->siteTag;

            if (
                $siteTag !== null
                && $fallbackEnd !== null
                && isset($hidingTags[$placeholder->text])
            ) {
                $end = $this->occurrences->ends[$fallbackEnd];
                $hiddenUntil = $end;
                $placeholder = new Placeholder(
                    $placeholder->text,
                    Meaning::value($siteTag),
                );
            }

            if (isset($this->sinks[$i])) {
                $sinks[count($starts)] = $this->sinks[$i];
            }

            $starts[] = $start;
            $ends[] = $end;
            $placeholders[] = $placeholder;
        }

        return new self(
            $this->text,
            $this->textKind,
            new Occurrences($starts, $ends, $placeholders),
            $sinks,
        );
    }

    /**
     * the tags whose values a reader sees in the text,
     * by their placeholders: those that stand in a text sink
     *
     * @return array<string, SiteTag>
     */
    public function shownTags(): array
    {
        return self::tags(array_filter(
            $this->occurrences->placeholders,
            $this->isShown(...),
            ARRAY_FILTER_USE_BOTH,
        ));
    }

    /**
     * the text without the copies of its values
     * that go beyond `MAX_COPIES_LENGTH` together:
     * the placeholder of each stands for nothing.
     * the same text where the copies stay within it
     *
     * @param array<string, Insertion> $insertions the values
     *        of `shownTags()`, by their placeholders
     */
    public function withLimitedCopies(array $insertions): self
    {
        $placeholders = [];
        $held = [];
        $copiesLength = 0;
        $sinks = $this->sinks ?? [];

        foreach ($this->occurrences->placeholders as $i => $placeholder) {
            if ($this->isShown($placeholder, $i)) {
                $text = $placeholder->text;

                if (isset($held[$text])) {
                    $copiesLength += strlen($insertions[$text]->in($sinks[$i]));

                    if ($copiesLength > self::MAX_COPIES_LENGTH) {
                        $placeholder
                            = new Placeholder($text, Meaning::nothing());
                    }
                }

                $held[$text] = true;
            }

            $placeholders[] = $placeholder;
        }

        if ($copiesLength <= self::MAX_COPIES_LENGTH) {
            return $this;
        }

        return new self(
            $this->text,
            $this->textKind,
            new Occurrences(
                $this->occurrences->starts,
                $this->occurrences->ends,
                $placeholders,
            ),
            $this->sinks,
        );
    }

    /**
     * the text as where nothing tells the text sinks of its placeholders
     */
    public function withUnknownSinks(): self
    {
        return new self(
            $this->text,
            $this->textKind,
            $this->occurrences,
            null,
        );
    }

    /**
     * the text with the value of each tag in place of its placeholder,
     * encoded for the text sink where it stands,
     * and with nothing in place of any other;
     * a string that nobody can read stays where no reader sees it.
     * what is put in is not searched again,
     * and in HTML it makes nothing but text of the text around it.
     * where nothing tells the text sinks, the text stays as it is
     *
     * @param array<string, Insertion> $insertions the values
     *        of `shownTags()`, by their placeholders
     *
     * @throws PcreException where the engine of regular expressions
     *         gives up the search of the HTML
     */
    public function withInsertions(array $insertions): ReplacedText
    {
        if ($this->sinks === null) {
            return new ReplacedText($this->text);
        }

        return $this->replaced(
            static fn(Placeholder $placeholder, ?TextSink $sink): ?string
                => self::valueText($placeholder, $sink, $insertions),
            $this->sinks,
        );
    }

    /**
     * the text with each tag in place of its placeholder,
     * the same in HTML, in JSON and in a plain text,
     * and with nothing in place of a placeholder that tells no tag;
     * a string that nobody can read stays where no reader sees it.
     * where nothing tells the text sinks,
     * every placeholder that tells no tag stays
     *
     * @throws PcreException where the engine of regular expressions
     *         gives up the search of the HTML
     */
    public function withTags(): ReplacedText
    {
        return $this->replaced(
            $this->tagText(...),
            // the author of the text wrote the tag there,
            // so that it is no insertion,
            // whatever it makes with the text around it
            array_filter(
                $this->sinks ?? [],
                fn(int $i): bool
                    => !$this->occurrences->placeholders[$i]->tellsTag(),
                ARRAY_FILTER_USE_KEY,
            ),
        );
    }

    /**
     * what takes the place of the placeholder with the values,
     * or null where it stays
     *
     * @param array<string, Insertion> $insertions
     */
    private static function valueText(
        Placeholder $placeholder,
        ?TextSink $sink,
        array $insertions,
    ): ?string {
        if ($sink === null) {
            return $placeholder->isReadable() ? '' : null;
        }

        if ($placeholder->meaning->kind !== MeaningKind::Value) {
            return '';
        }

        return $insertions[$placeholder->text]->in($sink);
    }

    /**
     * what takes the place of the placeholder with the tags back,
     * or null where it stays
     */
    private function tagText(Placeholder $placeholder, ?TextSink $sink): ?string
    {
        if ($placeholder->tellsTag()) {
            return $placeholder->meaning->tagText();
        }

        if (
            $this->sinks === null
            || ($sink === null && !$placeholder->isReadable())
        ) {
            return null;
        }

        return '';
    }

    /**
     * whether a reader sees the value of the placeholder of the index
     */
    private function isShown(Placeholder $placeholder, int $i): bool
    {
        return isset($this->sinks[$i])
            && $placeholder->meaning->kind === MeaningKind::Value;
    }

    /**
     * @param \Closure(Placeholder, TextSink|null): (string|null) $replacement
     *        what takes the place of a placeholder in the text sink
     *        that it stands in, if any, or null where it stays
     * @param array<int, TextSink> $insertionSinks those of the placeholders
     *        in whose places stands what the text did not hold
     *
     * @throws PcreException
     */
    private function replaced(
        \Closure $replacement,
        array $insertionSinks,
    ): ReplacedText {
        $insertedText = new InsertedText();
        $copied = 0;

        foreach ($this->occurrences->placeholders as $i => $placeholder) {
            $replaced = $replacement($placeholder, $this->sinks[$i] ?? null);

            if ($replaced === null) {
                continue;
            }

            $start = $this->occurrences->starts[$i];
            $end = $this->occurrences->ends[$i];
            $insertedText->add(substr($this->text, $copied, $start - $copied));
            $copied = $end;
            $sink = $insertionSinks[$i] ?? null;

            if ($sink !== null && $this->textKind === TextKind::Html) {
                $insertedText->insert(
                    $replaced,
                    $sink,
                    substr($this->text, $start, $end - $start),
                );
            } else {
                $insertedText->add($replaced);
            }
        }

        $insertedText->add(substr($this->text, $copied));

        return $insertedText->escapedText();
    }

    /**
     * the index of the placeholder that starts each fallback
     * and of the one that ends it
     *
     * @param array<int, TextSink> $sinks
     *
     * @return list<array{int, int}>
     */
    private static function fallbacks(
        string $text,
        Occurrences $occurrences,
        array $sinks,
    ): array {
        $kinds = [];

        foreach ($occurrences->placeholders as $i => $placeholder) {
            $kind = match ($placeholder->meaning->kind) {
                MeaningKind::FallbackStart => TagKind::OpeningTag,
                MeaningKind::FallbackEnd => TagKind::ClosingTag,
                default => null,
            };

            if ($kind !== null) {
                $kinds[$i] = $kind;
            }
        }

        if ($kinds === []) {
            return [];
        }

        return Fallbacks::pairs(
            $text,
            $occurrences->ends,
            $kinds,
            array_intersect_key($sinks, $kinds),
        );
    }

    /**
     * @param array<int, Placeholder> $placeholders
     *
     * @return array<string, SiteTag> by the texts of the placeholders
     */
    private static function tags(array $placeholders): array
    {
        $tags = [];

        foreach ($placeholders as $placeholder) {
            $siteTag = $placeholder->meaning->siteTag;

            if ($siteTag !== null) {
                $tags[$placeholder->text] = $siteTag;
            }
        }

        return $tags;
    }
}
