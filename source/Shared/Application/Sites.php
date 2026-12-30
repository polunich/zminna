<?php

declare(strict_types=1);

namespace Polunich\Zminna\Shared\Application;

/**
 * the sites of a network, one of which WordPress reads and writes at a time;
 * outside a network, the one site
 *
 * @internal
 */
interface Sites
{
    /**
     * the ID of the site that WordPress reads and writes at this moment,
     * which `switch_to_blog()` changes
     */
    public function currentId(): int;

    /**
     * the ID of the site that serves the request,
     * which `switch_to_blog()` leaves as it is
     */
    public function servingId(): int;

    /**
     * whether there is a site of the ID that is not deleted;
     * outside a network, whether it is the ID of the one site
     */
    public function has(int $id): bool;

    /**
     * what the operation gives on the site of the ID;
     * the current site is the same after it, also when it throws
     *
     * @template T
     *
     * @param \Closure(): T $operation
     *
     * @return T
     */
    public function within(int $id, \Closure $operation): mixed;
}
