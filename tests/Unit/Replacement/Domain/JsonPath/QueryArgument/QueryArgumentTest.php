<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Domain\JsonPath\QueryArgument;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Replacement\Domain\JsonPath\Query;
use Polunich\Zminna\Replacement\Domain\JsonPath\QueryArgument\Location;
use Polunich\Zminna\Replacement\Domain\JsonPath\QueryArgument\Node;
use Polunich\Zminna\Replacement\Domain\JsonPath\QueryArgument\QueryArgument;
use Polunich\Zminna\Replacement\Domain\JsonPath\QueryParser;

final class QueryArgumentTest extends TestCase
{
    /**
     * each query with the strings that it reaches in `structure()`, in order,
     * by their normalized paths
     *
     * @return iterable<string, array{string, array<string, string>}>
     */
    public static function reachedStrings(): iterable
    {
        yield 'string' => ['$.title', ["\$['title']" => 't']];
        yield 'every string of an array' => [
            '$.items',
            [
                "\$['items'][0]" => 'a',
                "\$['items'][1]" => 'b',
                "\$['items'][2][0]" => 'c',
            ],
        ];
        yield 'every string of an object of PHP' => [
            '$.author',
            ["\$['author']['name']" => 'Ann'],
        ];
        yield 'member of an object of PHP' => [
            '$.author.name',
            ["\$['author']['name']" => 'Ann'],
        ];
        yield 'name of digits, an integer key to PHP' => [
            "\$.meta['1']",
            ["\$['meta']['1']" => 'one'],
        ];
        yield 'name at any depth' => [
            '$..name',
            ["\$['author']['name']" => 'Ann'],
        ];
        yield 'every string from an index at any depth' => [
            '$..[0]',
            ["\$['items'][0]" => 'a', "\$['items'][2][0]" => 'c'],
        ];
        yield 'missing member' => ['$.excerpt', []];
        yield 'null' => ['$.empty', []];
    }

    /**
     * @param array<string, string> $strings
     */
    #[Test]
    #[DataProvider('reachedStrings')]
    public function givesEveryStringInsideTheValuesThatAQuerySelects(
        string $query,
        array $strings,
    ): void {
        $leaves = (new QueryArgument(self::structure()))
            ->leaves(self::query($query));

        self::assertSame($strings, self::valuesByPath($leaves));
    }

    /**
     * the query nearest to a string is the last one that selects a value
     * on the way to it
     */
    #[Test]
    public function tellsWhichQueriesSelectTheValuesAroundAString(): void
    {
        $leaves = (new QueryArgument(['a' => ['b' => ['c' => 'text']]]))
            ->leaves(
                self::query('$.a.b.c'),
                self::query('$'),
                self::query('$.a.*'),
                self::query('$..b'),
                self::query('$.d'),
            );

        self::assertSame(
            [[0 => [1], 2 => [2, 3], 3 => [0]]],
            array_column(iterator_to_array($leaves, false), 'queriesByDepth'),
        );
    }

    /**
     * thirty segments that select one element twice
     * lead to it in more than a billion ways
     */
    #[Test]
    public function givesAStringOnceHoweverManyWaysAQueryLeadsToIt(): void
    {
        $argument = 'text';

        for ($i = 0; $i < 30; $i++) {
            $argument = [$argument];
        }

        $leaves = (new QueryArgument($argument))
            ->leaves(self::query('$' . str_repeat('[*, 0]', 30)));

        self::assertSame(
            ['text'],
            array_column(iterator_to_array($leaves, false), 'value'),
        );
    }

    /**
     * each query with the locations at which it reaches a value
     * whose strings are not read
     *
     * @return iterable<string, array{string, list<string>}>
     */
    public static function reachedUnreadValues(): iterable
    {
        yield 'selected' => ['$.a.date', ["\$['a']['date']"]];
        yield 'inside a selected value' => ['$.a', ["\$['a']['date']"]];
        yield 'on the way of a query' => [
            '$.*.date.year',
            ["\$['a']['date']", "\$['b']"],
        ];
        yield 'where a name may stand at any depth' => [
            '$..year',
            ["\$['a']['date']", "\$['b']"],
        ];
        yield 'beside the way of a query' => ['$.a.title', []];
    }

    /**
     * @param list<string> $normalizedPaths
     */
    #[Test]
    #[DataProvider('reachedUnreadValues')]
    public function givesTheOpaqueValuesThatAQueryReaches(
        string $query,
        array $normalizedPaths,
    ): void {
        $date = new \DateTimeImmutable('2026-01-01');
        $leaves = (new QueryArgument(['a' => ['date' => $date], 'b' => $date]))
            ->leaves(self::query($query));

        self::assertSame(
            array_fill_keys($normalizedPaths, $date),
            self::valuesByPath($leaves),
        );
    }

    #[Test]
    public function givesAnObjectWhereAQueryReachesItInsideItself(): void
    {
        $pet = new \stdClass();
        $pet->name = 'a';
        $pet->self = $pet;

        $leaves = (new QueryArgument($pet))
            ->leaves(self::query('$.self.name'));

        self::assertSame(["\$['self']" => $pet], self::valuesByPath($leaves));
    }

    #[Test]
    public function putsATextInPlaceOfANode(): void
    {
        $queryArgument = (new QueryArgument(self::structure()))->withTexts([
            [new Location(['items', 1]), 'new b'],
            [new Location(['meta', '1']), 'new one'],
        ]);

        $expected = self::structure();
        $expected['items'][1] = 'new b';
        $expected['meta'][1] = 'new one';
        self::assertEquals($expected, $queryArgument->value);
    }

    #[Test]
    public function keepsAStructureWithoutTexts(): void
    {
        $queryArgument = new QueryArgument('a');

        self::assertSame($queryArgument, $queryArgument->withTexts([]));
    }

    #[Test]
    public function putsATextInPlaceOfTheRoot(): void
    {
        self::assertSame(
            'b',
            (new QueryArgument('a'))->withTexts([[new Location(), 'b']])->value,
        );
    }

    /**
     * an object of PHP that holds the node is cloned,
     * so that the object of the caller keeps its text
     */
    #[Test]
    public function clonesAnObjectThatHoldsTheNode(): void
    {
        $author = new \stdClass();
        $author->name = 'Ann';
        $author->details = new \stdClass();
        $author->details->{'1'} = 'one';
        $queryArgument = new QueryArgument(['author' => $author]);

        $replaced = $queryArgument->withTexts([
            [new Location(['author', 'name']), 'Bob'],
            [new Location(['author', 'details', '1']), 'new one'],
        ])->value;

        self::assertIsArray($replaced);
        self::assertInstanceOf(\stdClass::class, $replaced['author']);
        self::assertSame('Bob', $replaced['author']->name);
        self::assertInstanceOf(\stdClass::class, $replaced['author']->details);
        self::assertSame('new one', $replaced['author']->details->{'1'});
        self::assertSame('Ann', $author->name);
        self::assertSame('one', $author->details->{'1'});
    }

    /**
     * `foreach ($items as &$item)` leaves the last item a reference,
     * which a copy of the array and a clone of the object keep
     */
    #[Test]
    public function keepsTheMembersThatAreReferencesAsGiven(): void
    {
        $item = new \stdClass();
        $item->id = 1;
        $item->name = 'one';
        $item->note = 'n';
        $given = ['items' => ['a', $item], 'text' => 'b'];
        $references = [&$given['items'][1], &$given['text'], &$item->name];
        $json = json_encode($given);

        $replaced = (new QueryArgument($given))->withTexts([
            [new Location(['items', 1, 'name']), 'new one'],
            [new Location(['text']), 'new b'],
        ])->value;

        self::assertSame($json, json_encode($given));
        self::assertSame([$item, 'b', 'one'], $references);
        self::assertSame(
            '{"items":["a",{"id":1,"name":"new one","note":"n"}],"text":"new b"}',
            json_encode($replaced),
        );
    }

    #[Test]
    public function keepsTheClassOfAnObjectThatHoldsTheNode(): void
    {
        $author = new class extends \stdClass {
            public string $name = 'Ann';

            public string $city = 'Kyiv';
        };

        $replaced = (new QueryArgument($author))->withTexts([
            [new Location(['name']), 'Bob'],
        ])->value;

        self::assertInstanceOf($author::class, $replaced);
        self::assertSame(
            '{"name":"Bob","city":"Kyiv"}',
            json_encode($replaced),
        );
        self::assertSame('Ann', $author->name);
    }

    #[Test]
    public function refusesALocationThroughAValueWithoutChildren(): void
    {
        $this->expectException(\LogicException::class);

        (new QueryArgument(['a' => 'text']))->withTexts([
            [new Location(['a', 'b']), 'new b'],
        ]);
    }

    #[Test]
    public function givesEachStringWithItsLocation(): void
    {
        $queryArgument = new QueryArgument([
            'title' => 'a',
            'count' => 5,
            'tags' => ['b', ['name' => 'c']],
            'pet' => (object) ['name' => 'd', 'none' => null],
            'opaque' => new \ArrayObject(['e']),
        ]);

        self::assertSame(
            [
                "\$['title']" => 'a',
                "\$['tags'][0]" => 'b',
                "\$['tags'][1]['name']" => 'c',
                "\$['pet']['name']" => 'd',
            ],
            self::byPath(iterator_to_array($queryArgument->strings(), false)),
        );
    }

    /**
     * PHP holds a name such as `12` as an integer key of an array
     */
    #[Test]
    public function locatesAStringUnderANameOfDigitsByTheName(): void
    {
        $queryArgument = new QueryArgument([
            'pets' => ['12' => 'a', '15' => 'b'],
            'owners' => (object) ['7' => 'c'],
        ]);

        self::assertSame(
            [
                "\$['pets']['12']" => 'a',
                "\$['pets']['15']" => 'b',
                "\$['owners']['7']" => 'c',
            ],
            self::byPath(iterator_to_array($queryArgument->strings(), false)),
        );
    }

    #[Test]
    public function givesTheRootThatIsAString(): void
    {
        self::assertSame(
            ['$' => 'a'],
            self::byPath(iterator_to_array(
                (new QueryArgument('a'))->strings(),
                false,
            )),
        );
    }

    /**
     * an opaque value comes whole: the structure does not look into it
     */
    #[Test]
    public function givesEachStringAndEachOpaqueValueWithItsLocation(): void
    {
        $opaque = new \ArrayObject(['e']);
        $queryArgument = new QueryArgument([
            'title' => 'a',
            'count' => 5,
            'tags' => ['b', $opaque],
        ]);

        self::assertSame(
            [
                "\$['title']" => 'a',
                "\$['tags'][0]" => 'b',
                "\$['tags'][1]" => $opaque,
            ],
            self::byPath(iterator_to_array(
                $queryArgument->stringsAndUnreadValues(),
                false,
            )),
        );
    }

    #[Test]
    public function givesAnObjectWhereItStandsInsideItselfInPlaceOfItsStrings(
    ): void {
        $pet = new \stdClass();
        $pet->name = 'a';
        $pet->owner = new \stdClass();
        $pet->owner->name = 'b';
        $pet->owner->pet = $pet;

        self::assertSame(
            [
                "\$['name']" => 'a',
                "\$['owner']['name']" => 'b',
                "\$['owner']['pet']" => $pet,
            ],
            self::byPath(iterator_to_array(
                (new QueryArgument($pet))->stringsAndUnreadValues(),
                false,
            )),
        );
    }

    /**
     * PHP copies an array into whatever holds it,
     * so an array holds itself only through a reference:
     * the structure is a copy whose member is the array of the caller,
     * and that array stands inside itself one level deeper
     */
    #[Test]
    public function givesAnArrayWhereItStandsInsideItselfInPlaceOfItsStrings(
    ): void {
        $pet = ['name' => 'a'];
        $pet['self'] = &$pet;

        $leaves = self::byPath(iterator_to_array(
            (new QueryArgument($pet))->stringsAndUnreadValues(),
            false,
        ));

        self::assertSame(
            ["\$['name']", "\$['self']['name']", "\$['self']['self']"],
            array_keys($leaves),
        );
        self::assertIsArray($leaves["\$['self']['self']"]);
    }

    #[Test]
    public function givesTheStringsOfAnObjectThatHoldsItselfOnce(): void
    {
        $pet = new \stdClass();
        $pet->name = 'a';
        $pet->self = $pet;

        self::assertSame(
            ["\$['name']" => 'a'],
            self::byPath(iterator_to_array(
                (new QueryArgument($pet))->strings(),
                false,
            )),
        );
    }

    /**
     * a value that stands in two places holds itself in neither
     */
    #[Test]
    public function looksIntoAValueThatStandsInTwoPlaces(): void
    {
        $author = new \stdClass();
        $author->name = 'a';
        $tags = ['b'];
        $queryArgument = new QueryArgument([
            'first' => $author,
            'second' => $author,
            'third' => &$tags,
            'fourth' => &$tags,
        ]);

        self::assertSame(
            [
                "\$['first']['name']" => 'a',
                "\$['second']['name']" => 'a',
                "\$['third'][0]" => 'b',
                "\$['fourth'][0]" => 'b',
            ],
            self::byPath(iterator_to_array(
                $queryArgument->stringsAndUnreadValues(),
                false,
            )),
        );
    }

    /**
     * @return iterable<string, array{mixed, bool}>
     */
    public static function values(): iterable
    {
        yield 'array' => [[], false];
        yield 'object of PHP' => [new \stdClass(), false];
        yield 'string' => ['a', false];
        yield 'integer' => [1, false];
        yield 'float' => [1.5, false];
        yield 'boolean' => [true, false];
        yield 'null' => [null, false];
        yield 'other object' => [new \ArrayObject(), true];
        yield 'closure' => [static fn(): null => null, true];
    }

    #[Test]
    #[DataProvider('values')]
    public function tellsAnOpaqueValue(mixed $value, bool $isOpaque): void
    {
        self::assertSame($isOpaque, QueryArgument::isOpaque($value));
    }

    /**
     * @return array{
     *     title: string,
     *     author: \stdClass,
     *     items: list<string|list<string>>,
     *     meta: array<int|string, string>,
     *     empty: null,
     * }
     */
    private static function structure(): array
    {
        $author = new \stdClass();
        $author->name = 'Ann';

        return [
            'title' => 't',
            'author' => $author,
            'items' => ['a', 'b', ['c']],
            'meta' => ['1' => 'one', 'note' => 'n'],
            'empty' => null,
        ];
    }

    private static function query(string $query): Query
    {
        $path = QueryParser::parse($query);
        self::assertNotNull($path);

        return $path;
    }

    /**
     * @param iterable<Node> $leaves
     *
     * @return array<string, mixed>
     */
    private static function valuesByPath(iterable $leaves): array
    {
        $values = [];

        foreach ($leaves as $leaf) {
            $values[$leaf->location->normalizedPath()] = $leaf->value;
        }

        return $values;
    }

    /**
     * @param list<array{Location, mixed}> $nodes
     *
     * @return array<string, mixed>
     */
    private static function byPath(array $nodes): array
    {
        $byPath = [];

        foreach ($nodes as [$location, $value]) {
            $byPath[$location->normalizedPath()] = $value;
        }

        return $byPath;
    }
}
