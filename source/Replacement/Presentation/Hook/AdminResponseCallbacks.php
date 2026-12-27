<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Presentation\Hook;

use Polunich\Zminna\Replacement\Application\Edit\EditedTexts;
use Polunich\Zminna\Shared\Presentation\Hook\GuardedCallback;

/**
 * gives the tags back in place of the placeholders
 * in the data of the responses of every route of the REST API
 * that a request for the admin shows
 *
 * @internal
 */
final readonly class AdminResponseCallbacks
{
    public function __construct(private EditedTexts $editedTexts) {}

    /**
     * before the callbacks of other code, which read the tags as well,
     * and after them, for a text that one of them renders
     */
    public function addHooks(): void
    {
        GuardedCallback::add(
            'rest_request_after_callbacks',
            $this->withTags(...),
            PHP_INT_MIN,
        );
        GuardedCallback::add(
            'rest_request_after_callbacks',
            $this->withTags(...),
            PHP_INT_MAX,
        );
    }

    private function withTags(mixed $response): mixed
    {
        return ChangedResponse::of($response, $this->editedTexts->shown(...));
    }
}
