<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Replacement\Presentation\Hook;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Replacement\Presentation\Hook\ChangedResponse;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

final class ChangedResponseTest extends WordPressTestCase
{
    #[Test]
    public function changesTheDataInACopyOfTheResponse(): void
    {
        $response = new \WP_REST_Response(
            ['title' => 't'],
            201,
            ['X-A' => 'a'],
        );

        $changed = ChangedResponse::of(
            $response,
            static fn(mixed $data): array => ['title' => 'changed'],
        );

        self::assertInstanceOf(\WP_REST_Response::class, $changed);
        self::assertNotSame($response, $changed);
        self::assertSame(
            [['title' => 'changed'], 201, ['X-A' => 'a']],
            [
                $changed->get_data(),
                $changed->get_status(),
                $changed->get_headers(),
            ],
        );
        self::assertSame(['title' => 't'], $response->get_data());
    }

    #[Test]
    public function makesAResponseOfTheChangedDataOfARoute(): void
    {
        $changed = ChangedResponse::of(
            ['title' => 't'],
            static fn(mixed $data): array => ['title' => 'changed'],
        );

        self::assertInstanceOf(\WP_REST_Response::class, $changed);
        self::assertSame(['title' => 'changed'], $changed->get_data());
    }

    /**
     * what a route returns whose data the change leaves as it is
     *
     * @return iterable<string, array{\Closure(): mixed}>
     */
    public static function unchanged(): iterable
    {
        yield 'a response' => [
            static fn(): \WP_REST_Response
                => new \WP_REST_Response(['title' => 't']),
        ];
        yield 'data' => [static fn(): array => ['title' => 't']];
    }

    /**
     * @param \Closure(): mixed $returned
     */
    #[Test]
    #[DataProvider('unchanged')]
    public function givesWhatTheRouteReturnedWhereTheChangeAltersNothing(
        \Closure $returned,
    ): void {
        $response = $returned();

        self::assertSame(
            $response,
            ChangedResponse::of(
                $response,
                static fn(mixed $data): mixed => $data,
            ),
        );
    }

    /**
     * what a route returns for an error
     *
     * @return iterable<string, array{\Closure(): mixed}>
     */
    public static function errors(): iterable
    {
        yield 'an error of WordPress' => [
            static fn(): \WP_Error => new \WP_Error('rest_forbidden', 'no.'),
        ];
        yield 'a response with the status of an error' => [
            static fn(): \WP_REST_Response
                => new \WP_REST_Response(['message' => 'no.'], 403),
        ];
    }

    /**
     * @param \Closure(): mixed $returned
     */
    #[Test]
    #[DataProvider('errors')]
    public function keepsAnError(\Closure $returned): void
    {
        $response = $returned();
        $isAsked = false;

        $changed = ChangedResponse::of(
            $response,
            static function () use (&$isAsked): string {
                $isAsked = true;

                return 'changed';
            },
        );

        self::assertSame($response, $changed);
        self::assertFalse($isAsked);
    }
}
