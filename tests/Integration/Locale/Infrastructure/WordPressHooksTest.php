<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Locale\Infrastructure;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\SiteLocale;
use Polunich\Zminna\Locale\Infrastructure\WordPressHooks;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

final class WordPressHooksTest extends WordPressTestCase
{
    #[Test]
    public function givesThePageLocaleWithoutAFilter(): void
    {
        $locale = Locale::fromIdentifier('de-DE');

        self::assertSame(
            $locale,
            (new WordPressHooks())->pageLocale($locale),
        );
    }

    #[Test]
    public function givesWhatTheFilterOfThePageLocaleReturns(): void
    {
        $found = Locale::fromIdentifier('de-DE');
        $arguments = [];
        add_filter(
            'zminna_page_locale',
            static function (Locale $locale) use (&$arguments): string {
                $arguments[] = $locale;

                return 'fr_FR';
            },
        );

        $returned = (new WordPressHooks())->pageLocale($found);

        self::assertSame('fr_FR', $returned);
        self::assertSame([$found], $arguments);
    }

    #[Test]
    public function givesTheLocalesWithoutAFilter(): void
    {
        $locales = [new SiteLocale(
            Locale::fromIdentifier('uk'),
            isTranslatedByWordPress: true,
        )];

        self::assertSame(
            $locales,
            (new WordPressHooks())->locales($locales),
        );
    }

    #[Test]
    public function givesWhatTheFilterOfLocalesReturns(): void
    {
        $added = new SiteLocale(
            Locale::fromIdentifier('fr'),
            isTranslatedByWordPress: false,
        );
        add_filter(
            'zminna_locales',
            static fn(array $locales): array => [...$locales, $added],
        );
        $locales = [new SiteLocale(
            Locale::fromIdentifier('uk'),
            isTranslatedByWordPress: true,
        )];

        self::assertSame(
            [...$locales, $added],
            (new WordPressHooks())->locales($locales),
        );
    }
}
