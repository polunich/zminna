<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Application\TagDisplay;

use Polunich\Zminna\Replacement\Application\TagDisplay\ServedRequest;

/**
 * a request for a page of the site, unless a test sets it otherwise
 */
final class ServedRequestStub implements ServedRequest
{
    public bool $isForTheAdmin = false;

    public function isForTheAdmin(): bool
    {
        return $this->isForTheAdmin;
    }
}
