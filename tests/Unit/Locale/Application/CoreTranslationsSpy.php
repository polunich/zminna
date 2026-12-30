<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Locale\Application;

use Polunich\Zminna\Locale\Application\CoreTranslations;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\LocaleMatcher;

/**
 * switches between the locales of its properties as WordPress would,
 * and records the switches and the reads of the installed locales.
 * a property names a locale by its identifier
 */
final class CoreTranslationsSpy implements CoreTranslations
{
    public string $determinedLocale = 'uk';

    /**
     * the locale of the translations where it is another
     * than the one that WordPress determines, or null
     */
    public ?string $translationLocale = null;

    /**
     * what runs while WordPress determines its locale,
     * as a callback of a filter of the locale does
     *
     * @var (\Closure(): void)|null
     */
    public ?\Closure $determinedLocaleListener = null;

    public string $configuredLocale = 'uk';

    /**
     * the locales that a switch reaches, as installed core translations
     *
     * @var list<string>
     */
    public array $installedLocales = ['en-US', 'uk'];

    public int $installedLocalesCallCount = 0;

    /**
     * the locale before each switch that is not restored
     *
     * @var list<string>
     */
    public array $switchedFrom = [];

    public function determinedLocale(): Locale
    {
        if ($this->determinedLocaleListener !== null) {
            ($this->determinedLocaleListener)();
        }

        return Locale::fromIdentifier($this->determinedLocale);
    }

    public function translationLocale(): Locale
    {
        return Locale::fromIdentifier(
            $this->translationLocale ?? $this->determinedLocale,
        );
    }

    public function configuredLocale(): Locale
    {
        return Locale::fromIdentifier($this->configuredLocale);
    }

    public function installedLocales(): array
    {
        $this->installedLocalesCallCount++;

        return $this->locales();
    }

    public function switchLocale(Locale $locale): bool
    {
        $key = (new LocaleMatcher($this->locales()))->bestMatchKey($locale);

        if (
            $key === null
            || $this->installedLocales[$key] === $this->determinedLocale
        ) {
            return false;
        }

        $this->switchedFrom[] = $this->determinedLocale;
        $this->determinedLocale = $this->installedLocales[$key];

        return true;
    }

    public function restoreLocale(): void
    {
        $this->determinedLocale = array_pop($this->switchedFrom)
            ?? $this->determinedLocale;
    }

    /**
     * @return list<Locale>
     */
    private function locales(): array
    {
        return array_map(
            static fn(string $identifier): Locale
                => Locale::fromIdentifier($identifier),
            $this->installedLocales,
        );
    }
}
