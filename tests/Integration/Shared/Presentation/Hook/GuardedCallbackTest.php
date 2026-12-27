<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Shared\Presentation\Hook;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Shared\Presentation\Hook\GuardedCallback;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

final class GuardedCallbackTest extends WordPressTestCase
{
    #[Test]
    public function runsACallbackAfterOneThatRemovedItself(): void
    {
        self::addCallbackThatRemovesItself('test_hook', 5);
        GuardedCallback::add(
            'test_hook',
            static fn(string $text): string => "{$text} guarded",
            10,
        );

        self::assertSame('t guarded', apply_filters('test_hook', 't'));
    }

    #[Test]
    public function passesTheArgumentsThatTheCallbackAccepts(): void
    {
        GuardedCallback::add(
            'test_hook',
            static fn(string $text, string $subject): string
                => "{$text} of {$subject}",
            10,
            2,
        );

        self::assertSame('t of s', apply_filters('test_hook', 't', 's'));
    }

    /**
     * no priority stands before the first one
     */
    #[Test]
    public function addsACallbackOfTheFirstPriorityAlone(): void
    {
        GuardedCallback::add(
            'test_hook',
            static fn(string $text): string => "{$text} guarded",
            PHP_INT_MIN,
        );

        self::assertSame('t guarded', apply_filters('test_hook', 't'));
        self::assertSame([PHP_INT_MIN => 1], self::callbackCounts());
    }

    #[Test]
    public function standsOnceBeforeTheCallbacksOfOnePriority(): void
    {
        GuardedCallback::add('test_hook', '__return_true', 10);
        GuardedCallback::add('test_hook', '__return_false', 10);

        self::assertSame([9 => 1, 10 => 2], self::callbackCounts());
    }

    /**
     * the number of the callbacks of the hook of the tests, by the priority
     *
     * @return array<int, int>
     */
    private static function callbackCounts(): array
    {
        $hooks = $GLOBALS['wp_filter'];
        self::assertIsArray($hooks);
        $hook = $hooks['test_hook'] ?? null;
        self::assertInstanceOf(\WP_Hook::class, $hook);

        $counts = [];

        foreach ($hook->callbacks as $priority => $callbacks) {
            $counts[(int) $priority] = is_array($callbacks)
                ? count($callbacks)
                : 0;
        }

        return $counts;
    }
}
