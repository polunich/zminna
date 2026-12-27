<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Shared\Presentation\RestApi;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Shared\Presentation\RestApi\EndpointContainer;
use Polunich\Zminna\Shared\Presentation\RestApi\EntryNotFoundException;
use Psr\Container\NotFoundExceptionInterface;

final class EndpointContainerTest extends TestCase
{
    #[Test]
    public function givesEachObjectByItsClass(): void
    {
        $object = new \ArrayObject();
        $other = new \SplStack();
        $objects = new EndpointContainer($object, $other);

        self::assertSame(
            [true, $object, $other],
            [
                $objects->has(\ArrayObject::class),
                $objects->get(\ArrayObject::class),
                $objects->get(\SplStack::class),
            ],
        );
    }

    /**
     * an object is found by its own class, not by a parent of it
     */
    #[Test]
    public function holdsNoObjectOfAnotherClass(): void
    {
        $objects = new EndpointContainer(new \SplStack());

        self::assertFalse($objects->has(\SplDoublyLinkedList::class));
        $this->expectException(NotFoundExceptionInterface::class);
        $this->expectExceptionMessage(
            'no handler or permission of a route is of the class'
            . ' "SplDoublyLinkedList".',
        );

        $objects->get(\SplDoublyLinkedList::class);
    }

    #[Test]
    public function throwsAMissingRouteObjectException(): void
    {
        $this->expectException(EntryNotFoundException::class);

        (new EndpointContainer())->get(\ArrayObject::class);
    }
}
