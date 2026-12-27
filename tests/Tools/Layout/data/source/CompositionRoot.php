<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Layout\Data;

use Polunich\Zminna\Tests\Tools\Layout\Data\Source\Infrastructure\Platform;
use Polunich\Zminna\Tests\Tools\Layout\Data\Tag\Domain\Grammar;

final class CompositionRoot
{
    public function __construct(
        private ?Platform $platform = null,
        private ?Grammar $grammar = null,
    ) {}
}
