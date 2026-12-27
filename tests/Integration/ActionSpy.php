<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration;

/**
 * records the arguments of each call of the hooks it is added to
 */
final class ActionSpy
{
    /**
     * @var list<list<mixed>>
     */
    public array $calls = [];

    public function record(mixed ...$arguments): void
    {
        $this->calls[] = array_values($arguments);
    }
}
