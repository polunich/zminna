<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Placeholder\Infrastructure;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Placeholder\Infrastructure\WordPressSigningKey;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

final class WordPressSigningKeyTest extends WordPressTestCase
{
    #[Test]
    public function givesTheSameKeyInEachRequestOfASite(): void
    {
        self::assertSame(
            (new WordPressSigningKey())->bytes(),
            (new WordPressSigningKey())->bytes(),
        );
    }

    /**
     * SHA-512 signs a placeholder, and its output has 64 bytes
     */
    #[Test]
    public function givesAKeyAsLongAsTheOutputOfTheHashThatSigns(): void
    {
        self::assertSame(64, strlen((new WordPressSigningKey())->bytes()));
    }

    /**
     * `wp_salt()` keeps the salt of a scheme for the request,
     * and applies its filter to it at each call
     */
    #[Test]
    public function givesAnotherKeyWhereTheSaltOfTheSiteIsAnotherOne(): void
    {
        $before = (new WordPressSigningKey())->bytes();
        add_filter(
            'salt',
            static fn(string $salt, string $scheme): string
                => $scheme === 'auth' ? 'another salt' : $salt,
            10,
            2,
        );

        self::assertNotSame($before, (new WordPressSigningKey())->bytes());
    }

    /**
     * a text that code keeps is signed with this key, and a later request
     * has to derive the same one: HKDF of RFC 5869 with SHA-512,
     * the salt of the site as its input and `zminna placeholder` as its info.
     * another key here means that sites lose the values of their kept texts
     * until these are made again
     */
    #[Test]
    public function derivesTheKeyThatKeptTextsAreSignedWith(): void
    {
        add_filter(
            'salt',
            static fn(string $salt, string $scheme): string
                => $scheme === 'auth' ? 'the salt of a site' : $salt,
            10,
            2,
        );

        self::assertSame(
            'ff06a854162d3081cb04635368f2a676'
                . '786b807ff55d7b5b73dea61b8b83155c'
                . '2c2c5af027829829d1b09add07000821'
                . 'ab4b7be73fe6eb855a0f4a0a4760e904',
            bin2hex((new WordPressSigningKey())->bytes()),
        );
    }

    /**
     * WordPress signs the cookies of its users with the same salt
     */
    #[Test]
    public function keepsTheSaltOfTheSiteOutOfTheKey(): void
    {
        self::assertStringNotContainsString(
            (new WordPressSigningKey())->bytes(),
            wp_salt('auth'),
        );
    }

    #[Test]
    public function asksForTheSaltOnceInARequest(): void
    {
        $count = 0;
        add_filter(
            'salt',
            static function (string $salt) use (&$count): string {
                $count++;

                return $salt;
            },
        );
        $key = new WordPressSigningKey();

        $key->bytes();
        $key->bytes();

        self::assertSame(1, $count);
    }
}
