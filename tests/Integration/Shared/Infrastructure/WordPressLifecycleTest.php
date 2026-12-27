<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Shared\Infrastructure;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Shared\Infrastructure\WordPressLifecycle;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

final class WordPressLifecycleTest extends WordPressTestCase
{
    #[Test]
    public function knowsThatInitHasEnded(): void
    {
        self::assertTrue((new WordPressLifecycle())->hasCompletedInit());
    }

    #[Test]
    public function knowsThatInitHasNotStarted(): void
    {
        self::rewindBeforeInit();

        self::assertFalse((new WordPressLifecycle())->hasCompletedInit());
    }

    /**
     * WordPress counts the action from its start,
     * while the callbacks after the current one have not run
     */
    #[Test]
    public function knowsThatInitIsStillRunning(): void
    {
        $hasCompleted = self::duringInit(
            static fn(): bool => (new WordPressLifecycle())->hasCompletedInit(),
        );

        self::assertFalse($hasCompleted);
    }
}
