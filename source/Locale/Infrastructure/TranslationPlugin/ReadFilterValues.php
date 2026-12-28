<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Infrastructure\TranslationPlugin;

use Polunich\Zminna\Shared\Application\HookCallbacks;

/**
 * the values that filters of a translation plugin give
 * while objects are read, and not otherwise,
 * so that the plugin leaves the objects as WordPress stores them.
 * the callbacks run last, so that no other one of the plugin
 * brings its settings back
 *
 * @internal
 */
final class ReadFilterValues
{
    /**
     * how many reads are in progress, one inside another
     */
    private int $readCount = 0;

    /**
     * @param array<string, mixed> $values by the name of the filter
     */
    public function __construct(
        private readonly HookCallbacks $hookCallbacks,
        private readonly array $values,
    ) {}

    public function addHooks(): void
    {
        foreach ($this->values as $name => $value) {
            $this->hookCallbacks->add(
                $name,
                fn(mixed $given): mixed
                    => $this->readCount > 0 ? $value : $given,
                PHP_INT_MAX,
            );
        }
    }

    /**
     * what the read gives while the filters give the values
     *
     * @template T
     *
     * @param \Closure(): T $read
     *
     * @return T
     */
    public function during(\Closure $read): mixed
    {
        $this->readCount++;

        try {
            return $read();
        } finally {
            $this->readCount--;
        }
    }
}
