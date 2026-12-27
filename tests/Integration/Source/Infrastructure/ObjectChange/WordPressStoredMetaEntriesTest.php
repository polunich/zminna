<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Infrastructure\ObjectChange;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Source\Domain\Object\ObjectType;
use Polunich\Zminna\Source\Infrastructure\ObjectChange\WordPressStoredMetaEntries;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

final class WordPressStoredMetaEntriesTest extends WordPressTestCase
{
    /**
     * @return iterable<string, array{ObjectType}>
     */
    public static function types(): iterable
    {
        foreach (ObjectType::cases() as $type) {
            yield $type->value => [$type];
        }
    }

    #[Test]
    #[DataProvider('types')]
    public function givesTheObjectAndTheKeyOfAMeta(ObjectType $type): void
    {
        $metaId = add_metadata($type->value, 5, 'zminna_quantity', '10');
        self::assertIsInt($metaId);

        self::assertSame(
            ['objectId' => 5, 'key' => 'zminna_quantity'],
            (new WordPressStoredMetaEntries())->fields($type, $metaId),
        );
        self::assertNull(
            (new WordPressStoredMetaEntries())->fields($type, $metaId + 1),
        );
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function rowsOfAnotherShape(): iterable
    {
        yield 'row that is no object' => [
            ['meta_key' => 'zminna_quantity', 'post_id' => '5'],
        ];
        yield 'row without a key' => [(object) ['post_id' => '5']];
        yield 'row without its object' => [
            (object) ['meta_key' => 'zminna_quantity'],
        ];
        yield 'key that is no text' => [
            (object) ['meta_key' => 7, 'post_id' => '5'],
        ];
        yield 'ID of the object that is no number' => [
            (object) ['meta_key' => 'zminna_quantity', 'post_id' => 'five'],
        ];
    }

    /**
     * a plugin may answer for a meta in place of the database,
     * through the filter of `get_metadata_by_mid()`, with any value
     */
    #[Test]
    #[DataProvider('rowsOfAnotherShape')]
    public function givesNoFieldsOfARowOfAnotherShape(mixed $row): void
    {
        add_filter('get_post_metadata_by_mid', static fn(): mixed => $row);

        self::assertNull(
            (new WordPressStoredMetaEntries())->fields(ObjectType::Post, 1),
        );
    }
}
