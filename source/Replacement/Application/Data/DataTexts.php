<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\Data;

use Polunich\Zminna\Replacement\Application\Replacer\Replacer;
use Polunich\Zminna\Replacement\Application\Report\Notification;
use Polunich\Zminna\Replacement\Application\Report\WrongUse;
use Polunich\Zminna\Replacement\Domain\JsonPath\Query;
use Polunich\Zminna\Replacement\Domain\JsonPath\QueryArgument\Location;
use Polunich\Zminna\Replacement\Domain\JsonPath\QueryArgument\Node;
use Polunich\Zminna\Replacement\Domain\JsonPath\QueryArgument\QueryArgument;
use Polunich\Zminna\Replacement\Domain\JsonPath\QueryParser;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Source\Application\Reading\Reader;
use Polunich\Zminna\Tag\Domain\Tag;

/**
 * replaces the strings of data by their text kinds:
 * the kind under a query holds for the value that the query selects
 * and for every string inside it.
 * of several such values around a string the nearest decides its kind,
 * and where there is none, the kind of the data.
 * a value that a query selects as verbatim stays as written,
 * with every string inside it, whatever others select there.
 * the tags of all of them are read at once,
 * so that each source is read once for the whole data
 *
 * @internal
 */
final readonly class DataTexts
{
    public function __construct(
        private Replacer $replacer,
        private Reader $reader,
    ) {}

    /**
     * the data with each of its strings replaced as its text kind asks.
     * the data that it is given stays as it is,
     * and data in which nothing is replaced comes back as it is given.
     * the text kinds of several sets add up.
     * the wrong uses go to the notification, for the caller to present.
     * with a wrong entry among the text kinds nothing is replaced:
     * the entry may have been to keep a string as written
     *
     * @template T
     *
     * @param T $data
     * @param TextKind $textKind the kind of every string
     *        that no query gives a kind
     * @param array<array<mixed>> $textKindSets each of `TextKind` by JSONPath
     * @param \Closure(string): list<Tag> $tagsOf the tags of a string
     *        whose values its replacement needs
     * @param \Closure(string, TextKind): string $replaced
     *
     * @return T
     */
    public function replaced(
        mixed $data,
        Notification $notification,
        TextKind $textKind,
        array $textKindSets,
        \Closure $tagsOf,
        \Closure $replaced,
    ): mixed {
        $selections = self::selections($textKindSets, $notification);

        if ($selections === null) {
            return $data;
        }

        $given = new QueryArgument($data);
        $parts = self::parts($given, $notification, $textKind, $selections);
        $this->readAtOnce($parts, $tagsOf);
        $replacedTexts = [];

        foreach ($parts as [$location, $text, $partTextKind]) {
            $replacedText = $replaced($text, $partTextKind);

            if ($replacedText !== $text) {
                $replacedTexts[] = [$location, $replacedText];
            }
        }

        // a string in place of a string keeps the type of every node
        // on the way: an array stays an array and a `stdClass` a `stdClass`
        /** @var T $value */
        $value = $given->withTexts($replacedTexts)->value;

        return $value;
    }

    /**
     * the strings whose text kind replaces tags,
     * each with its location and its kind.
     * a value whose strings are not read goes to the notification
     * where a text kind asks for them,
     * and so does a value whose two kinds leave its strings as written
     *
     * @param list<array{Query, TextKind}> $selections
     *
     * @return list<array{Location, string, TextKind}>
     */
    private static function parts(
        QueryArgument $queryArgument,
        Notification $notification,
        TextKind $textKind,
        array $selections,
    ): array {
        $queries = array_column($selections, 0);

        // the root query reaches every string of the data
        if ($textKind !== TextKind::Verbatim) {
            $queries[] = new Query([]);
        }

        $parts = [];
        $conflicts = [];

        foreach ($queryArgument->leaves(...$queries) as $leaf) {
            $textKindsByDepth = self::textKindsByDepth($leaf, $selections);

            if (self::hasVerbatim($textKindsByDepth)) {
                continue;
            }

            if (!is_string($leaf->value)) {
                self::noteUnread($leaf, $notification);

                continue;
            }

            $nearest = end($textKindsByDepth);
            $nearestTextKinds = $nearest === false ? [$textKind] : $nearest;

            if (count($nearestTextKinds) === 1) {
                $parts[] = [
                    $leaf->location,
                    $leaf->value,
                    reset($nearestTextKinds),
                ];

                continue;
            }

            $conflict = new Location(array_slice(
                $leaf->location->keys,
                0,
                array_key_last($textKindsByDepth),
            ));
            $conflicts[$conflict->normalizedPath()] = true;
        }

        foreach (array_keys($conflicts) as $normalizedPath) {
            $notification->add(
                WrongUse::ConflictingTextKinds,
                (string) $normalizedPath,
            );
        }

        return $parts;
    }

    /**
     * the kinds that the queries give each value
     * on the way from the root to the leaf, by its depth,
     * from the root on, without the values that no query gives a kind
     *
     * @param list<array{Query, TextKind}> $selections
     *
     * @return array<int, non-empty-array<string, TextKind>> the kinds
     *         of a value by their values
     */
    private static function textKindsByDepth(
        Node $leaf,
        array $selections,
    ): array {
        $textKindsByDepth = [];

        foreach ($leaf->queriesByDepth as $depth => $queries) {
            foreach ($queries as $query) {
                $textKind = $selections[$query][1] ?? null;

                if ($textKind !== null) {
                    $textKindsByDepth[$depth][$textKind->value] = $textKind;
                }
            }
        }

        return $textKindsByDepth;
    }

    /**
     * @param array<int, array<string, TextKind>> $textKindsByDepth
     */
    private static function hasVerbatim(array $textKindsByDepth): bool
    {
        foreach ($textKindsByDepth as $textKinds) {
            if (isset($textKinds[TextKind::Verbatim->value])) {
                return true;
            }
        }

        return false;
    }

    private static function noteUnread(
        Node $leaf,
        Notification $notification,
    ): void {
        $normalizedPath = $leaf->location->normalizedPath();

        if (QueryArgument::isOpaque($leaf->value)) {
            $notification->add(
                WrongUse::OpaqueValue,
                $normalizedPath,
                get_debug_type($leaf->value),
            );

            return;
        }

        // an array or a `stdClass` is unread
        // only where it stands inside itself
        $notification->add(WrongUse::RecursiveValue, $normalizedPath);
    }

    /**
     * @param list<array{Location, string, TextKind}> $parts
     * @param \Closure(string): list<Tag> $tagsOf
     */
    private function readAtOnce(array $parts, \Closure $tagsOf): void
    {
        if ($parts === []) {
            return;
        }

        $showsValues = [
            TextKind::Html->value
                => $this->replacer->showsValues(TextKind::Html),
            TextKind::PlainText->value
                => $this->replacer->showsValues(TextKind::PlainText),
        ];
        $tags = [];

        foreach ($parts as [, $text, $textKind]) {
            if ($showsValues[$textKind->value] ?? false) {
                array_push($tags, ...$tagsOf($text));
            }
        }

        $this->reader->results($tags);
    }

    /**
     * the queries of the sets of text kinds, each with its kind,
     * or null where an entry is wrong; every wrong entry
     * goes to the notification
     *
     * @param array<array<mixed>> $textKindSets
     *
     * @return list<array{Query, TextKind}>|null
     */
    private static function selections(
        array $textKindSets,
        Notification $notification,
    ): ?array {
        $selections = [];
        $wrongEntryCount = 0;

        foreach ($textKindSets as $textKinds) {
            foreach ($textKinds as $query => $textKind) {
                $selection = self::selection($query, $textKind, $notification);

                if ($selection === null) {
                    $wrongEntryCount++;

                    continue;
                }

                $selections[] = $selection;
            }
        }

        return $wrongEntryCount === 0 ? $selections : null;
    }

    /**
     * the query of an entry of the text kinds, with its kind.
     * an entry that is no `TextKind` under a query,
     * and a query that `QueryParser` does not read,
     * go to the notification and give null
     *
     * @return array{Query, TextKind}|null
     */
    private static function selection(
        mixed $query,
        mixed $textKind,
        Notification $notification,
    ): ?array {
        if (!is_string($query) || !$textKind instanceof TextKind) {
            $notification->add(
                WrongUse::InvalidTextKindsEntry,
                is_string($query) ? $query : get_debug_type($query),
                get_debug_type($textKind),
            );

            return null;
        }

        $parsedQuery = QueryParser::parse($query);

        if ($parsedQuery === null) {
            $notification->add(WrongUse::UnsupportedQuery, $query);

            return null;
        }

        return [$parsedQuery, $textKind];
    }
}
