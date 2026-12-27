<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Domain\JsonPath;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Replacement\Domain\JsonPath\QueryArgument\Location;
use Polunich\Zminna\Replacement\Domain\JsonPath\QueryArgument\QueryArgument;
use Polunich\Zminna\Replacement\Domain\JsonPath\QueryParser;

/**
 * runs the JSONPath Compliance Test Suite for RFC 9535, whole and unchanged:
 * `cts.json` of github.com/jsonpath-standard/jsonpath-compliance-test-suite
 * at the commit 9c3681e0822c4ac3c806c5c9b07c3737bc7d82be
 */
final class ComplianceSuiteTest extends TestCase
{
    /**
     * the queries without a slice and without a filter,
     * each with its argument and the normalized paths of what it selects
     *
     * @return iterable<string, array{string, mixed, list<string>}>
     */
    public static function supportedQueries(): iterable
    {
        foreach (self::cases() as $name => $case) {
            $query = $case['selector'];

            if (isset($case['invalid_selector'])) {
                continue;
            }

            if (QueryParser::parse($query) !== null) {
                yield $name => [
                    $query,
                    $case['document'] ?? null,
                    $case['result_paths'] ?? $case['results_paths'][0] ?? [],
                ];
            }
        }
    }

    /**
     * @param list<string> $normalizedPaths
     */
    #[Test]
    #[DataProvider('supportedQueries')]
    public function selectsTheValuesOfAQuery(
        string $query,
        mixed $argument,
        array $normalizedPaths,
    ): void {
        self::assertSame(
            self::sorted($normalizedPaths),
            self::sorted(self::selectedPaths($query, $argument)),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unreadQueries(): iterable
    {
        foreach (self::cases() as $name => $case) {
            $isUnread = !isset($case['invalid_selector'])
                && QueryParser::parse($case['selector']) === null;

            if ($isUnread) {
                yield $name => [$case['selector']];
            }
        }
    }

    /**
     * a slice holds a colon and a filter a question mark
     */
    #[Test]
    #[DataProvider('unreadQueries')]
    public function readsEveryQueryButThoseWithASliceOrAFilter(
        string $query,
    ): void {
        self::assertMatchesRegularExpression('/[?:]/', $query);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidQueries(): iterable
    {
        foreach (self::cases() as $name => $case) {
            if (isset($case['invalid_selector'])) {
                yield $name => [$case['selector']];
            }
        }
    }

    #[Test]
    #[DataProvider('invalidQueries')]
    public function readsNoInvalidQuery(string $query): void
    {
        self::assertNull(QueryParser::parse($query));
    }

    /**
     * the normalized paths of the values that the query selects,
     * found from the strings inside them:
     * each value without children stands as a string in the argument
     *
     * @return list<string>
     */
    private static function selectedPaths(
        string $query,
        mixed $argument,
    ): array {
        $parsedQuery = QueryParser::parse($query);
        self::assertNotNull($parsedQuery);
        $leaves = (new QueryArgument(self::withStrings($argument)))
            ->leaves($parsedQuery);
        $paths = [];

        foreach ($leaves as $leaf) {
            foreach (array_keys($leaf->queriesByDepth) as $depth) {
                $keys = array_slice($leaf->location->keys, 0, $depth);
                $paths[] = (new Location($keys))->normalizedPath();
            }
        }

        return $paths;
    }

    /**
     * the value with a string in place of each value without children
     */
    private static function withStrings(mixed $value): mixed
    {
        $members = $value instanceof \stdClass
            ? get_object_vars($value)
            : $value;

        if (!is_array($members) || $members === []) {
            return 'text';
        }

        $withStrings = array_map(self::withStrings(...), $members);

        return $value instanceof \stdClass
            ? (object) $withStrings
            : $withStrings;
    }

    /**
     * the paths in one order, each once:
     * the walk gives a value once, a nodelist as often as it is selected
     *
     * @param list<string> $paths
     *
     * @return list<string>
     */
    private static function sorted(array $paths): array
    {
        $sorted = array_values(array_unique($paths));
        sort($sorted);

        return $sorted;
    }

    /**
     * @return array<string, array{
     *     selector: string,
     *     document?: mixed,
     *     result_paths?: list<string>,
     *     results_paths?: list<list<string>>,
     *     invalid_selector?: true,
     * }>
     */
    private static function cases(): array
    {
        $json = file_get_contents(__DIR__ . '/data/cts.json');
        self::assertIsString($json);
        $suite = json_decode($json, flags: JSON_THROW_ON_ERROR);
        self::assertInstanceOf(\stdClass::class, $suite);
        self::assertIsArray($suite->tests);
        $cases = [];

        foreach ($suite->tests as $case) {
            self::assertInstanceOf(\stdClass::class, $case);
            self::assertIsString($case->name);

            /** @var array{selector: string} $members */
            $members = get_object_vars($case);
            $cases[$case->name] = $members;
        }

        return $cases;
    }
}
