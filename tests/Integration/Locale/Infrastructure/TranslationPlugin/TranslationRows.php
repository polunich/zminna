<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Locale\Infrastructure\TranslationPlugin;

use Polunich\Zminna\Locale\Domain\Locale;

/**
 * the translations that a plugin gives for objects,
 * with the identifier of each locale in its place,
 * which an assertion compares at once
 */
final class TranslationRows
{
    /**
     * @param array<int, array<int, Locale>> $translations
     *
     * @return array<int, array<int, string>>
     */
    public static function of(array $translations): array
    {
        return array_map(
            static fn(array $locales): array => array_map(
                static fn(Locale $locale): string => $locale->identifier(),
                $locales,
            ),
            $translations,
        );
    }
}
