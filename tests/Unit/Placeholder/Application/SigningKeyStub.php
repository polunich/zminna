<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Placeholder\Application;

use Polunich\Zminna\Placeholder\Application\SigningKey;

final class SigningKeyStub implements SigningKey
{
    public function __construct(
        private readonly string $bytes = 'the key of a site',
        public bool $isAvailable = true,
    ) {}

    public function isAvailable(): bool
    {
        return $this->isAvailable;
    }

    public function bytes(): string
    {
        return $this->bytes;
    }
}
