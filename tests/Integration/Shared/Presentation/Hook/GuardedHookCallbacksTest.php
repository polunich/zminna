<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Shared\Presentation\Hook;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Shared\Presentation\Hook\GuardedHookCallbacks;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

final class GuardedHookCallbacksTest extends WordPressTestCase
{
    #[Test]
    public function runsACallbackAtItsPriorityWithItsArguments(): void
    {
        $append = static fn(string $name): \Closure
            => static fn(string $text, string ...$others): string
                => "{$text} {$name}" . count($others);
        add_filter('test_hook', $append('other'), 20, 1);
        $callbacks = new GuardedHookCallbacks();

        $callbacks->add('test_hook', $append('late'), 30, 3);
        $callbacks->add('test_hook', $append('plain'));

        self::assertSame(
            't plain0 other0 late2',
            apply_filters('test_hook', 't', 'a', 'b'),
        );
    }

    /**
     * WordPress skips the callback after one that removed itself
     */
    #[Test]
    public function runsACallbackAfterOneThatRemovedItself(): void
    {
        self::addCallbackThatRemovesItself('test_hook', 5);

        (new GuardedHookCallbacks())->add(
            'test_hook',
            static fn(string $text): string => "{$text} guarded",
        );

        self::assertSame('t guarded', apply_filters('test_hook', 't'));
    }
}
