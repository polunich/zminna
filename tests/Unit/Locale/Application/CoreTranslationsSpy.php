<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Locale\Application;

use Polunich\Zminna\Locale\Application\CoreTranslations;
use Polunich\Zminna\Locale\Domain\Code;

/**
 * switches between the locales of its properties as WordPress would,
 * and records the switches and the reads of the installed locales.
 * a property names a locale by its code
 */
final class CoreTranslationsSpy implements CoreTranslations
{
    public string $determinedLocaleCode = 'uk';

    /**
     * the locale of the translations where it is another
     * than the one that WordPress determines, or null
     */
    public ?string $translationLocaleCode = null;

    /**
     * what runs while WordPress determines its locale,
     * as a callback of a filter of the locale does
     *
     * @var (\Closure(): void)|null
     */
    public ?\Closure $determinedLocaleCodeListener = null;

    public string $configuredLocaleCode = 'uk';

    /**
     * the locales that a switch reaches, as installed core translations
     *
     * @var list<string>
     */
    public array $installedLocaleCodes = ['en_US', 'uk'];

    public int $installedLocaleCodesCallCount = 0;

    /**
     * the locale before each switch that is not restored
     *
     * @var list<string>
     */
    public array $switchedFrom = [];

    public function determinedLocaleCode(): Code
    {
        if ($this->determinedLocaleCodeListener !== null) {
            ($this->determinedLocaleCodeListener)();
        }

        return Code::from($this->determinedLocaleCode);
    }

    public function translationLocaleCode(): Code
    {
        return Code::from(
            $this->translationLocaleCode ?? $this->determinedLocaleCode,
        );
    }

    public function configuredLocaleCode(): Code
    {
        return Code::from($this->configuredLocaleCode);
    }

    public function installedLocaleCodes(): array
    {
        $this->installedLocaleCodesCallCount++;

        return array_map(Code::from(...), $this->installedLocaleCodes);
    }

    public function switchLocale(Code $code): bool
    {
        if (
            $code->text() === $this->determinedLocaleCode
            || !in_array($code->text(), $this->installedLocaleCodes, true)
        ) {
            return false;
        }

        $this->switchedFrom[] = $this->determinedLocaleCode;
        $this->determinedLocaleCode = $code->text();

        return true;
    }

    public function restoreLocale(): void
    {
        $this->determinedLocaleCode = array_pop($this->switchedFrom)
            ?? $this->determinedLocaleCode;
    }
}
