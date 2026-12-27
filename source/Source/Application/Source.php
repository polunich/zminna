<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application;

use Polunich\Zminna\Source\Domain\Lookup\Lookup;
use Polunich\Zminna\Source\Domain\Lookup\Result;

/**
 * a source of the values that tags name.
 * the interface keeps these three methods in every 1.x release;
 * a capability that comes later comes as an interface of its own
 * that a source may implement beside it.
 * the methods are called with positional arguments only,
 * so a source names its parameters as it likes
 *
 * @api
 */
interface Source
{
    /**
     * the name that tags give the source:
     * `namespace/name` of lowercase letters, digits and `-`
     * for a source that a plugin or a theme registers;
     * a name without a namespace is that of a built-in one
     */
    public function name(): string;

    /**
     * the keys of the request data that the values depend on,
     * such as the status that a visitor filters the pets by.
     * the lookup holds each of them:
     * when one is missing, the tags get `Reason::RequestDataMissing`
     * and `results()` is not called.
     * their values are input of whoever asks, never a proof of who that is:
     * a visitor writes the query of the address,
     * and whoever may edit posts writes the request data of a preview.
     * a source whose values belong to one person asks WordPress for the user
     *
     * @return list<string>
     */
    public function requestDataKeys(): array;

    /**
     * one result for each argument set of the lookup, in their order.
     * a source that throws, or returns anything else,
     * gives `Reason::SourceFailed` for each of them
     *
     * @return list<Result>
     */
    public function results(Lookup $lookup): array;
}
