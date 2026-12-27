<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Locale\Presentation\Hook;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Presentation\Hook\VaryHeaderCallbacks;
use Polunich\Zminna\Tests\Extensions;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;
use Polunich\Zminna\Tests\Unit\Locale\Application\TranslationPlugin\HeaderTranslationPluginStub;

final class VaryHeaderCallbacksTest extends WordPressTestCase
{
    /**
     * @return iterable<string, array{
     *     array<string, string>,
     *     array<string, string>,
     * }>
     */
    public static function pageHeaders(): iterable
    {
        yield 'no Vary' => [
            ['Content-Type' => 'text/html'],
            ['Content-Type' => 'text/html', 'Vary' => 'X-Acme-Lang'],
        ];
        yield 'Vary of another header' => [
            ['vary' => 'Accept-Encoding'],
            ['vary' => 'Accept-Encoding, X-Acme-Lang'],
        ];
        yield 'Vary of the header already' => [
            ['Vary' => 'Accept-Encoding, x-acme-lang'],
            ['Vary' => 'Accept-Encoding, x-acme-lang'],
        ];
        yield 'Vary of every header' => [['Vary' => '*'], ['Vary' => '*']];
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, string> $varied
     */
    #[Test]
    #[DataProvider('pageHeaders')]
    public function namesTheHeaderOfTheLocaleInTheVaryOfAPage(
        array $headers,
        array $varied,
    ): void {
        self::varyHeader()->addHooks();

        self::assertSame($varied, apply_filters('wp_headers', $headers));
    }

    #[Test]
    public function namesTheHeaderOfTheLocaleInTheVaryOfTheRestApi(): void
    {
        self::varyHeader()->addHooks();
        $response = new \WP_REST_Response([], 200, ['Vary' => 'Origin']);

        $filtered = self::dispatched($response);

        self::assertSame($response, $filtered);
        self::assertSame(
            ['Vary' => 'Origin, X-Acme-Lang'],
            $response->get_headers(),
        );
    }

    #[Test]
    public function namesTheHeaderAfterACallbackThatRemovesItself(): void
    {
        self::varyHeader()->addHooks();
        self::addCallbackThatRemovesItself('wp_headers', 8);

        self::assertSame(
            ['Vary' => 'X-Acme-Lang'],
            apply_filters('wp_headers', []),
        );
    }

    #[Test]
    public function leavesTheHeadersAloneWhileThePluginIsInactive(): void
    {
        (new VaryHeaderCallbacks(
            [
                new HeaderTranslationPluginStub('X-Acme-Lang', isActive: false),
            ],
            Extensions::calls(),
        ))->addHooks();
        $response = new \WP_REST_Response([]);

        self::dispatched($response);

        self::assertSame(
            ['Content-Type' => 'text/html'],
            apply_filters('wp_headers', ['Content-Type' => 'text/html']),
        );
        self::assertSame([], $response->get_headers());
    }

    #[Test]
    public function leavesAValueThatIsNoArrayOfHeadersAlone(): void
    {
        self::varyHeader()->addHooks();

        self::assertSame(
            'no headers',
            apply_filters('wp_headers', 'no headers'),
        );
    }

    /**
     * the response as the filter `rest_post_dispatch` leaves it
     */
    private static function dispatched(\WP_REST_Response $response): mixed
    {
        return apply_filters(
            'rest_post_dispatch',
            $response,
            rest_get_server(),
            new \WP_REST_Request('GET', '/'),
        );
    }

    private static function varyHeader(): VaryHeaderCallbacks
    {
        return new VaryHeaderCallbacks(
            [new HeaderTranslationPluginStub('X-Acme-Lang')],
            Extensions::calls(),
        );
    }
}
