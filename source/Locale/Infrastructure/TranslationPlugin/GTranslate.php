<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Infrastructure\TranslationPlugin;

use Polunich\Zminna\Locale\Application\TranslationPlugin\HeaderTranslationPlugin;
use Polunich\Zminna\Locale\Domain\Locale;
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
     * the locale that the header names, or null without one.
     * a visitor may send the header too,
     * so it is read as a Unicode locale identifier alone,
     * and a text that is none gives no locale
     */
    public function pageLocale(): ?Locale
    {
        // the grammar of a locale identifier refuses any other text,
        // the slashes that WordPress adds included,
        // where a function that sanitizes would make an identifier of it
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        $header = $_SERVER['HTTP_X_GT_LANG'] ?? null;

        if (!is_string($header)) {
            return null;
        }

        $language = strtolower($header);

        return Locale::tryFromIdentifier(
            self::LANGUAGE_CODES[$language] ?? $language,
        );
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
