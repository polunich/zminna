<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Shared\Application;

use Polunich\Zminna\Shared\Application\RuntimeCache;

/**
 * tells what a test says of the last flush of the cache
 */
final class RuntimeCacheStub implements RuntimeCache
{
    public string $lastFlushTime = '0.25 1';

    public function lastFlushTime(): string
    {
        return $this->lastFlushTime;
    }
}
