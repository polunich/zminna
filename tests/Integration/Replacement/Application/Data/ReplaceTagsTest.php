<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Replacement\Application\Data;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Replacement\Application\Data\DataTexts;
use Polunich\Zminna\Replacement\Application\Data\ReplaceTags;
use Polunich\Zminna\Replacement\Application\Report\Notification;
use Polunich\Zminna\Replacement\Application\Report\WrongUse;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Source\Application\Registry\Registry;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;
use Polunich\Zminna\Tests\Integration\Source\Application\InMemorySource;

final class ReplaceTagsTest extends WordPressTestCase
{
    private const VALUES = ['k' => '<b>Tom & Jerry</b>', 'n' => '5'];

    private InMemorySource $source;

    private Notification $notification;

    protected function setUp(): void
    {
        parent::setUp();

        $this->source = new InMemorySource(self::VALUES);
        add_action(
            'zminna_register',
            function (Registry $registry): void {
                $registry->registerSource($this->source);
            },
        );
        $this->notification = new Notification();
    }

    /**
     * the value of the tag `k` as each kind shows it
     *
     * @return iterable<string, array{TextKind, string}>
     */
    public static function shownValuesByTextKind(): iterable
    {
        yield 'HTML' => [TextKind::Html, '&lt;b&gt;Tom &amp; Jerry&lt;/b&gt;'];
        yield 'plain text' => [TextKind::PlainText, '<b>Tom & Jerry</b>'];
    }

    #[Test]
    #[DataProvider('shownValuesByTextKind')]
    public function replacesEveryStringOfTheDataByItsKind(
        TextKind $textKind,
        string $shownValue,
    ): void {
        $tag = InMemorySource::tag('k');
        $data = [
            'title' => $tag,
            'items' => [['note' => $tag], $tag],
            'pet' => (object) ['name' => $tag],
        ];

        $replaced = $this->replace($data, $textKind, []);

        self::assertEquals(
            [
                'title' => $shownValue,
                'items' => [['note' => $shownValue], $shownValue],
                'pet' => (object) ['name' => $shownValue],
            ],
            $replaced,
        );
        self::assertSame([], $this->notification->wrongUses());
    }

    #[Test]
    public function replacesDataThatIsAString(): void
    {
        self::assertSame(
            't 5',
            $this->replace(
                't ' . InMemorySource::tag('n'),
                TextKind::PlainText,
                [],
            ),
        );
    }

    /**
     * the query `$` selects the data itself
     */
    #[Test]
    public function replacesDataThatIsAStringByTheKindOfTheQueryOfTheRoot(
    ): void {
        self::assertSame(
            't 5',
            $this->replace(
                't ' . InMemorySource::tag('n'),
                TextKind::Verbatim,
                ['$' => TextKind::PlainText],
            ),
        );
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function dataWithoutStrings(): iterable
    {
        yield 'integer' => [5];
        yield 'float' => [1.5];
        yield 'true' => [true];
        yield 'false' => [false];
        yield 'null' => [null];
        yield 'array without items' => [[]];
        yield 'array of numbers' => [['count' => 5, 'sizes' => [1, 2]]];
    }

    #[Test]
    #[DataProvider('dataWithoutStrings')]
    public function givesBackDataThatHoldsNoString(mixed $data): void
    {
        self::assertSame($data, $this->replace($data, TextKind::Html, []));
        self::assertSame([], $this->notification->wrongUses());
    }

    /**
     * a string that no query selects takes the kind of the data
     */
    #[Test]
    public function replacesAStringThatAQuerySelectsByTheKindOfTheQuery(): void
    {
        $tag = InMemorySource::tag('k');
        $data = ['content' => $tag, 'subject' => $tag, 'url' => $tag];

        $replaced = $this->replace($data, TextKind::Html, [
            '$.subject' => TextKind::PlainText,
            '$.url' => TextKind::Verbatim,
        ]);

        self::assertSame(
            [
                'content' => '&lt;b&gt;Tom &amp; Jerry&lt;/b&gt;',
                'subject' => '<b>Tom & Jerry</b>',
                'url' => $tag,
            ],
            $replaced,
        );
        self::assertSame([], $this->notification->wrongUses());
    }

    /**
     * PHP holds a name such as the ID `12` as an integer key
     */
    #[Test]
    public function replacesAStringUnderANameOfDigitsByTheKindOfTheQuery(
    ): void {
        $tag = InMemorySource::tag('k');
        $data = [
            'subjects' => ['12' => $tag, '15' => $tag],
            'urls' => ['12' => $tag, '15' => $tag],
        ];

        $replaced = $this->replace($data, TextKind::Html, [
            '$.subjects[*]' => TextKind::PlainText,
            '$.urls[*]' => TextKind::Verbatim,
        ]);

        self::assertSame(
            [
                'subjects' => [
                    '12' => '<b>Tom & Jerry</b>',
                    '15' => '<b>Tom & Jerry</b>',
                ],
                'urls' => ['12' => $tag, '15' => $tag],
            ],
            $replaced,
        );
        self::assertSame([], $this->notification->wrongUses());
    }

    /**
     * data whose kind is verbatim shows a value only where a query asks
     */
    #[Test]
    public function keepsEveryStringThatNoQuerySelectsInVerbatimData(): void
    {
        $tag = InMemorySource::tag('k');
        $data = ['content' => $tag, 'subject' => $tag, 'unnamed' => $tag];

        $replaced = $this->replace($data, TextKind::Verbatim, [
            '$.content' => TextKind::Html,
            '$.subject' => TextKind::PlainText,
        ]);

        self::assertSame(
            [
                'content' => '&lt;b&gt;Tom &amp; Jerry&lt;/b&gt;',
                'subject' => '<b>Tom & Jerry</b>',
                'unnamed' => $tag,
            ],
            $replaced,
        );
        self::assertSame([], $this->notification->wrongUses());
    }

    /**
     * the part of the data that a visitor filled in
     * stays as written at any depth,
     * also where another query selects a string inside it
     */
    #[Test]
    public function keepsAValueSelectedAsVerbatimWithEveryStringInsideIt(
    ): void {
        $tag = InMemorySource::tag('n');
        $data = [
            'title' => $tag,
            'answers' => ['name' => $tag, 'pets' => [$tag]],
        ];

        $replaced = $this->replace($data, TextKind::PlainText, [
            '$.answers' => TextKind::Verbatim,
            '$.answers.name' => TextKind::PlainText,
        ]);

        self::assertSame(
            [
                'title' => '5',
                'answers' => ['name' => $tag, 'pets' => [$tag]],
            ],
            $replaced,
        );
        self::assertSame([], $this->notification->wrongUses());
    }

    /**
     * verbatim wins over the kind of every other query of the string,
     * so that a part can be left out of a wildcard
     */
    #[Test]
    public function keepsAStringThatAQuerySelectsAsVerbatim(): void
    {
        $data = [
            'title' => InMemorySource::tag('n'),
            'url' => InMemorySource::tag('n'),
        ];

        $replaced = $this->replace($data, TextKind::Verbatim, [
            '$.*' => TextKind::PlainText,
            '$.url' => TextKind::Verbatim,
        ]);

        self::assertSame(
            ['title' => '5', 'url' => InMemorySource::tag('n')],
            $replaced,
        );
        self::assertSame([], $this->notification->wrongUses());
    }

    /**
     * the kind of a value counts for the strings inside it,
     * as the kind of the data does for those of the data
     */
    #[Test]
    public function replacesEveryStringInsideAValueThatAQuerySelects(): void
    {
        $tag = InMemorySource::tag('n');
        $data = [
            'card' => ['title' => $tag, 'pets' => [(object) ['name' => $tag]]],
            'note' => $tag,
        ];

        $replaced = $this->replace($data, TextKind::Verbatim, [
            '$.card' => TextKind::PlainText,
        ]);

        self::assertEquals(
            [
                'card' => ['title' => '5', 'pets' => [(object) ['name' => '5']]],
                'note' => $tag,
            ],
            $replaced,
        );
        self::assertSame([], $this->notification->wrongUses());
    }

    /**
     * the queries in both orders: the depth decides, not the order
     *
     * @return iterable<string, array{array<string, TextKind>}>
     */
    public static function nestedTextKinds(): iterable
    {
        yield 'outer value first' => [[
            '$' => TextKind::PlainText,
            '$.card' => TextKind::Html,
            '$.card.note' => TextKind::PlainText,
        ]];
        yield 'inner value first' => [[
            '$.card.note' => TextKind::PlainText,
            '$.card' => TextKind::Html,
            '$' => TextKind::PlainText,
        ]];
    }

    /**
     * @param array<string, TextKind> $textKinds
     */
    #[Test]
    #[DataProvider('nestedTextKinds')]
    public function replacesAStringByTheKindOfTheNearestValueAroundIt(
        array $textKinds,
    ): void {
        $tag = InMemorySource::tag('k');

        $replaced = $this->replace(
            ['card' => ['title' => $tag, 'note' => $tag], 'subject' => $tag],
            TextKind::Html,
            $textKinds,
        );

        self::assertSame(
            [
                'card' => [
                    'title' => '&lt;b&gt;Tom &amp; Jerry&lt;/b&gt;',
                    'note' => '<b>Tom & Jerry</b>',
                ],
                'subject' => '<b>Tom & Jerry</b>',
            ],
            $replaced,
        );
        self::assertSame([], $this->notification->wrongUses());
    }

    /**
     * the addresses of nested blocks stand at any depth
     */
    #[Test]
    public function leavesOutANameThatIsVerbatimAtAnyDepth(): void
    {
        $tag = InMemorySource::tag('n');

        $replaced = $this->replace(
            [
                'url' => $tag,
                'blocks' => [
                    ['text' => $tag, 'blocks' => [['url' => $tag]]],
                ],
            ],
            TextKind::PlainText,
            ['$..url' => TextKind::Verbatim],
        );

        self::assertSame(
            [
                'url' => $tag,
                'blocks' => [
                    ['text' => '5', 'blocks' => [['url' => $tag]]],
                ],
            ],
            $replaced,
        );
    }

    #[Test]
    public function readsEachSourceOnceForTheWholeData(): void
    {
        $data = [
            ['title' => InMemorySource::tag('k')],
            ['title' => InMemorySource::tag('n')],
        ];

        $replaced = $this->replace($data, TextKind::PlainText, []);

        self::assertSame(
            [['title' => '<b>Tom & Jerry</b>'], ['title' => '5']],
            $replaced,
        );
        self::assertSame([['k', 'n']], $this->source->lookups);
    }

    /**
     * code builds data from a text that WordPress rendered
     * inside a display filter, which holds placeholders
     */
    #[Test]
    public function replacesThePlaceholdersOfTheStrings(): void
    {
        $placeholder = self::valuePlaceholder('k');
        $data = [
            'content' => $placeholder,
            'subject' => $placeholder,
            'url' => $placeholder,
        ];

        $replaced = $this->replace($data, TextKind::Html, [
            '$.subject' => TextKind::PlainText,
            '$.url' => TextKind::Verbatim,
        ]);

        self::assertSame(
            [
                'content' => '&lt;b&gt;Tom &amp; Jerry&lt;/b&gt;',
                'subject' => '<b>Tom & Jerry</b>',
                'url' => $placeholder,
            ],
            $replaced,
        );
    }

    #[Test]
    public function readsEachSourceOnceForTheTagsAndThePlaceholders(): void
    {
        $replaced = $this->replace(
            [
                ['title' => InMemorySource::tag('k')],
                ['title' => self::valuePlaceholder('n')],
            ],
            TextKind::PlainText,
            [],
        );

        self::assertSame(
            [['title' => '<b>Tom & Jerry</b>'], ['title' => '5']],
            $replaced,
        );
        self::assertSame([['k', 'n']], $this->source->lookups);
    }

    #[Test]
    public function replacesInACopyOfAnObjectOfPhp(): void
    {
        $meta = new \stdClass();
        $meta->note = InMemorySource::tag('n');

        $replaced = $this->replace(['meta' => $meta], TextKind::PlainText, []);

        self::assertIsArray($replaced);
        self::assertInstanceOf(\stdClass::class, $replaced['meta']);
        self::assertSame('5', $replaced['meta']->note);
        self::assertSame(InMemorySource::tag('n'), $meta->note);
    }

    /**
     * only what changes is copied
     */
    #[Test]
    public function givesBackTheObjectInWhichNothingIsReplaced(): void
    {
        $pet = new \stdClass();
        $pet->name = 'Rex';

        self::assertSame($pet, $this->replace($pet, TextKind::Html, []));
    }

    /**
     * each entry of a route brings a set of kinds of its own
     */
    #[Test]
    public function addsUpTheKindsOfSeveralSets(): void
    {
        $data = [
            'title' => InMemorySource::tag('n'),
            'note' => InMemorySource::tag('n'),
        ];

        $replaced = (self::replaceInData())(
            $data,
            $this->notification,
            TextKind::Verbatim,
            ['$.title' => TextKind::PlainText],
            ['$.note' => TextKind::PlainText],
        );

        self::assertSame(['title' => '5', 'note' => '5'], $replaced);
    }

    #[Test]
    public function keepsAndNotesAStringThatQueriesSelectWithTwoKinds(): void
    {
        $tag = InMemorySource::tag('n');
        $data = ['title' => $tag, 'note' => $tag];

        $replaced = $this->replace($data, TextKind::PlainText, [
            '$.title' => TextKind::Html,
            "\$['title']" => TextKind::PlainText,
        ]);

        self::assertSame(['title' => $tag, 'note' => '5'], $replaced);
        self::assertSame(
            [[WrongUse::ConflictingTextKinds, ["\$['title']"]]],
            $this->notification->wrongUses(),
        );
    }

    /**
     * a string that a nearer value gives one kind takes that kind
     */
    #[Test]
    public function keepsTheStringsOfAValueWithTwoKindsAndNotesTheValueOnce(
    ): void {
        $tag = InMemorySource::tag('n');

        $replaced = $this->replace(
            ['card' => ['title' => $tag, 'text' => $tag, 'note' => $tag]],
            TextKind::PlainText,
            [
                '$.card' => TextKind::Html,
                '$.*' => TextKind::PlainText,
                '$.card.note' => TextKind::PlainText,
            ],
        );

        self::assertSame(
            ['card' => ['title' => $tag, 'text' => $tag, 'note' => '5']],
            $replaced,
        );
        self::assertSame(
            [[WrongUse::ConflictingTextKinds, ["\$['card']"]]],
            $this->notification->wrongUses(),
        );
    }

    /**
     * the query may have been to keep a string as written,
     * so no other string shows a value either
     */
    #[Test]
    public function replacesNothingAndNotesAQueryOutsideItsGrammar(): void
    {
        $tag = InMemorySource::tag('n');
        $data = ['title' => $tag, 'note' => $tag];

        $replaced = $this->replace($data, TextKind::PlainText, [
            '$[?@.title]' => TextKind::Verbatim,
        ]);

        self::assertSame($data, $replaced);
        self::assertSame(
            [[WrongUse::UnsupportedQuery, ['$[?@.title]']]],
            $this->notification->wrongUses(),
        );
    }

    #[Test]
    public function replacesNothingAndNotesEachEntryThatIsNoKindUnderAQuery(
    ): void {
        $tag = InMemorySource::tag('n');
        $data = ['title' => $tag, 'note' => $tag];

        $replaced = $this->replace($data, TextKind::PlainText, [
            0 => TextKind::PlainText,
            '$.title' => 'plain_text',
        ]);

        self::assertSame($data, $replaced);
        self::assertSame(
            [
                [WrongUse::InvalidTextKindsEntry, ['int', TextKind::class]],
                [WrongUse::InvalidTextKindsEntry, ['$.title', 'string']],
            ],
            $this->notification->wrongUses(),
        );
    }

    #[Test]
    public function keepsAndNotesAnOpaqueValueAndReplacesTheRest(): void
    {
        $date = new \DateTimeImmutable('2026-01-01');
        $data = ['date' => $date, 'title' => InMemorySource::tag('n')];

        $replaced = $this->replace($data, TextKind::PlainText, []);

        self::assertSame(['date' => $date, 'title' => '5'], $replaced);
        self::assertSame(
            [[
                WrongUse::OpaqueValue,
                ["\$['date']", \DateTimeImmutable::class],
            ]],
            $this->notification->wrongUses(),
        );
    }

    #[Test]
    public function givesBackAndNotesDataThatIsAnOpaqueValue(): void
    {
        $date = new \DateTimeImmutable('2026-01-01');

        self::assertSame($date, $this->replace($date, TextKind::Html, []));
        self::assertSame(
            [[WrongUse::OpaqueValue, ['$', \DateTimeImmutable::class]]],
            $this->notification->wrongUses(),
        );
    }

    #[Test]
    public function keepsWithoutANoteAnOpaqueValueSelectedAsVerbatim(
    ): void {
        $date = new \DateTimeImmutable('2026-01-01');
        $data = ['date' => $date, 'title' => InMemorySource::tag('n')];

        $replaced = $this->replace($data, TextKind::PlainText, [
            '$.date' => TextKind::Verbatim,
        ]);

        self::assertSame(['date' => $date, 'title' => '5'], $replaced);
        self::assertSame([], $this->notification->wrongUses());
    }

    #[Test]
    public function notesAnOpaqueValueThatAQuerySelectsInVerbatimData(): void
    {
        $date = new \DateTimeImmutable('2026-01-01');

        $replaced = $this->replace(
            ['date' => $date, 'other' => $date],
            TextKind::Verbatim,
            ['$.date' => TextKind::PlainText],
        );

        self::assertSame(['date' => $date, 'other' => $date], $replaced);
        self::assertSame(
            [[
                WrongUse::OpaqueValue,
                ["\$['date']", \DateTimeImmutable::class],
            ]],
            $this->notification->wrongUses(),
        );
    }

    /**
     * the strings of an object that holds itself never end,
     * so a query does not follow it inside itself either
     */
    #[Test]
    public function notesAnObjectInsideItselfWhereAQueryLeadsThroughIt(): void
    {
        $pet = new \stdClass();
        $pet->name = InMemorySource::tag('n');
        $pet->self = $pet;

        $replaced = $this->replace($pet, TextKind::Verbatim, [
            '$.self.name' => TextKind::PlainText,
        ]);

        self::assertSame($pet, $replaced);
        self::assertSame(
            [[WrongUse::RecursiveValue, ["\$['self']"]]],
            $this->notification->wrongUses(),
        );
    }

    /**
     * in verbatim data an opaque value is noted once,
     * however many queries select in it;
     * one that no query selects in is not noted
     */
    #[Test]
    public function notesOnceAnOpaqueValueThatQueriesSelectIn(): void
    {
        $date = new \DateTimeImmutable('2026-01-01');
        $data = [
            'date' => $date,
            'other' => $date,
            'title' => InMemorySource::tag('n'),
        ];

        $replaced = $this->replace($data, TextKind::Verbatim, [
            '$.date.label' => TextKind::PlainText,
            "\$['date'].*" => TextKind::PlainText,
            '$.title' => TextKind::PlainText,
        ]);

        self::assertSame(
            ['date' => $date, 'other' => $date, 'title' => '5'],
            $replaced,
        );
        self::assertSame(
            [[
                WrongUse::OpaqueValue,
                ["\$['date']", \DateTimeImmutable::class],
            ]],
            $this->notification->wrongUses(),
        );
    }

    #[Test]
    public function notesWhereAnObjectStandsInsideItselfAndReplacesTheRest(
    ): void {
        $pet = new \stdClass();
        $pet->name = InMemorySource::tag('n');
        $pet->self = $pet;

        $replaced = $this->replace($pet, TextKind::PlainText, []);

        self::assertInstanceOf(\stdClass::class, $replaced);
        self::assertSame('5', $replaced->name);
        self::assertSame(InMemorySource::tag('n'), $pet->name);
        self::assertSame(
            [[WrongUse::RecursiveValue, ["\$['self']"]]],
            $this->notification->wrongUses(),
        );
    }

    /**
     * an array holds itself through a reference,
     * and stands inside itself one level below the copy that is the data
     */
    #[Test]
    public function notesWhereAnArrayStandsInsideItselfAndReplacesTheRest(
    ): void {
        $pet = ['name' => InMemorySource::tag('n')];
        $pet['self'] = &$pet;

        $replaced = $this->replace($pet, TextKind::PlainText, []);

        self::assertIsArray($replaced);
        self::assertSame('5', $replaced['name']);
        self::assertSame(InMemorySource::tag('n'), $pet['name']);
        self::assertSame(
            [[WrongUse::RecursiveValue, ["\$['self']['self']"]]],
            $this->notification->wrongUses(),
        );
    }

    #[Test]
    public function keepsWithoutANoteAValueInsideItselfSelectedAsVerbatim(
    ): void {
        $pet = new \stdClass();
        $pet->name = InMemorySource::tag('n');
        $pet->self = $pet;

        $replaced = $this->replace($pet, TextKind::PlainText, [
            '$.self' => TextKind::Verbatim,
        ]);

        self::assertInstanceOf(\stdClass::class, $replaced);
        self::assertSame('5', $replaced->name);
        self::assertSame([], $this->notification->wrongUses());
    }

    #[Test]
    public function keepsTheDataInARequestThatKeepsTheTags(): void
    {
        add_filter('zminna_keeps_tags', '__return_true');
        $data = ['title' => InMemorySource::tag('n')];

        self::assertSame(
            $data,
            $this->replace($data, TextKind::PlainText, []),
        );
        self::assertSame([], $this->source->lookups);
    }

    /**
     * the data with its tags replaced by its kind and one set of kinds,
     * its wrong uses noted in the notification of the test
     *
     * @param array<mixed> $textKinds
     */
    private function replace(
        mixed $data,
        TextKind $textKind,
        array $textKinds,
    ): mixed {
        return (self::replaceInData())(
            $data,
            $this->notification,
            $textKind,
            $textKinds,
        );
    }

    private static function replaceInData(): ReplaceTags
    {
        $reader = self::reader();
        $replacer = self::replacer($reader);

        return new ReplaceTags(
            new DataTexts($replacer, $reader),
            $replacer,
            self::placeholders(),
        );
    }
}
