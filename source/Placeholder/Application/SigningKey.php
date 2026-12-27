<?php

declare(strict_types=1);

namespace Polunich\Zminna\Placeholder\Application;

/**
 * the key that a site signs its placeholders with
 *
 * @internal
 */
interface SigningKey
{
    /**
     * the hash of the HMAC that signs a placeholder with the key.
     * the key is as long as its output: RFC 2104 discourages a shorter key,
     * and a longer one would not add much strength
     */
    public const HASH_ALGORITHM = 'sha512';

    /**
     * whether the key exists yet:
     * WordPress gives it once it has loaded the plugins
     */
    public function isAvailable(): bool;

    /**
     * the key, as long as the output of `HASH_ALGORITHM`
     * and the same in every request;
     * asked for only once it is available
     */
    public function bytes(): string;
}
