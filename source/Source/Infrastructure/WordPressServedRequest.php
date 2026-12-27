<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Infrastructure;

use Polunich\Zminna\Source\Application\Reading\ServedRequest;

/**
 * reads the query parameters from `$_GET`, to which WordPress adds slashes
 *
 * @internal
 */
final readonly class WordPressServedRequest implements ServedRequest
{
    public function queryParameters(): array
    {
        // the query selects what a page shows and changes nothing,
        // so no nonce guards it
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $query = wp_unslash($_GET);

        if (!is_array($query)) {
            return [];
        }

        $parameters = [];

        // PHP turns a key such as `7` into an integer,
        // which no key of request data is,
        // and a parameter written with brackets into an array,
        // which no value of request data is
        foreach ($query as $key => $value) {
            if (is_string($key) && is_string($value)) {
                $parameters[$key] = $value;
            }
        }

        return $parameters;
    }
}
