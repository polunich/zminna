<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\ObjectChange;

use Polunich\Zminna\Shared\Application\Sites;

/**
 * values kept of the objects of each site until a change of them ends.
 * a value belongs to the site that is current as it is set:
 * two sites of a network give their objects the same IDs,
 * and a callback of a change on one site may change the other
 *
 * @internal
 *
 * @template T
 */
final class ValuesBySite
{
    /**
     * @var array<int, array<int|string, T>> by the ID of the site
     *      and by the key of the value
     */
    private array $values = [];

    public function __construct(private readonly Sites $sites) {}

    /**
     * keeps the value under the key, in place of a former one of the site
     *
     * @param T $value
     */
    public function set(int|string $key, mixed $value): void
    {
        $this->values[$this->sites->currentId()][$key] = $value;
    }

    /**
     * the value that the current site has under the key, or null for none
     *
     * @return T|null
     */
    public function get(int|string $key): mixed
    {
        return $this->values[$this->sites->currentId()][$key] ?? null;
    }

    /**
     * removes the value that the current site has under the key
     */
    public function remove(int|string $key): void
    {
        $siteId = $this->sites->currentId();
        unset($this->values[$siteId][$key]);

        if (($this->values[$siteId] ?? null) === []) {
            unset($this->values[$siteId]);
        }
    }
}
