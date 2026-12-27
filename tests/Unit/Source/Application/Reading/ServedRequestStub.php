<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Application\Reading;

use Polunich\Zminna\Source\Application\Reading\ServedRequest;

/**
 * a request without a query, unless a test gives it one
 */
final class ServedRequestStub implements ServedRequest
{
    /**
     * @var array<string, string>
     */
    public array $queryParameters = [];

    public function queryParameters(): array
    {
        return $this->queryParameters;
    }
}
