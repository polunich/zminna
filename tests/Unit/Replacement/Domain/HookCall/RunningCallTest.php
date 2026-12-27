<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Domain\HookCall;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Replacement\Domain\HookCall\RunningCall;

final class RunningCallTest extends TestCase
{
    #[Test]
    public function isACallOfTheFilterThatItNames(): void
    {
        $call = new RunningCall('the_title', 1, null);

        self::assertTrue($call->isOf('the_title'));
        self::assertFalse($call->isOf('the_content'));
    }

    /**
     * code may run the callbacks of a filter without its name
     */
    #[Test]
    public function mayBeACallOfAnyFilterWithoutAName(): void
    {
        self::assertTrue((new RunningCall(null, 1, null))->isOf('the_title'));
    }
}
