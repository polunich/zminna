<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Infrastructure\TranslationPlugin;

use Polunich\Zminna\Locale\Application\TranslationPlugin\HeaderTranslationPlugin;
use Polunich\Zminna\Locale\Domain\Code;
use Polunich\Zminna\Locale\Infrastructure\PluginFunction\PluginFunctions;

/**
 * GTranslate, whose paid plans translate the HTML of the response
 * on their own servers: such a server asks the site
 * for the page as WordPress shows it,
 * and names the locale of the visitor, that of the page,
 * in the header `X-GT-Lang`.
 * the free widget translates in the browser,
 * where no request carries the locale.
 * GTranslate offers no list of its locales:
 * a site gives them through the filter `zminna_locales`.
 *
 * GTranslate keeps an element of the class `notranslate` from translation,
 * and offers a plugin no way to keep a text from it
 *
 * @internal
 */
final readonly class GTranslate implements HeaderTranslationPlugin
{
    private const HEADER = 'X-GT-Lang';

    /**
     * the codes that ISO 639 assigns to languages,
     * by the withdrawn ones that GTranslate uses
     */
    private const LANGUAGE_CODES = [
        'iw' => 'he',
        'jw' => 'jv',
    ];

    public function __construct(private PluginFunctions $functions) {}

    public function isActive(): bool
    {
        return $this->functions->has('GTranslate::get_widget_code');
    }

    /**
     * the locale code that the header holds, or null without one.
     * a visitor may send the header too,
     * so a text that is no locale code gives none
     */
    public function pageLocaleCode(): ?Code
    {
        // the grammar of a locale code refuses any other text,
        // where a function that sanitizes would make a code of it
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        $header = wp_unslash($_SERVER['HTTP_X_GT_LANG'] ?? null);

        if (!is_string($header)) {
            return null;
        }

        $code = strtolower($header);

        return Code::tryFrom(self::LANGUAGE_CODES[$code] ?? $code);
    }

    public function localeHeader(): string
    {
        return self::HEADER;
    }

    public function locales(): ?array
    {
        return null;
    }
}
