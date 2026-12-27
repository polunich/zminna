<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Infrastructure\Object;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Source\Domain\Object\ObjectType;
use Polunich\Zminna\Source\Infrastructure\Object\Comments;
use Polunich\Zminna\Source\Infrastructure\Object\Posts;
use Polunich\Zminna\Source\Infrastructure\Object\Terms;
use Polunich\Zminna\Source\Infrastructure\Object\Users;

final class WordPressObjectsTest extends WordPressObjectsTestCase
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
    public function showsAMetaKeyRegisteredForTheRestApi(ObjectType $type): void
    {
        register_meta($type->value, 'zminna_shown', [
            'type' => 'string',
            'show_in_rest' => true,
        ]);
        register_meta($type->value, 'zminna_hidden', ['type' => 'string']);

        self::assertTrue(self::shows($type, 'zminna_shown'));
        self::assertFalse(self::shows($type, 'zminna_hidden'));
        self::assertFalse(self::shows($type, 'zminna_missing'));
    }

    /**
     * what `showsMeta()` gives for the meta key of a new object of the type
     */
    private static function shows(ObjectType $type, string $key): bool
    {
        return match ($type) {
            ObjectType::Post => (new Posts())->showsMeta(
                self::post(self::factory()->post->create()),
                $key,
            ),
            ObjectType::Term => (new Terms())->showsMeta(
                self::term(self::factory()->term->create()),
                $key,
            ),
            ObjectType::Comment => (new Comments())->showsMeta(
                self::comment(self::factory()->post->create()),
                $key,
            ),
            ObjectType::User => (new Users())->showsMeta(
                self::user(self::factory()->user->create()),
                $key,
            ),
        };
    }
}
