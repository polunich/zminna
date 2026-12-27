<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Presentation\Hook;

use Polunich\Zminna\Replacement\Application\Data\ReplaceTags;
use Polunich\Zminna\Replacement\Application\Report\Notification;
use Polunich\Zminna\Replacement\Application\Report\WrongUseReports;
use Polunich\Zminna\Replacement\Application\RestTexts;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Shared\Presentation\Hook\GuardedCallback;

/**
 * replaces the tags of the texts that `RestTexts` names
 * in the data of the responses of the REST API.
 * the texts of one route add up.
 * a response that is an error stays as it is.
 * a wrong use of the text kinds, such as two for one string,
 * is reported for each response
 *
 * @internal
 */
final class ResponseCallbacks
{
    /**
     * the kind of a string of a response that is not named as a text:
     * a response holds strings that are no text, such as an address,
     * and a later release of its route may add more,
     * so only a named text shows a value
     */
    private const UNNAMED_TEXT_KIND = TextKind::Verbatim;

    /**
     * by route, the kinds of its texts, by JSONPath, as each entry names them
     *
     * @var array<string, list<array<string, TextKind>>>
     */
    private array $textKindsByRoute = [];

    /**
     * by request, the route that WordPress matched it to,
     * which it records in the response only after the callbacks
     *
     * @var \WeakMap<object, string>
     */
    private \WeakMap $routes;

    public function __construct(
        private readonly RestTexts $restTexts,
        private readonly ReplaceTags $replaceTags,
        private readonly WrongUseReports $wrongUseReports,
    ) {
        $this->routes = new \WeakMap();
    }

    public function addHooks(): void
    {
        foreach ($this->restTexts->read() as $routeTexts) {
            $this->textKindsByRoute[$routeTexts->route()][]
                = $routeTexts->textKinds();
        }

        if ($this->textKindsByRoute === []) {
            return;
        }

        GuardedCallback::add(
            'rest_dispatch_request',
            $this->noteRoute(...),
            10,
            3,
        );
        // after the callbacks of other code, so that none of them sees a value
        GuardedCallback::add(
            'rest_request_after_callbacks',
            $this->replace(...),
            PHP_INT_MAX,
            3,
        );
    }

    /**
     * notes the route that WordPress matched the request to,
     * just before it runs the callback of the route
     */
    private function noteRoute(
        mixed $result,
        mixed $request = null,
        mixed $route = null,
    ): mixed {
        if ($request instanceof \WP_REST_Request && is_string($route)) {
            $this->routes[$request] = $route;
        }

        return $result;
    }

    /**
     * the response with the tags of its data replaced,
     * where texts of its route are named
     */
    private function replace(
        mixed $response,
        mixed $handler = null,
        mixed $request = null,
    ): mixed {
        $textKinds = $request instanceof \WP_REST_Request
            ? $this->textKindsOf($request)
            : [];

        if ($textKinds === []) {
            return $response;
        }

        $notification = new Notification();
        $replaced = ChangedResponse::of(
            $response,
            fn(mixed $data): mixed => ($this->replaceTags)(
                $data,
                $notification,
                self::UNNAMED_TEXT_KIND,
                ...$textKinds,
            ),
        );
        $notification->reportThrough($this->wrongUseReports, __METHOD__);

        return $replaced;
    }

    /**
     * the kinds of the texts of the route of the request
     *
     * @param \WP_REST_Request<array<string, mixed>> $request
     *
     * @return list<array<string, TextKind>>
     */
    private function textKindsOf(\WP_REST_Request $request): array
    {
        $route = $this->routes[$request] ?? null;

        return $route === null ? [] : $this->textKindsByRoute[$route] ?? [];
    }
}
