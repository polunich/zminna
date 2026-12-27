<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Replacement\Infrastructure\HookCall;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Replacement\Infrastructure\HookCall\EditRequests;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;
use Polunich\Zminna\Tests\Integration\RecordingServer;
use Polunich\Zminna\Tests\Integration\Replacement\Application\TagDisplay\CurrentUserStub;

final class EditRequestsTest extends WordPressTestCase
{
    private CurrentUserStub $currentUser;

    private EditRequests $editRequests;

    protected function setUp(): void
    {
        parent::setUp();

        $this->currentUser = new CurrentUserStub();
        $this->editRequests = new EditRequests($this->currentUser);
    }

    #[Test]
    public function tellsARequestOfTheEditContextWhileWordPressAnswersIt(): void
    {
        $inProgress = $this->inProgressDuring('edit');
        $inProgress[] = $this->editRequests->isInProgress();

        self::assertSame([true, false], $inProgress);
    }

    #[Test]
    public function tellsNoRequestOfAnotherContext(): void
    {
        self::assertSame([false], $this->inProgressDuring('view'));
    }

    /**
     * any client may send the parameter `context` to any route
     */
    #[Test]
    public function tellsNoRequestOfAUserWhoEditsNoPosts(): void
    {
        $this->currentUser->canEditPosts = false;

        self::assertSame([false], $this->inProgressDuring('edit'));
    }

    /**
     * @return iterable<string, array{class-string}>
     */
    public static function servers(): iterable
    {
        yield 'the server of WordPress' => [\WP_REST_Server::class];
        yield 'a server that extends it' => [RecordingServer::class];
    }

    /**
     * @param class-string $server
     */
    #[Test]
    #[DataProvider('servers')]
    public function countsACallOfAServerWithARequestOfTheEditContext(
        string $server,
    ): void {
        self::assertTrue($this->editRequests->contain([
            'function' => 'dispatch',
            'class' => $server,
            'args' => [self::request('edit'), 'route'],
        ]));
    }

    /**
     * what the call runs, and the context of the request
     * that is its first argument
     *
     * @return iterable<string, array{
     *     array{function: string, class?: class-string},
     *     string,
     * }>
     */
    public static function otherCalls(): iterable
    {
        yield 'a method of a controller' => [
            [
                'function' => 'get_item',
                'class' => \WP_REST_Posts_Controller::class,
            ],
            'edit',
        ];
        yield 'a function' => [['function' => 'get_item'], 'edit'];
        yield 'a request of another context' => [
            ['function' => 'dispatch', 'class' => \WP_REST_Server::class],
            'view',
        ];
    }

    /**
     * @param array{function: string, class?: class-string} $call
     */
    #[Test]
    #[DataProvider('otherCalls')]
    public function countsNoOtherCall(array $call, string $context): void
    {
        self::assertFalse($this->editRequests->contain(
            $call + ['args' => [self::request($context)]],
        ));
    }

    #[Test]
    public function countsNoCallWithoutARequest(): void
    {
        self::assertFalse($this->editRequests->contain([
            'function' => 'dispatch',
            'class' => \WP_REST_Server::class,
            'args' => ['edit'],
        ]));
    }

    #[Test]
    public function countsNoCallWithoutArguments(): void
    {
        self::assertFalse($this->editRequests->contain([
            'function' => 'dispatch',
            'class' => \WP_REST_Server::class,
        ]));
    }

    #[Test]
    public function countsNoCallForAUserWhoEditsNoPosts(): void
    {
        $this->currentUser->canEditPosts = false;

        self::assertFalse($this->editRequests->contain([
            'function' => 'dispatch',
            'class' => \WP_REST_Server::class,
            'args' => [self::request('edit')],
        ]));
    }

    /**
     * whether a request is in progress at each call of the filter
     * that runs before the callback of a request of the context
     *
     * @return list<bool>
     */
    private function inProgressDuring(string $context): array
    {
        $inProgress = [];
        add_filter(
            'rest_request_before_callbacks',
            function (mixed $response) use (&$inProgress): mixed {
                $inProgress[] = $this->editRequests->isInProgress();

                return $response;
            },
        );
        rest_do_request(self::request($context));

        return $inProgress;
    }

    /**
     * a request for the types of posts in the context
     *
     * @return \WP_REST_Request<array<string, mixed>>
     */
    private static function request(string $context): \WP_REST_Request
    {
        /** @var \WP_REST_Request<array<string, mixed>> $request */
        $request = new \WP_REST_Request('GET', '/wp/v2/types');
        $request->set_query_params(['context' => $context]);

        return $request;
    }
}
