<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit;

use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\CompositionRoot;

final class CompositionRootTest extends TestCase
{
    /**
     * the test runs in a process of its own,
     * where no composition has added its hooks
     */
    #[Test]
    #[RunInSeparateProcess]
    public function hasNoServiceBeforeItAddsItsHooks(): void
    {
        $this->expectException(\LogicException::class);

        CompositionRoot::zminna();
    }
}
