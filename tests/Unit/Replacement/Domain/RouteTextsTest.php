<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Domain;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Replacement\Domain\RouteTexts;
use Polunich\Zminna\Replacement\Domain\TextKind;

final class RouteTextsTest extends TestCase
{
    private const ROUTE = '/wp/v2/posts/(?P<id>[\d]+)';

    #[Test]
    public function keepsTheRouteAndTheKinds(): void
    {
        $textKinds = [
            '$.meta.note' => TextKind::PlainText,
            '$.meta.link' => TextKind::Verbatim,
        ];
        $routeTexts = new RouteTexts(self::ROUTE, $textKinds);

        self::assertSame(self::ROUTE, $routeTexts->route());
        self::assertSame($textKinds, $routeTexts->textKinds());
    }

    #[Test]
    public function takesARouteWithoutKinds(): void
    {
        self::assertSame([], (new RouteTexts(self::ROUTE, []))->textKinds());
    }

    /**
     * WordPress registers every route with a `/` before its namespace
     *
     * @return iterable<string, array{string, array<mixed>, string}>
     */
    public static function wrongArguments(): iterable
    {
        yield 'no route' => [
            '',
            [],
            '"" is not a route of the REST API as WordPress registers it,'
                . ' which starts with "/".',
        ];
        yield 'a route without its slash' => [
            'wp/v2/posts',
            [],
            '"wp/v2/posts" is not a route of the REST API as WordPress'
                . ' registers it, which starts with "/".',
        ];
        yield 'a key that is no string' => [
            '/a/v1/b',
            [TextKind::Html],
            'the texts of the route "/a/v1/b" name 0, which is no JSONPath'
                . ' of RFC 9535 that selects by names, indices and wildcards'
                . ' alone; "$.title" is one.',
        ];
        yield 'a slice' => [
            '/a/v1/b',
            ['$[0:2]' => TextKind::Html],
            'the texts of the route "/a/v1/b" name "$[0:2]", which is no'
                . ' JSONPath of RFC 9535 that selects by names, indices and'
                . ' wildcards alone; "$.title" is one.',
        ];
        yield 'a value that is no kind' => [
            '/a/v1/b',
            ['$.title' => 'html'],
            'the texts of the route "/a/v1/b" hold a value of type "string"'
                . ' under "$.title", not TextKind.',
        ];
    }

    /**
     * @param array<mixed> $textKinds
     */
    #[Test]
    #[DataProvider('wrongArguments')]
    public function refusesARouteOrKindsThatWordPressAndJsonPathDoNotKnow(
        string $route,
        array $textKinds,
        string $message,
    ): void {
        $this->expectExceptionObject(new \InvalidArgumentException($message));

        // @phpstan-ignore argument.type (the test breaks the contract)
        new RouteTexts($route, $textKinds);
    }
}
