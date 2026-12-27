<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Replacement\Presentation\Hook;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\CompositionRoot;
use Polunich\Zminna\Replacement\Domain\RouteTexts;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Replacement\Presentation\Hook\ResponseCallbacks;
use Polunich\Zminna\Source\Application\Registry\Registry;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;
use Polunich\Zminna\Tests\Integration\Source\Application\InMemorySource;

/**
 * the data of the responses of the routes whose texts a site names
 */
final class ResponseCallbacksTest extends WordPressTestCase
{
    private const REST_NAMESPACE = 'zminna-test/v1';

    /**
     * a route whose texts two entries name, and a route that none names;
     * both answer with the response of the test
     */
    private const NOTES_ROUTE = '/notes/(?P<id>\d+)';

    private const OTHER_ROUTE = '/other';

    /**
     * a route whose two entries give its title two kinds
     */
    private const CONFLICT_ROUTE = '/conflict';

    /**
     * a route that answers with the data of a request
     * to the route of notes, which it dispatches itself
     */
    private const INNER_ROUTE = '/inner';

    private const VALUES = [
        'quantity' => '12',
        'markup' => '<b>cat & "dog"</b>',
    ];

    /**
     * what the callbacks of the routes return
     */
    private mixed $response = null;

    protected function setUp(): void
    {
        parent::setUp();

        add_filter(
            'zminna_rest_texts',
            static fn(array $restTexts): array => [
                ...$restTexts,
                new RouteTexts('/' . self::REST_NAMESPACE . self::NOTES_ROUTE, [
                    '$.text' => TextKind::Html,
                    '$.note' => TextKind::PlainText,
                    '$.link' => TextKind::Verbatim,
                ]),
                new RouteTexts('/' . self::REST_NAMESPACE . self::NOTES_ROUTE, [
                    '$.items[*].label' => TextKind::PlainText,
                ]),
                new RouteTexts('/' . self::REST_NAMESPACE . self::CONFLICT_ROUTE, [
                    '$.title' => TextKind::Html,
                ]),
                new RouteTexts('/' . self::REST_NAMESPACE . self::CONFLICT_ROUTE, [
                    '$.*' => TextKind::PlainText,
                ]),
            ],
        );
        (new CompositionRoot())->compose();
        $source = new InMemorySource(self::VALUES);
        add_action(
            'zminna_register',
            static function (Registry $registry) use ($source): void {
                $registry->registerSource($source);
            },
        );
        rest_get_server();

        $routes = [self::NOTES_ROUTE, self::OTHER_ROUTE, self::CONFLICT_ROUTE];

        foreach ($routes as $route) {
            register_rest_route(self::REST_NAMESPACE, $route, [
                'methods' => 'GET',
                'permission_callback' => '__return_true',
                'callback' => fn(): mixed => $this->response,
            ]);
        }

        register_rest_route(self::REST_NAMESPACE, self::INNER_ROUTE, [
            'methods' => 'GET',
            'permission_callback' => '__return_true',
            'callback' => static fn(): mixed => rest_do_request(
                '/' . self::REST_NAMESPACE . '/notes/1',
            )->get_data(),
        ]);
    }

    /**
     * each string shows as its kind asks,
     * a part that no query selects stays as written,
     * and the texts of the two entries of the route add up
     */
    #[Test]
    public function replacesTheTagsOfTheNamedTextsOfARoute(): void
    {
        $this->response = self::data();

        self::assertSame(
            [
                'text' => '<p>&lt;b&gt;cat &amp; &quot;dog&quot;&lt;/b&gt;</p>',
                'note' => '<b>cat & "dog"</b>',
                'link' => InMemorySource::tag('quantity'),
                'other' => InMemorySource::tag('quantity'),
                'items' => [['label' => '12'], ['label' => '12 12']],
            ],
            self::dispatch('/notes/1')->get_data(),
        );
    }

    #[Test]
    public function keepsTheDataOfARouteWithoutNamedTexts(): void
    {
        $this->response = self::data();

        self::assertSame(self::data(), self::dispatch('/other')->get_data());
    }

    /**
     * other code may apply the filter of a dispatch with other arguments
     * than the server of WordPress gives it
     */
    #[Test]
    public function passesOnTheResultOfADispatchWithOtherArguments(): void
    {
        $route = '/' . self::REST_NAMESPACE . self::NOTES_ROUTE;
        $request = new \WP_REST_Request('GET', $route);

        self::assertSame(
            ['a', 'b'],
            [
                apply_filters('rest_dispatch_request', 'a', 'request', $route),
                apply_filters('rest_dispatch_request', 'b', $request, null),
            ],
        );
    }

    /**
     * a response that the callback keeps, as in a cache of its own,
     * keeps its tags for the next request,
     * which may keep them as written
     */
    #[Test]
    public function replacesInACopyOfTheResponseOfTheCallback(): void
    {
        $kept = new \WP_REST_Response(self::data(), 201);
        $this->response = $kept;

        $response = self::dispatch('/notes/1');

        self::assertNotSame($kept, $response);
        self::assertSame(self::data(), $kept->get_data());
        self::assertSame(201, $response->get_status());
        self::assertSame(
            '<b>cat & "dog"</b>',
            self::at($response->get_data(), 'note'),
        );
    }

    #[Test]
    public function reportsAStringThatTheTextsOfTheRouteGiveTwoKinds(): void
    {
        $this->response = [
            'title' => InMemorySource::tag('quantity'),
            'note' => InMemorySource::tag('quantity'),
        ];
        $reports = self::reportsOf('doing_it_wrong_run');
        $data = null;

        $errors = self::triggeredErrors(
            static function () use (&$data): void {
                $data = self::dispatch('/conflict')->get_data();
            },
        );

        self::assertSame(
            ['title' => InMemorySource::tag('quantity'), 'note' => '12'],
            $data,
        );
        self::assertSame(
            [ResponseCallbacks::class . '::replace'],
            array_column($reports->calls, 0),
        );
        self::assertSame([E_USER_NOTICE], array_column($errors, 'level'));
    }

    #[Test]
    public function keepsTheDataOfAnError(): void
    {
        $this->response = new \WP_REST_Response(self::data(), 404);

        self::assertSame(self::data(), self::dispatch('/notes/1')->get_data());
    }

    #[Test]
    public function keepsAnErrorThatTheCallbackOfTheRouteReturns(): void
    {
        $this->response = new \WP_Error(
            'zminna_test_refused',
            InMemorySource::tag('quantity'),
            ['status' => 403],
        );

        $response = self::dispatch('/notes/1');

        self::assertSame(403, $response->get_status());
        self::assertSame(
            InMemorySource::tag('quantity'),
            self::at($response->get_data(), 'message'),
        );
    }

    /**
     * a callback of `rest_request_after_callbacks` at a priority
     * below that of `ResponseCallbacks` gets the tags as written
     */
    #[Test]
    public function showsNoValueToACallbackAfterThatOfTheRoute(): void
    {
        $this->response = self::data();
        $seen = [];
        add_filter(
            'rest_request_after_callbacks',
            static function (mixed $response) use (&$seen): mixed {
                $seen[] = $response;

                return $response;
            },
            PHP_INT_MAX - 2,
        );

        $data = self::dispatch('/notes/1')->get_data();

        self::assertSame([self::data()], $seen);
        self::assertSame('<b>cat & "dog"</b>', self::at($data, 'note'));
    }

    #[Test]
    public function replacesTheDataAfterACallbackThatRemovedItself(): void
    {
        $this->response = self::data();
        self::addCallbackThatRemovesItself(
            'rest_request_after_callbacks',
            PHP_INT_MAX - 1,
        );

        $data = self::dispatch('/notes/1')->get_data();

        self::assertSame('<b>cat & "dog"</b>', self::at($data, 'note'));
    }

    /**
     * the data of a request that a callback dispatches is replaced
     * by the texts of the route of that request
     */
    #[Test]
    public function replacesTheDataOfARequestThatACallbackDispatches(): void
    {
        $this->response = self::data();

        self::assertSame(
            '<b>cat & "dog"</b>',
            self::at(self::dispatch('/inner')->get_data(), 'note'),
        );
    }

    /**
     * a user who can edit posts reads in the context `edit`
     * to write the data back
     */
    #[Test]
    public function keepsTheTagsInTheContextEditForAUserWhoCanEditPosts(): void
    {
        wp_set_current_user(
            self::factory()->user->create(['role' => 'editor']),
        );
        $this->response = self::data();

        self::assertSame(
            self::data(),
            self::dispatch('/notes/1', ['context' => 'edit'])->get_data(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function data(): array
    {
        return [
            'text' => '<p>' . InMemorySource::tag('markup') . '</p>',
            'note' => InMemorySource::tag('markup'),
            'link' => InMemorySource::tag('quantity'),
            'other' => InMemorySource::tag('quantity'),
            'items' => [
                ['label' => InMemorySource::tag('quantity')],
                [
                    'label' => InMemorySource::tag('quantity') . ' '
                        . InMemorySource::tag('quantity'),
                ],
            ],
        ];
    }

    /**
     * dispatches a request to the path of the namespace of the test,
     * as a page of the site does
     *
     * @param array<string, string> $query
     */
    private static function dispatch(
        string $path,
        array $query = [],
    ): \WP_REST_Response {
        $request = new \WP_REST_Request('GET', '/' . self::REST_NAMESPACE . $path);
        $request->set_query_params($query);

        return rest_do_request($request);
    }

    private static function at(mixed $data, string $key): mixed
    {
        self::assertIsArray($data);
        self::assertArrayHasKey($key, $data);

        return $data[$key];
    }
}
