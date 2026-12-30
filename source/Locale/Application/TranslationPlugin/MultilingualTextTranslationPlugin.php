<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Application\TranslationPlugin;

use Polunich\Zminna\Locale\Domain\Locale;

/**
 * a translation plugin that keeps the translations of a text
 * in the text itself, each between marks that name its locale
 *
 * @internal
 */
interface MultilingualTextTranslationPlugin extends TranslationPlugin
{
    /**
     * the text that serves the locale (see `LocaleMatcher`)
     * out of a stored text,
     * or what the plugin shows in place of a missing translation.
     * a text without the marks of the plugin comes back as it is
     */
    public function textIn(Locale $locale, string $text): string;
}
