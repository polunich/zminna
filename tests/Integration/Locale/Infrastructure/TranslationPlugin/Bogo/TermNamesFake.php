<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Locale\Infrastructure\TranslationPlugin\Bogo;

/**
 * keeps the name of a term as `Bogo_POMO` keeps the names of all terms:
 * in a private static property,
 * which a locale without a file leaves as it is
 */
final class TermNamesFake
{
    /**
     * @var list<string>
     */
    public static array $loadedLocales = [];

    private static ?string $name = null;

    /**
     * @param \ArrayObject<string, string> $names by locale
     */
    public static function load(\ArrayObject $names, string $locale): bool
    {
        self::$loadedLocales[] = $locale;

        if (!isset($names[$locale])) {
            return false;
        }

        self::$name = $names[$locale];

        return true;
    }

    public static function name(): ?string
    {
        return self::$name;
    }
}
