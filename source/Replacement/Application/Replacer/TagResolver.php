<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\Replacer;

use Polunich\Zminna\Locale\Application\TranslationPlugin\ShownValues;
use Polunich\Zminna\Placeholder\Domain\SiteTag;
use Polunich\Zminna\Replacement\Application\Hooks;
use Polunich\Zminna\Replacement\Domain\Replacer\Insertion;
use Polunich\Zminna\Shared\Application\RecursionGuard;
use Polunich\Zminna\Shared\Application\Sites;
use Polunich\Zminna\Source\Application\Reading\Reader;
use Polunich\Zminna\Source\Domain\Lookup\Reason;
use Polunich\Zminna\Source\Domain\Lookup\Result;
use Polunich\Zminna\Tag\Domain\Tag;

/**
 * resolves tags to what takes their place in a text:
 * reads each on its site, encodes its value for each kind of text sink,
 * records in `ShownValues` a value that holds nothing to translate,
 * and fires `zminna_tag_unresolved` for each tag without a value
 *
 * @internal
 */
final readonly class TagResolver
{
    private RecursionGuard $announcements;

    public function __construct(
        private Reader $reader,
        private Sites $sites,
        private Hooks $hooks,
        private HtmlEscaper $htmlEscaper,
        private ShownValues $shownValues,
    ) {
        $this->announcements = new RecursionGuard();
    }

    /**
     * the result of each tag, all tags of a site read at once,
     * or null before the end of `init`, when no source may be read.
     * a tag of a site that is gone has no value,
     * as nothing there has the ID that it names
     *
     * @template K of array-key
     *
     * @param array<K, SiteTag> $siteTags
     *
     * @return array<K, Result>|null
     */
    public function results(array $siteTags): ?array
    {
        $tagsBySite = [];

        foreach ($siteTags as $key => $siteTag) {
            $tagsBySite[$siteTag->siteId][$key] = $siteTag->tag;
        }

        $results = [];

        foreach ($tagsBySite as $siteId => $tags) {
            $siteResults = $this->siteResults($siteId, array_values($tags));

            if ($siteResults === null) {
                return null;
            }

            foreach (array_keys($tags) as $i => $key) {
                $results[$key] = $siteResults[$i];
            }
        }

        return $results;
    }

    /**
     * whether a tag of the result shows its value and not its fallback:
     * one whose value is not empty
     */
    public static function hidesFallback(Result $result): bool
    {
        return $result->reason() === null && $result->value() !== '';
    }

    /**
     * the value of the result, or nothing for a result without one.
     * a value that holds nothing to translate is recorded as it is
     * and as HTML holds it, since the response may show either form
     */
    public function prepareInsertion(Result $result): Insertion
    {
        if ($result->reason() !== null) {
            return Insertion::nothing();
        }

        $value = (string) $result->value();
        $html = $this->htmlEscaper->escaped($value);

        if (self::staysUntranslated($result)) {
            $this->shownValues->add($value, $html);
        }

        return new Insertion(
            $value,
            $html,
            $this->htmlEscaper->escapedInBlockDelimiter($value),
            $this->htmlEscaper->escapedInInteractivityContext($value),
        );
    }

    /**
     * whether the value holds nothing to translate:
     * it is in the locale of the page already, or has no letter,
     * as a stored number that changes within a sentence
     */
    private static function staysUntranslated(Result $result): bool
    {
        return $result->isLocalized()
            || preg_match('/\p{L}/u', (string) $result->value()) !== 1;
    }

    /**
     * fires `zminna_tag_unresolved` once for each different tag of a site
     * whose result has no value,
     * but not for the same tag in a text that a listener of the action shows,
     * such as the title of the post that it logs.
     * tags that differ in their whitespace, in the order of their arguments
     * or in what follows them are the same one
     *
     * @param list<array{SiteTag, Result}> $entries
     */
    public function announceUnresolved(array $entries): void
    {
        $unresolved = [];

        foreach ($entries as [$siteTag, $result]) {
            $reason = $result->reason();

            if ($reason !== null) {
                $unresolved[self::key($siteTag)] ??= [$siteTag, $reason];
            }
        }

        foreach ($unresolved as $key => [$siteTag, $reason]) {
            $this->announcements->call(
                $key,
                fn() => $this->announce($siteTag, $reason),
                static fn() => null,
            );
        }
    }

    /**
     * the result of each tag as the site reads it,
     * or null before the end of `init`
     *
     * @param list<Tag> $tags
     *
     * @return list<Result>|null
     */
    private function siteResults(int $siteId, array $tags): ?array
    {
        if (!$this->sites->has($siteId)) {
            return array_fill(
                0,
                count($tags),
                Result::withoutValue(Reason::ObjectNotFound),
            );
        }

        return $this->sites->within(
            $siteId,
            fn(): ?array => $this->reader->results($tags),
        );
    }

    /**
     * fires the action on the site of the tag, where a listener finds
     * what the tag names, or on the current one where that site is gone
     */
    private function announce(SiteTag $siteTag, Reason $reason): void
    {
        $this->sites->within(
            $this->sites->has($siteTag->siteId)
                ? $siteTag->siteId
                : $this->sites->currentId(),
            fn() => $this->hooks->announceUnresolved($siteTag->tag, $reason),
        );
    }

    /**
     * the same text for each tag that reads and formats the same value:
     * a tag holds its arguments and those of its formatter sorted by name
     */
    private static function key(SiteTag $siteTag): string
    {
        $tag = $siteTag->tag;

        return json_encode([
            $siteTag->siteId,
            $tag->source(),
            $tag->arguments(),
            $tag->format(),
            $tag->formatArguments(),
        ], JSON_THROW_ON_ERROR);
    }
}
