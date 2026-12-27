<?php

declare(strict_types=1);

namespace Polunich\Zminna\Shared\Presentation\RestApi;

use Polunich\Zminna\Shared\Domain\MessageValue;
use Psr\Container\ContainerInterface;

/**
 * the handlers and the permissions of the routes,
 * each by the name of its class, by which a route names it
 *
 * @internal
 */
final readonly class EndpointContainer implements ContainerInterface
{
    /**
     * @var array<string, object>
     */
    private array $objects;

    public function __construct(object ...$objects)
    {
        $byClass = [];

        foreach ($objects as $object) {
            $byClass[$object::class] = $object;
        }

        $this->objects = $byClass;
    }

    /**
     * @throws EntryNotFoundException when no object is of the class
     */
    public function get(string $id): object
    {
        if (!array_key_exists($id, $this->objects)) {
            throw new EntryNotFoundException(sprintf(
                'no handler or permission of a route is of the class %s.',
                json_encode($id, MessageValue::FLAGS),
            ));
        }

        return $this->objects[$id];
    }

    public function has(string $id): bool
    {
        return array_key_exists($id, $this->objects);
    }
}
