<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\Reading;

/**
 * the request that WordPress serves, by what its visitor asked for
 *
 * @internal
 */
interface ServedRequest
{
    /**
     * the query parameters of the request that the visitor made,
     * each a string under a string key,
     * never those of a request that the site dispatches itself while it answers
     *
     * @return array<string, string>
     */
    public function queryParameters(): array;
}
