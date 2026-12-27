<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Shared\Infrastructure;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Shared\Infrastructure\WordPressCurrentHooks;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

final class WordPressCurrentHooksTest extends WordPressTestCase
{
    #[Test]
    public function givesWhatTheCallGives(): void
    {
        $given = (new WordPressCurrentHooks())->unwindOnThrow(
            static fn(): string => 'answer',
        );

        self::assertSame('answer', $given);
    }

    #[Test]
    public function passesOnWhatTheCallThrows(): void
    {
        $this->expectExceptionObject(new \RuntimeException('thrown'));

        (new WordPressCurrentHooks())->unwindOnThrow(
            static function (): never {
                throw new \RuntimeException('thrown');
            },
        );
    }

    /**
     * WordPress leaves both filters in `$wp_current_filter`:
     * the one whose callback threw, and the one around it
     */
    #[Test]
    public function takesTheHooksOfACallThatThrowsOffTheStack(): void
    {
        add_filter('test_innermost', static function (): never {
            throw new \RuntimeException('thrown');
        });
        add_filter(
            'test_inner',
            static fn(string $text): mixed
                => apply_filters('test_innermost', $text),
        );
        add_filter('test_outer', static function (): mixed {
            try {
                (new WordPressCurrentHooks())->unwindOnThrow(
                    static fn(): mixed => apply_filters('test_inner', ''),
                );
            } catch (\RuntimeException) {
                // the stack is read once the error is caught
            }

            return $GLOBALS['wp_current_filter'];
        });

        self::assertSame(['test_outer'], apply_filters('test_outer', ''));
    }

    /**
     * a hook that still runs elsewhere, as in another fiber, stays
     */
    #[Test]
    public function leavesTheStackOfACallThatReturns(): void
    {
        (new WordPressCurrentHooks())->unwindOnThrow(
            static function (): void {
                $GLOBALS['wp_current_filter'] = ['test_still_running'];
            },
        );

        self::assertSame(
            ['test_still_running'],
            $GLOBALS['wp_current_filter'],
        );
    }
}
