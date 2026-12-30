<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Locale\Infrastructure\TranslationPlugin;

use Polunich\Zminna\Locale\Domain\SiteLocale;

/**
 * locales as rows of their identifier
 * and whether WordPress translates them,
 * which an assertion compares at once
 */
final class LocaleRows
{
    /**
     * @param list<SiteLocale>|null $locales
     *
     * @return list<array{string, bool}>|null
     */
    public static function of(?array $locales): ?array
    {
        if ($locales === null) {
            return null;
        }

        return array_map(
            static fn(SiteLocale $siteLocale): array => [
                $siteLocale->locale()->identifier(),
                $siteLocale->isTranslatedByWordPress(),
            ],
            $locales,
        );
    }
}
