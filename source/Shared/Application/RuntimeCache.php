<?php

declare(strict_types=1);

namespace Polunich\Zminna\Shared\Application;

/**
 * the cache that WordPress keeps in the memory of the process.
 * code that runs for long flushes it between the parts of its work,
 * to free the memory and to read anew what other processes changed
 *
 * @internal
 */
interface RuntimeCache
{
    /**
     * the time at which the last flush of the cache was noticed,
     * or that of the first call where none came before it:
     * two calls give the same time unless the cache was flushed between them
     */
    public function lastFlushTime(): string;
}
