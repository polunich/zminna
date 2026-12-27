<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Infrastructure\HookCall;

use Polunich\Zminna\Replacement\Application\TagDisplay\CurrentUser;

/**
 * the REST requests in the context `edit` that WordPress answers
 * for a user who can edit posts: only such a user reads the text of a post
 * as stored, and the parameter alone proves nothing
 *
 * @internal
 */
final readonly class EditRequests
{
    public function __construct(private CurrentUser $currentUser) {}

    /**
     * whether WordPress answers one at this moment, whoever dispatched it,
     * also inside another request, as the requests of a batch are answered
     */
    public function isInProgress(): bool
    {
        // most requests dispatch none, and the call stack takes time to read
        if (did_filter('rest_pre_dispatch') === 0) {
            return false;
        }

        foreach (CallStack::frames() as $frame) {
            if ($this->contain($frame)) {
                return true;
            }
        }

        return false;
    }

    /**
     * whether the frame is a call of the server that answers such a request:
     * its methods take the request first
     *
     * @param array{
     *     function: string,
     *     class?: class-string,
     *     object?: object,
     *     args?: list<mixed>,
     * } $frame one of `CallStack`
     */
    public function contain(array $frame): bool
    {
        $request = $frame['args'][0] ?? null;

        return $request instanceof \WP_REST_Request
            && isset($frame['class'])
            && is_a($frame['class'], \WP_REST_Server::class, true)
            && $request['context'] === 'edit'
            && $this->currentUser->canEditPosts();
    }
}
