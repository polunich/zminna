<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Locale\Infrastructure\PluginFunction;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Locale\Infrastructure\PluginFunction\GlobalFunctions;

final class GlobalFunctionsTest extends TestCase
{
    #[Test]
    public function hasTheFunctionsAndStaticMethodsThatPhpHolds(): void
    {
        $functions = new GlobalFunctions();

        self::assertTrue($functions->has('str_pad'));
        self::assertTrue(
            $functions->has('DateTimeImmutable::createFromFormat'),
        );
        self::assertFalse($functions->has('zminna_test_undeclared'));
        self::assertFalse($functions->has('DateTimeImmutable::undeclared'));
    }

    #[Test]
    public function callsAFunctionOrAStaticMethodWithTheArguments(): void
    {
        $functions = new GlobalFunctions();
        $date = $functions->call(
            'DateTimeImmutable::createFromFormat',
            '!Y-m-d',
            '2026-03-01',
        );

        self::assertSame('ab--', $functions->call('str_pad', 'ab', 4, '-'));
        self::assertInstanceOf(\DateTimeImmutable::class, $date);
        self::assertSame('2026-03-01', $date->format('Y-m-d'));
    }

    #[Test]
    public function refusesToCallAnUndeclaredFunction(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(
            'the function "zminna_test_undeclared" is called, but no active'
                . ' plugin declares it.',
        );

        (new GlobalFunctions())->call('zminna_test_undeclared');
    }
}
