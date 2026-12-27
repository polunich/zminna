<?php

declare(strict_types=1);

namespace Polunich\Zminna\Placeholder\Infrastructure;

use Polunich\Zminna\Placeholder\Application\SigningKey;

/**
 * a key for placeholders alone, derived from a salt of WordPress
 * that every site has, so that nothing is stored
 *
 * @internal
 */
final class WordPressSigningKey implements SigningKey
{
    private ?string $key = null;

    /**
     * WordPress declares `wp_salt()` after it has loaded the plugins,
     * since a plugin may declare its own
     */
    public function isAvailable(): bool
    {
        return function_exists('wp_salt');
    }

    /**
     * `hash_hkdf()` gives as many bytes as the hash does
     * where it is told no length
     */
    public function bytes(): string
    {
        return $this->key ??= hash_hkdf(
            SigningKey::HASH_ALGORITHM,
            wp_salt('auth'),
            info: 'zminna placeholder',
        );
    }
}
