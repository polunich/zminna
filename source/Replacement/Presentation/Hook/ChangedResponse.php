<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Presentation\Hook;

/**
 * a response of a route of the REST API with its data changed
 *
 * @internal
 */
final class ChangedResponse
{
    /**
     * the response as it is where it is an error or the change alters nothing.
     * otherwise it is another one:
     * the callback of the route may keep the one that it returned
     *
     * @param \Closure(mixed): mixed $change gives the changed data
     *        for the data of the response
     */
    public static function of(mixed $response, \Closure $change): mixed
    {
        if (is_wp_error($response)) {
            return $response;
        }

        $given = rest_ensure_response($response);

        if ($given->is_error()) {
            return $response;
        }

        $data = $given->get_data();
        $changedData = $change($data);

        if ($changedData === $data) {
            return $response;
        }

        $changed = clone($given);
        $changed->set_data($changedData);

        return $changed;
    }
}
