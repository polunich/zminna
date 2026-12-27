<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Shared\Application;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Shared\Application\RuntimeCachedObject;

final class RuntimeCachedObjectTest extends TestCase
{
    #[Test]
    public function givesOneObjectUntilTheCacheIsFlushed(): void
    {
        $runtimeCache = new RuntimeCacheStub();
        $object = new RuntimeCachedObject(
            $runtimeCache,
            static fn(): \ArrayObject => new \ArrayObject(),
        );
        $first = $object->current();
        $same = $object->current();

        $runtimeCache->lastFlushTime = '0.5 2';
        $second = $object->current();

        self::assertSame($first, $same);
        self::assertNotSame($first, $second);
        self::assertSame($second, $object->current());
    }

    /**
     * most requests need none of what they could remember
     */
    #[Test]
    public function makesTheObjectOnceItIsAskedFor(): void
    {
        /** @var \ArrayObject<int, string> $made */
        $made = new \ArrayObject();
        $object = new RuntimeCachedObject(
            new RuntimeCacheStub(),
            static function () use ($made): \stdClass {
                $made->append('object');

                return new \stdClass();
            },
        );
        $countBefore = $made->count();

        $object->current();

        self::assertSame(0, $countBefore);
        self::assertCount(1, $made);
    }
}
