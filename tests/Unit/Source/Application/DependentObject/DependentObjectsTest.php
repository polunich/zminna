<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Application\DependentObject;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Source\Application\DependentObject\DependentObjects;
use Polunich\Zminna\Source\Domain\Object\ObjectType;
use Polunich\Zminna\Source\Domain\Object\PostChange;

final class DependentObjectsTest extends TestCase
{
    /**
     * an attachment of an attachment takes the status of the post as well,
     * which decides whether a visitor sees its comments
     */
    #[Test]
    public function findsWhatDependsOnTheAttachmentsOfAPostToo(): void
    {
        $dependentObjects = new DependentObjects(new DirectDependentsFake(
            [1 => [2, 3], 3 => [4], 5 => [6]],
            [1 => [10], 2 => [20, 21], 4 => [40], 5 => [50]],
        ));

        $ids = self::idsByType(
            $dependentObjects->ids(PostChange::ofInheritedStatus([1])),
        );

        self::assertSame(
            ['post' => [2, 3, 4], 'comment' => [10, 20, 21, 40]],
            $ids,
        );
    }

    /**
     * @return iterable<string, array{array<int, list<int>>, list<int>}>
     */
    public static function loops(): iterable
    {
        yield 'of the post itself' => [[1 => [2], 2 => [1]], [2]];
        yield 'of its attachments' => [[1 => [2], 2 => [3], 3 => [2]], [2, 3]];
    }

    /**
     * the media library attaches media through SQL,
     * which lets a loop of parents through
     *
     * @param array<int, list<int>> $attachmentIds by the ID of their parent
     * @param list<int> $found
     */
    #[Test]
    #[DataProvider('loops')]
    public function findsEachAttachmentOfALoopOnce(
        array $attachmentIds,
        array $found,
    ): void {
        $dependentObjects = new DependentObjects(
            new DirectDependentsFake($attachmentIds),
        );

        $ids = self::idsByType(
            $dependentObjects->ids(PostChange::ofInheritedStatus([1])),
        );

        self::assertSame($found, $ids['post']);
    }

    /**
     * @param iterable<ObjectType, iterable<int>> $dependents
     *
     * @return array<string, list<int>> by the value of the type
     */
    private static function idsByType(iterable $dependents): array
    {
        $idsByType = [];

        foreach ($dependents as $type => $ids) {
            $idsByType[$type->value] = [
                ...$idsByType[$type->value] ?? [],
                ...iterator_to_array($ids, false),
            ];
        }

        return $idsByType;
    }
}
