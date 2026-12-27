<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Application;

use Polunich\Zminna\Locale\Domain\Code;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Shared\Application\RecursionGuard;

/**
 * the translation that WordPress loads for the request:
 * the locale that it is in, the locale of the translations that it gives,
 * and the switch to the translation of another.
 * the installed core translations are read once in a request,
 * as the locale switcher of WordPress reads them
 *
 * @internal
 */
final class CoreLocale
{
    /**
     * @var list<Code>|null
     */
    private ?array $installedLocaleCodes = null;

    private readonly RecursionGuard $recursionGuard;

    public function __construct(
        private readonly CoreTranslations $coreTranslations,
    ) {
        $this->recursionGuard = new RecursionGuard();
    }

    /**
     * the locale of the request, as WordPress determines it.
     * it counts as one that WordPress loaded
     * only where its core translation is installed:
     * without that, `$wp_locale` and `wp_date()` give the data of English
     */
    public function current(): Locale
    {
        $code = $this->code();

        return new Locale($code->text(), $this->holds($code));
    }

    /**
     * the code of the locale whose translations WordPress gives at the moment,
     * and in which its numbers and its dates show.
     * reading it runs no callback of a filter, unlike `current()`
     */
    public function translationLocaleCode(): Code
    {
        return $this->coreTranslations->translationLocaleCode();
    }

    /**
     * switches WordPress to the locale;
     * false where it is in that locale already,
     * or where the locale has no core translation
     */
    public function switchTo(Code $code): bool
    {
        return $this->coreTranslations->switchLocale($code);
    }

    /**
     * restores the locale before the last switch that `switchTo()` made
     */
    public function restore(): void
    {
        $this->coreTranslations->restoreLocale();
    }

    /**
     * the code of the locale that WordPress translates the request in.
     * code that shows a value while WordPress determines it,
     * as a callback of the filter `locale`,
     * gets the locale of the translations that WordPress gives meanwhile
     */
    private function code(): Code
    {
        return $this->recursionGuard->call(
            'WordPress',
            $this->coreTranslations->determinedLocaleCode(...),
            $this->coreTranslations->translationLocaleCode(...),
        );
    }

    /**
     * whether WordPress holds the core translation of the locale
     */
    private function holds(Code $code): bool
    {
        $this->installedLocaleCodes
            ??= $this->coreTranslations->installedLocaleCodes();

        foreach ($this->installedLocaleCodes as $installed) {
            if ($installed->equals($code)) {
                return true;
            }
        }

        return false;
    }
}
