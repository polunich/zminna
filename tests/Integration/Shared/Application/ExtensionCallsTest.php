<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Shared\Application;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Tests\Extensions;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

final class ExtensionCallsTest extends WordPressTestCase
{
    #[Test]
    public function givesWhatTheCallGives(): void
    {
        self::assertSame(
            'answer',
            Extensions::calls()->make(static fn(): string => 'answer'),
        );
    }

    /**
     * the request goes on after the code of a plugin throws,
     * while WordPress keeps the filter whose callback threw as the current one
     */
    #[Test]
    public function leavesTheFilterAroundACallThatThrowsCurrent(): void
    {
        add_filter('test_of_extension', static function (): never {
            throw new \RuntimeException('thrown');
        });
        add_filter('test_around', static function (): string {
            try {
                Extensions::calls()->make(
                    static fn(): mixed
                        => apply_filters('test_of_extension', ''),
                );
            } catch (\RuntimeException) {
                // the current filter is read once the error is caught
            }

            return current_filter();
        });

        self::assertSame('test_around', apply_filters('test_around', ''));
    }
}
