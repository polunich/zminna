<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\Replacer;

use Polunich\Zminna\Placeholder\Application\Placeholders;
use Polunich\Zminna\Placeholder\Domain\Occurrences;
use Polunich\Zminna\Placeholder\Domain\SiteTag;
use Polunich\Zminna\Replacement\Application\Report\Failure;
use Polunich\Zminna\Replacement\Application\Report\FailureReports;
use Polunich\Zminna\Replacement\Application\Report\Notification;
use Polunich\Zminna\Replacement\Application\TextSink\TextSinks;
use Polunich\Zminna\Replacement\Domain\Replacer\ReplacedText;
use Polunich\Zminna\Replacement\Domain\Replacer\SetAsideText;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Replacement\Domain\TextSink;
use Polunich\Zminna\Shared\Domain\PcreException;
use Polunich\Zminna\Source\Domain\Lookup\Result;

/**
 * replaces the placeholders of a text with the values of their tags
 * or with the tags. a text that would take a value before the end of `init`,
 * when no source may be read, takes its tags back,
 * which goes to the notification
 *
 * @internal
 */
final readonly class PlaceholderReplacer
{
    public function __construct(
        private Placeholders $placeholders,
        private TextSinks $textSinks,
        private TagResolver $tagResolver,
        private FailureReports $failureReports,
        private WrittenCharacterReferences $writtenCharacterReferences,
    ) {}

    /**
     * the text with each placeholder that it holds replaced:
     * in a text sink with the value of its tag, encoded for the sink,
     * anywhere else with nothing, but for a string that nobody can read,
     * which stays there. where nothing tells the text sinks,
     * as in HTML that cannot be read, the text stays as it is
     */
    public function replaceWithValues(
        string $text,
        TextKind $textKind,
        Notification $notification,
    ): string {
        $occurrences = $this->placeholders->in($text);

        if ($occurrences->placeholders === []) {
            return $text;
        }

        return $this->replaced([$this->setAsideText(
            $text,
            $textKind,
            $occurrences,
            $this->sinks($text, $textKind, $occurrences),
        )], $notification)[0];
    }

    /**
     * the plain texts with the values in one that a reader sees as text
     * and with nothing in any other, such as an address
     *
     * @param list<array{0: string, 1: bool}> $texts each with whether
     *        a reader sees it as text
     *
     * @return list<string>
     */
    public function replaceWithValuesInTexts(
        array $texts,
        Notification $notification,
    ): array {
        $setAsideTexts = [];

        foreach ($texts as [$text, $isShown]) {
            $textKind = TextKind::PlainText;
            $occurrences = $this->placeholders->in($text);
            $setAsideTexts[] = $this->setAsideText(
                $text,
                $textKind,
                $occurrences,
                $isShown ? $this->sinks($text, $textKind, $occurrences) : [],
            );
        }

        return $this->replaced($setAsideTexts, $notification);
    }

    /**
     * the HTML with no value in place of any placeholder;
     * a fallback stays where the value of its tag does not hide it
     */
    public function replaceWithNothing(
        string $html,
        Notification $notification,
    ): string {
        return $this->replaced([$this->setAsideText(
            $html,
            TextKind::Html,
            $this->placeholders->in($html),
            [],
        )], $notification)[0];
    }

    /**
     * the text with the tag of each placeholder in its place,
     * and with nothing in place of one that tells none;
     * a string that nobody can read stays where no reader sees it.
     * where nothing tells the text sinks,
     * every placeholder that tells no tag stays
     */
    public function replaceWithTags(string $text, TextKind $textKind): string
    {
        $occurrences = $this->placeholders->in($text);

        return $this->withTagsBack($this->setAsideText(
            $text,
            $textKind,
            $occurrences,
            // a tag takes its place wherever it stands
            $occurrences->tellTags()
                ? []
                : $this->sinks($text, $textKind, $occurrences),
        ));
    }

    /**
     * the text as `replaceWithValues()` gives it,
     * but with the strings that nobody can read as they are:
     * in a text that is kept one may be the author's own
     */
    public function replaceReadableWithValues(
        string $text,
        TextKind $textKind,
        Notification $notification,
    ): string {
        $occurrences = $this->placeholders->in($text)->readable();

        return $this->replaced([$this->setAsideText(
            $text,
            $textKind,
            $occurrences,
            $this->sinks($text, $textKind, $occurrences),
        )], $notification)[0];
    }

    /**
     * the text of any kind as `replaceWithTags()` gives it,
     * but with the strings that nobody can read as they are
     */
    public function replaceReadableWithTags(string $text): string
    {
        // without a text sink no reader sees a string,
        // so that each one that nobody can read stays
        return $this->setAsideText(
            $text,
            TextKind::Verbatim,
            $this->placeholders->in($text),
            [],
        )->withTags()->text;
    }

    /**
     * the texts with what takes the place of their placeholders,
     * or with the tags as written where no source may be read yet
     *
     * @param list<SetAsideText> $texts
     *
     * @return list<string>
     */
    private function replaced(array $texts, Notification $notification): array
    {
        $results = $this->tagResolver->results(self::fallbackTags($texts));

        if ($results !== null) {
            $hidingTags = array_filter(
                $results,
                TagResolver::hidesFallback(...),
            );
            $texts = array_map(
                static fn(SetAsideText $text): SetAsideText
                    => $text->withoutHiddenFallbacks($hidingTags),
                $texts,
            );
            $shownResults = $this->tagResolver
                ->results(array_diff_key(self::shownTags($texts), $results));
            $results = $shownResults === null
                ? null
                : $results + $shownResults;
        }

        if ($results === null) {
            $notification->addEarlyRead();

            return array_map($this->withTagsBack(...), $texts);
        }

        return $this->withResults($texts, $results);
    }

    /**
     * the texts, whose hidden fallbacks are gone,
     * with the values of the results
     *
     * @param list<SetAsideText> $texts
     * @param array<string, Result> $results by the placeholders of the tags
     *        that decide a fallback or that a reader sees
     *
     * @return list<string>
     */
    private function withResults(array $texts, array $results): array
    {
        $shownTags = self::shownTags($texts);
        $announced = [];

        foreach (
            self::fallbackTags($texts) + $shownTags as $placeholder => $siteTag
        ) {
            $announced[] = [$siteTag, $results[$placeholder]];
        }

        $this->tagResolver->announceUnresolved($announced);
        $insertions = array_map(
            $this->tagResolver->prepareInsertion(...),
            array_intersect_key($results, $shownTags),
        );
        $replaced = [];

        foreach ($texts as $text) {
            $limitedText = $text->withLimitedCopies($insertions);

            if ($limitedText !== $text) {
                $this->failureReports
                    ->reportOnce(__METHOD__, Failure::TextHeldTooManyCopies);
            }

            $replaced[] = $this->finished(
                $limitedText,
                static fn(SetAsideText $text): ReplacedText
                    => $text->withInsertions($insertions),
            );
        }

        return $replaced;
    }

    private function withTagsBack(SetAsideText $text): string
    {
        return $this->finished(
            $text,
            static fn(SetAsideText $text): ReplacedText => $text->withTags(),
        );
    }

    /**
     * what the function makes of the text. where the engine of regular
     * expressions gives up, nothing tells what the text makes
     * of what takes the place of a placeholder:
     * the function then gets the text with its text sinks unknown,
     * in which a placeholder stays or gives way to its tag.
     * the failure is reported
     *
     * @param \Closure(SetAsideText): ReplacedText $made
     */
    private function finished(SetAsideText $text, \Closure $made): string
    {
        try {
            $replaced = $made($text);
        } catch (PcreException $exception) {
            $this->failureReports->reportOnce(
                __METHOD__,
                Failure::RegularExpressionFailed,
                $exception->getMessage(),
            );

            $replaced = $made($text->withUnknownSinks());
        }

        $this->writtenCharacterReferences->add($replaced->characterReferences);

        return $replaced->text;
    }

    /**
     * the text with its placeholders;
     * a string that nobody can read is reported where a reader sees it
     *
     * @param array<int, TextSink>|null $sinks by the index
     *        of the placeholder, or null where nothing tells them
     */
    private function setAsideText(
        string $text,
        TextKind $textKind,
        Occurrences $occurrences,
        ?array $sinks,
    ): SetAsideText {
        foreach (array_keys($sinks ?? []) as $i) {
            if (!$occurrences->placeholders[$i]->isReadable()) {
                $this->failureReports->reportOnce(
                    __METHOD__,
                    Failure::TextHeldUnreadablePlaceholder,
                );

                break;
            }
        }

        return new SetAsideText($text, $textKind, $occurrences, $sinks);
    }

    /**
     * the text sinks of the placeholders, by their indexes,
     * or null where nothing tells them
     *
     * @return array<int, TextSink>|null
     */
    private function sinks(
        string $text,
        TextKind $textKind,
        Occurrences $occurrences,
    ): ?array {
        return $this->textSinks->of(
            $textKind,
            $text,
            $occurrences->starts,
            $occurrences->ends,
        );
    }

    /**
     * @param list<SetAsideText> $texts
     *
     * @return array<string, SiteTag>
     */
    private static function fallbackTags(array $texts): array
    {
        return array_merge(...array_map(
            static fn(SetAsideText $text): array => $text->fallbackTags(),
            $texts,
        ));
    }

    /**
     * @param list<SetAsideText> $texts
     *
     * @return array<string, SiteTag>
     */
    private static function shownTags(array $texts): array
    {
        return array_merge(...array_map(
            static fn(SetAsideText $text): array => $text->shownTags(),
            $texts,
        ));
    }
}
