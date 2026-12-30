<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\Reading;

use Polunich\Zminna\Locale\Application\DeterminePageLocale;
use Polunich\Zminna\Locale\Application\TranslationPlugin\Plugins;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\PageLocale;
use Polunich\Zminna\Shared\Application\RecursionGuard;
use Polunich\Zminna\Shared\Application\RuntimeCache;
use Polunich\Zminna\Shared\Application\RuntimeCachedObject;
use Polunich\Zminna\Shared\Application\Sites;
use Polunich\Zminna\Shared\Domain\Utf8;
use Polunich\Zminna\Source\Application\Registry\IsolatedSource;
use Polunich\Zminna\Source\Application\Registry\RegisteredEntries;
use Polunich\Zminna\Source\Application\Report\Failure;
use Polunich\Zminna\Source\Application\Report\FailureReports;
use Polunich\Zminna\Source\Domain\Lookup\ArgumentSet;
use Polunich\Zminna\Source\Domain\Lookup\Context;
use Polunich\Zminna\Source\Domain\Lookup\Lookup;
use Polunich\Zminna\Source\Domain\Lookup\Reason;
use Polunich\Zminna\Source\Domain\Lookup\Result;
use Polunich\Zminna\Tag\Domain\Tag;

/**
 * reads the values of tags from their sources under the contract of a source:
 * each source once for all its argument sets,
 * with the locale and the request data it needs,
 * and each result remembered (`Memo`);
 * then formats the value of each tag for the locale
 *
 * @internal
 */
final class Reader
{
    /**
     * the keys of request data of each source,
     * or null for a source that failed to give them, asked once per request
     *
     * @var array<string, list<string>|null>
     */
    private array $requestDataKeys = [];

    /**
     * @var RuntimeCachedObject<Memo>
     */
    private readonly RuntimeCachedObject $memo;

    private readonly RecursionGuard $reads;

    private readonly QueuedTags $queuedTags;

    public function __construct(
        private readonly RegisteredEntries $registeredEntries,
        private readonly RequestData $requestData,
        private readonly FormatResult $formatResult,
        private readonly DeterminePageLocale $determinePageLocale,
        private readonly Plugins $translationPlugins,
        private readonly Sites $sites,
        private readonly FailureReports $failureReports,
        private readonly PlaceholderReplacer $placeholderReplacer,
        RuntimeCache $runtimeCache,
    ) {
        $this->reads = new RecursionGuard();
        $this->queuedTags = new QueuedTags();
        $this->memo = new RuntimeCachedObject(
            $runtimeCache,
            static fn(): Memo => new Memo(),
        );
    }

    /**
     * the result of each tag, its value formatted, in the order of the tags,
     * or null when no source may be read yet,
     * before the end of the action `init`.
     * a text that a source, a formatter or a filter renders meanwhile
     * has its values at once, and one that such code has kept
     * holds placeholders, whose values go into the answer:
     * both read their tags inside the read in progress.
     * a read of the same tags inside itself would never end:
     * its tags have no value, and it is reported once in a request.
     * a read for the current request takes the queued tags
     * of the site along (`queue()`)
     *
     * @param list<Tag> $tags
     * @param Context|null $context the context that the values are read for,
     *        or null for that of the current request:
     *        the locale of the page at this moment, and the request data
     *
     * @return list<Result>|null
     */
    public function results(array $tags, ?Context $context = null): ?array
    {
        if ($tags === []) {
            return [];
        }

        $sources = $this->registeredEntries->sources();

        if ($sources === null) {
            return null;
        }

        $count = count($tags);

        if ($context === null) {
            $tags = [
                ...$tags,
                ...$this->queuedTags->take($this->sites->currentId()),
            ];
        }

        $pageLocale = $context === null
            ? ($this->determinePageLocale)()
            : $context->pageLocale();
        $tagTexts = array_map(static fn(Tag $tag): string => $tag->text(), $tags);
        $reading = serialize([
            $tagTexts,
            $pageLocale->locale()->identifier(),
            $pageLocale->isLoadedByWordPress(),
            $context?->requestData(),
            $this->sites->currentId(),
        ]);

        $results = $this->reads->call(
            $reading,
            fn(): array => $this->formattedResults(
                $tags,
                $sources,
                $pageLocale,
                $context,
            ),
            fn(): array => $this->resultsInsideItself($tagTexts),
        );

        return array_slice($results, 0, $count);
    }

    /**
     * has the next read for the current request on this site
     * read the tags of the objects as well, so that each source
     * is read once for them and for the tags of that read.
     * an object that nothing holds by then is passed over,
     * and where no read follows, no source is read
     *
     * @param list<object> $objects the objects whose texts carry the tags
     * @param \Closure(object): list<Tag> $tagsOf gives the tags of an object;
     *        it must hold none of the objects (`QueuedTags::add()`)
     */
    public function queue(array $objects, \Closure $tagsOf): void
    {
        $this->queuedTags->add($this->sites->currentId(), $objects, $tagsOf);
    }

    /**
     * invalidates the results remembered for the source
     * that the argument sets match (`Memo::invalidate()`)
     *
     * @param list<ArgumentSet>|null $argumentSets
     */
    public function invalidate(string $name, ?array $argumentSets): void
    {
        if ($argumentSets === null) {
            $this->memo->current()->invalidate($name, null);

            return;
        }

        $this->memo->current()->invalidate($name, array_map(
            static fn(ArgumentSet $argumentSet): array
                => $argumentSet->toArray(),
            $argumentSets,
        ));
    }

    /**
     * the keys of request data of the source registered under the name,
     * or null when it throws or gives a key that is no string,
     * which is reported; asked once per request
     *
     * @return list<string>|null
     */
    public function requestDataKeys(
        string $name,
        IsolatedSource $source,
    ): ?array {
        if (array_key_exists($name, $this->requestDataKeys)) {
            return $this->requestDataKeys[$name];
        }

        $functionName = $source->type() . '::requestDataKeys';

        try {
            $requestDataKeys = $source->requestDataKeys();
        } catch (\Throwable $error) {
            $this->failureReports->reportThrown(
                $functionName,
                Failure::SourceThrew,
                $error,
            );

            return $this->requestDataKeys[$name] = null;
        }

        if (!self::areStrings($requestDataKeys)) {
            $this->failureReports->report($functionName, Failure::SourceGaveWrongKeys);

            return $this->requestDataKeys[$name] = null;
        }

        return $this->requestDataKeys[$name] = array_values($requestDataKeys);
    }

    /**
     * the results of a read that led to itself
     *
     * @param list<string> $tagTexts
     *
     * @return list<Result>
     */
    private function resultsInsideItself(array $tagTexts): array
    {
        $this->failureReports->reportOnce(
            __CLASS__ . '::results',
            Failure::ReadLedToItself,
            implode(' ', $tagTexts),
        );

        return array_map(
            static fn(): Result => Result::withoutValue(Reason::SourceFailed),
            $tagTexts,
        );
    }

    /**
     * the result of each tag, its value formatted for the locale,
     * in the order of the tags
     *
     * @param non-empty-list<Tag> $tags
     * @param array<array-key, IsolatedSource> $sources by name
     *
     * @return list<Result>
     */
    private function formattedResults(
        array $tags,
        array $sources,
        PageLocale $pageLocale,
        ?Context $context,
    ): array {
        $argumentSets = [];

        foreach ($tags as $tag) {
            $argumentSets[$tag->source()][Memo::key($tag->arguments())]
                = $tag->arguments();
        }

        $results = [];

        foreach ($argumentSets as $key => $sourceArgumentSets) {
            // PHP turns a string key such as `7` into an integer,
            // and a tag may name its source so
            $name = (string) $key;
            // the memo keeps the text of a source with its placeholders:
            // their values go in at each use, since they may change
            // after the read
            $results[$name] = array_map($this->withValues(...), $this->read(
                $name,
                $sources[$name] ?? null,
                $sourceArgumentSets,
                $pageLocale,
                $context,
            ));
        }

        return array_map(
            fn(Tag $tag): Result => ($this->formatResult)(
                $results[$tag->source()][Memo::key($tag->arguments())],
                $tag,
                $pageLocale,
            ),
            $tags,
        );
    }

    /**
     * the result of each argument set of the source, by the key of the set
     *
     * @param array<string, array<string, string>> $argumentSets by key
     * @param Context|null $context the context whose request data
     *        the source gets, or null for those of the current request
     *
     * @return array<string, Result>
     */
    private function read(
        string $name,
        ?IsolatedSource $source,
        array $argumentSets,
        PageLocale $pageLocale,
        ?Context $context,
    ): array {
        if ($source === null) {
            return self::withoutValue(
                $argumentSets,
                Reason::SourceNotRegistered,
            );
        }

        $requestDataKeys = $this->requestDataKeys($name, $source);

        if ($requestDataKeys === null) {
            return self::withoutValue($argumentSets, Reason::SourceFailed);
        }

        $requestData = $this->requestDataFor($requestDataKeys, $context);

        if ($requestData === null) {
            return self::withoutValue(
                $argumentSets,
                Reason::RequestDataMissing,
            );
        }

        $siteId = $this->sites->currentId();
        $sourceContext = new Context($pageLocale, $requestData);
        $memo = $this->memo->current();
        $results = [];
        $unread = [];

        foreach ($argumentSets as $key => $arguments) {
            $entry = $memo->entry($name, $siteId, $sourceContext, $arguments);
            $result = $entry->result();

            if ($result === null) {
                $unread[$key] = $entry;
            } else {
                $results[$key] = $result;
            }
        }

        if ($unread === []) {
            return $results;
        }

        $givenResults = $this->ask(
            $source,
            array_map(
                static fn(MemoEntry $entry): array => $entry->arguments,
                array_values($unread),
            ),
            $sourceContext,
        );

        foreach (array_keys($unread) as $i => $key) {
            $results[$key] = $givenResults[$i];
            $unread[$key]->remember($givenResults[$i]);
        }

        return $results;
    }

    /**
     * the request data under the keys, or null when one of them is missing:
     * those of the context, or of the current request when it is null,
     * read only for a source that names a key
     *
     * @param list<string> $requestDataKeys
     *
     * @return array<string, scalar>|null
     */
    private function requestDataFor(
        array $requestDataKeys,
        ?Context $context,
    ): ?array {
        if ($requestDataKeys === []) {
            return [];
        }

        $values = $context === null
            ? $this->requestData->values()
            : $context->requestData();
        $requestData = [];

        foreach ($requestDataKeys as $key) {
            if (!array_key_exists($key, $values)) {
                return null;
            }

            $requestData[$key] = $values[$key];
        }

        return $requestData;
    }

    /**
     * what the source gives for the argument sets, one result for each,
     * in their order;
     * `Reason::SourceFailed` for each when it throws or breaks the contract
     *
     * @param non-empty-list<array<string, string>> $argumentSets
     * @param Context $context the request data under the keys of the source
     *
     * @return non-empty-list<Result>
     */
    private function ask(
        IsolatedSource $source,
        array $argumentSets,
        Context $context,
    ): array {
        $functionName = $source->type() . '::results';
        $failedResults = array_fill(
            0,
            count($argumentSets),
            Result::withoutValue(Reason::SourceFailed),
        );
        $lookup = new Lookup(
            array_map(
                static fn(array $arguments): ArgumentSet
                    => new ArgumentSet($arguments),
                $argumentSets,
            ),
            $context,
        );

        try {
            $results = $source->results($lookup);
        } catch (\Throwable $error) {
            $this->failureReports->reportThrown(
                $functionName,
                Failure::SourceThrew,
                $error,
            );

            return $failedResults;
        }

        // the place of a result tells which argument set it is for,
        // so a result under another key may be that of another tag
        if (
            !array_is_list($results)
            || count($results) !== count($argumentSets)
            || !self::areResults($results)
        ) {
            $this->failureReports->report(
                $functionName,
                Failure::SourceGaveWrongResults,
                (string) count($argumentSets),
            );

            return $failedResults;
        }

        $locale = $context->pageLocale()->locale();

        return array_map(
            fn(Result $result): Result => $this->translated(
                $this->check($functionName, $result),
                $locale,
            ),
            $results,
        );
    }

    /**
     * the result, or `Reason::SourceFailed` when it gives a value
     * that is no UTF-8, which HTML and JSON cannot show,
     * or a reason that a source may not give
     */
    private function check(string $functionName, Result $result): Result
    {
        if (!Utf8::isValid($result->value() ?? '')) {
            $this->failureReports->report(
                $functionName,
                Failure::SourceGaveNonUtf8Value,
            );

            return Result::withoutValue(Reason::SourceFailed);
        }

        $reason = $result->reason();

        if ($reason === null || $reason->canComeFromSource()) {
            return $result;
        }

        $this->failureReports->report(
            $functionName,
            Failure::SourceGaveReservedReason,
            $reason->value,
        );

        return Result::withoutValue(Reason::SourceFailed);
    }

    /**
     * the result with the text of the locale, where the translation plugin
     * of the site keeps the translations of a text in the text itself.
     * a source has put a localized text into the locale already
     */
    private function translated(Result $result, Locale $locale): Result
    {
        $text = $result->value();

        return $text === null || $result->isLocalized()
            ? $result
            : Result::withValue(
                $this->translationPlugins->textIn($locale, $text),
            );
    }

    /**
     * the result with the values of the tags whose placeholders its text holds
     */
    private function withValues(Result $result): Result
    {
        $text = $result->value();

        return $text === null
            ? $result
            : $result->withText($this->placeholderReplacer->replace($text));
    }

    /**
     * @param array<string, array<string, string>> $argumentSets by key
     *
     * @return array<string, Result>
     */
    private static function withoutValue(
        array $argumentSets,
        Reason $reason,
    ): array {
        return array_map(
            static fn(): Result => Result::withoutValue($reason),
            $argumentSets,
        );
    }

    /**
     * @param array<mixed> $values
     */
    private static function areStrings(array $values): bool
    {
        foreach ($values as $value) {
            if (!is_string($value)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<mixed> $values
     */
    private static function areResults(array $values): bool
    {
        foreach ($values as $value) {
            if (!$value instanceof Result) {
                return false;
            }
        }

        return true;
    }
}
