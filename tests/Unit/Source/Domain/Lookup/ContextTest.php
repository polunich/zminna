<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Domain\Lookup;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\PageLocale;
use Polunich\Zminna\Source\Domain\Lookup\Context;

final class ContextTest extends TestCase
{
    #[Test]
    public function givesItsLocaleAndItsRequestData(): void
    {
        $requestData = [
            'status' => 'available',
            'quantity' => 2,
            'complete' => true,
        ];

        $pageLocale = new PageLocale(
            Locale::fromIdentifier('de-DE'),
            isLoadedByWordPress: false,
        );

        $context = new Context($pageLocale, $requestData);

        self::assertSame($pageLocale, $context->pageLocale());
        self::assertSame($requestData, $context->requestData());
    }

    #[Test]
    public function hasNoRequestDataUnlessGiven(): void
    {
        $context = new Context(
            new PageLocale(
                Locale::fromIdentifier('uk'),
                isLoadedByWordPress: true,
            ),
        );

        self::assertSame([], $context->requestData());
    }

    /**
     * @return iterable<string, array{array<mixed>, string}>
     */
    public static function wrongRequestData(): iterable
    {
        yield 'an integer key of request data' => [
            [5 => 'available'],
            'the request data hold a value of type "string" under the "int"'
            . ' key 5.'
            . ' each value must be a scalar under a string key.',
        ];
        yield 'an array in the request data' => [
            ['status' => ['available']],
            'the request data hold a value of type "array" under the "string"'
            . ' key "status".'
            . ' each value must be a scalar under a string key.',
        ];
        yield 'null in the request data' => [
            ['status' => null],
            'the request data hold a value of type "null" under the "string"'
            . ' key "status".'
            . ' each value must be a scalar under a string key.',
        ];
        yield 'markup in a key of request data' => [
            ['<b>status</b>' => null],
            'the request data hold a value of type "null" under the "string"'
            . ' key "\u003Cb\u003Estatus\u003C/b\u003E".'
            . ' each value must be a scalar under a string key.',
        ];
    }

    /**
     * @param array<mixed> $requestData
     */
    #[Test]
    #[DataProvider('wrongRequestData')]
    public function refusesRequestDataOfTheWrongType(
        array $requestData,
        string $message,
    ): void {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        new Context(
            new PageLocale(
                Locale::fromIdentifier('uk'),
                isLoadedByWordPress: true,
            ),
            // @phpstan-ignore argument.type (request data of the wrong type)
            $requestData,
        );
    }
}
