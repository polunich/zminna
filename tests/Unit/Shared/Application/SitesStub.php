<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Shared\Application;

use Polunich\Zminna\Shared\Application\Sites;

/**
 * the first site of a network, which also serves the request,
 * unless a test sets others
 */
final class SitesStub implements Sites
{
    public int $currentId = 1;

    public int $servingId = 1;

    public function currentId(): int
    {
        return $this->currentId;
    }

    public function servingId(): int
    {
        return $this->servingId;
    }

    public function has(int $id): bool
    {
        return $id > 0;
    }

    public function within(int $id, \Closure $operation): mixed
    {
        $formerId = $this->currentId;
        $this->currentId = $id;

        try {
            return $operation();
        } finally {
            $this->currentId = $formerId;
        }
    }
}
