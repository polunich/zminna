<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Shared\Application;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Shared\Application\RecursionGuard;

final class RecursionGuardTest extends TestCase
{
    private RecursionGuard $guard;

    protected function setUp(): void
    {
        $this->guard = new RecursionGuard();
    }

    #[Test]
    public function givesWhatTheCallGives(): void
    {
        self::assertSame('answer', $this->call('read'));
    }

    #[Test]
    public function givesTheOtherAnswerToACallInsideItself(): void
    {
        $answer = $this->call('read', fn(): string => $this->call('read'));

        self::assertSame('inside itself', $answer);
    }

    #[Test]
    public function runsACallOfAnotherKeyInsideTheCall(): void
    {
        $answer = $this->call('read', fn(): string => $this->call('filter'));

        self::assertSame('answer', $answer);
    }

    #[Test]
    public function runsTheCallAgainOnceItHasEnded(): void
    {
        $this->call('read');

        self::assertSame('answer', $this->call('read'));
    }

    #[Test]
    public function runsTheCallAgainOnceItHasThrown(): void
    {
        try {
            $this->call(
                'read',
                static fn(): never => throw new \RuntimeException('stopped.'),
            );
            self::fail('the call did not throw.');
        } catch (\RuntimeException) {
        }

        self::assertSame('answer', $this->call('read'));
    }

    /**
     * the parts of a page may wait for one value, each in a fiber of its own:
     * a call that waits is not around the one that runs meanwhile
     */
    #[Test]
    public function runsACallBesideOneThatWaitsInAnotherFiber(): void
    {
        $waiting = new \Fiber(fn(): string => $this->call(
            'read',
            static function (): string {
                \Fiber::suspend();

                return 'answer after the wait';
            },
        ));
        $waiting->start();

        $outside = $this->call('read');
        $beside = new \Fiber(fn(): string => $this->call('read'));
        $beside->start();
        $waiting->resume();

        self::assertSame('answer', $outside);
        self::assertSame('answer', $beside->getReturn());
        self::assertSame('answer after the wait', $waiting->getReturn());
    }

    #[Test]
    public function givesTheOtherAnswerToACallInsideItselfInAFiber(): void
    {
        $fiber = new \Fiber(fn(): string => $this->call(
            'read',
            function (): string {
                \Fiber::suspend();

                return $this->call('read');
            },
        ));
        $fiber->start();
        $this->call('read');
        $fiber->resume();

        self::assertSame('inside itself', $fiber->getReturn());
    }

    /**
     * code may wait for a task that makes the same call in a fiber of its own,
     * which starts the next one, and so without an end
     */
    #[Test]
    public function endsTheCallsThatStartOneFiberAfterAnother(): void
    {
        $answer = $this->callInFiberAfterFiber();

        self::assertSame('inside itself', $answer);
        self::assertSame('answer', $this->call('read'));
    }

    /**
     * as the parts of a long page whose fibers wait for one value
     */
    #[Test]
    public function runsTheCallInManyFibersAtOnce(): void
    {
        $fibers = array_map(
            fn(): \Fiber => new \Fiber(fn(): string => $this->call(
                'read',
                static function (): string {
                    \Fiber::suspend();

                    return 'answer';
                },
            )),
            range(1, 50),
        );

        foreach ($fibers as $fiber) {
            $fiber->start();
        }

        foreach ($fibers as $fiber) {
            $fiber->resume();
        }

        self::assertSame(
            array_fill(0, 50, 'answer'),
            array_map(
                static fn(\Fiber $fiber): mixed => $fiber->getReturn(),
                $fibers,
            ),
        );
    }

    /**
     * makes the call, which makes it again in a fiber of its own
     */
    private function callInFiberAfterFiber(): string
    {
        return $this->call('read', function (): string {
            $fiber = new \Fiber($this->callInFiberAfterFiber(...));
            $fiber->start();
            $answer = $fiber->getReturn();
            self::assertIsString($answer);

            return $answer;
        });
    }

    /**
     * what the guard gives for the call,
     * by default one that returns `answer`
     *
     * @param (\Closure(): string)|null $call
     */
    private function call(string $key, ?\Closure $call = null): string
    {
        return $this->guard->call(
            $key,
            $call ?? static fn(): string => 'answer',
            static fn(): string => 'inside itself',
        );
    }
}
