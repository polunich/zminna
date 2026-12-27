<?php

declare(strict_types=1);

namespace Polunich\Zminna\Shared\Application;

/**
 * an object that holds what a request remembers,
 * up to the next flush of the cache of WordPress:
 * the first call after a flush makes an empty one
 *
 * @internal
 *
 * @template T of object
 */
final class RuntimeCachedObject
{
    /**
     * @var T|null
     */
    private ?object $object = null;

    /**
     * the time of the flush that the object was made after
     */
    private string $flushTime = '';

    /**
     * @param \Closure(): T $make makes an empty object
     */
    public function __construct(
        private readonly RuntimeCache $runtimeCache,
        private readonly \Closure $make,
    ) {}

    /**
     * the object of the time since the last flush.
     * a flush replaces it with another one:
     * what is written into a kept one after that is lost
     *
     * @return T
     */
    public function current(): object
    {
        $flushTime = $this->runtimeCache->lastFlushTime();

        if ($this->object === null || $flushTime !== $this->flushTime) {
            $this->object = ($this->make)();
            $this->flushTime = $flushTime;
        }

        return $this->object;
    }
}
