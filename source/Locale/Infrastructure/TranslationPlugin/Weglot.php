<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Infrastructure\TranslationPlugin;

use Polunich\Zminna\Locale\Application\CoreTranslations;
use Polunich\Zminna\Locale\Application\Report\Failure;
use Polunich\Zminna\Locale\Application\Report\FailureReports;
use Polunich\Zminna\Locale\Application\TranslationPlugin\OutputTranslationPlugin;
use Polunich\Zminna\Locale\Domain\Code;
use Polunich\Zminna\Locale\Domain\SiteLocale;
use Polunich\Zminna\Locale\Infrastructure\PluginFunction\PluginFunctions;

/**
 * Weglot, which leaves WordPress in the original language of the site
 * and translates the HTML of the response into the language of the request:
 * the locale of the page is that of `weglot_get_current_language()`,
 * but in the original language, which WordPress shows;
 * its locales are that of the original language, the locale of the site,
 * and those of the destination languages
 * of `weglot_get_destination_languages()`, which WordPress does not translate.
 *
 * its machine translation preserves the words
 * that the filter `weglot_preserve_words_list` gives,
 * once the filter `weglot_preserve_words_enabled` turns that on.
 * it translates a sentence with a mark in place of each such word,
 * numbered from the start of the page,
 * so a sentence with a changed value stays the same text for it
 * only while as many preserved words stand before the sentence.
 * Weglot preserves such a word wherever it stands on the page,
 * and only in HTML, not in a response of JSON.
 * it matches all the words of a page by one pattern,
 * and preserves none of them where PCRE does not compile it
 *
 * @internal
 */
final readonly class Weglot implements OutputTranslationPlugin
{
    /**
     * the locale codes of the languages that Weglot names in its own way:
     * read as a locale code, its code names no language or another one,
     * as `br` names Breton, `sa` Sanskrit and `tw` Twi.
     * `br`, `cb`, `fc`, `hm`, `sa` and `tw`
     * are codes of releases of Weglot before 4.3.2
     */
    private const LOCALE_CODES = [
        'br' => 'pt_BR',
        'cb' => 'ceb',
        'fc' => 'fr_CA',
        'fl' => 'fil',
        'hm' => 'hmn',
        'hw' => 'haw',
        'il' => 'ilo',
        'kb' => 'ckb',
        'sa' => 'sr_Latn',
        'tw' => 'zh_TW',
    ];

    public function __construct(
        private PluginFunctions $functions,
        private CoreTranslations $coreTranslations,
        private FailureReports $failureReports,
    ) {}

    public function isActive(): bool
    {
        return $this->functions->has('weglot_get_current_language');
    }

    /**
     * the page is known to be translated
     * only where Weglot names both languages
     */
    public function pageLocaleCode(): ?Code
    {
        $language = $this->functions->call('weglot_get_current_language');
        $original = $this->resultOf('weglot_get_original_language');

        if (
            !is_string($language)
            || !is_string($original)
            || $language === $original
        ) {
            return null;
        }

        return self::localeCode($language);
    }

    /**
     * @return list<SiteLocale>
     */
    public function locales(): array
    {
        $locales = [new SiteLocale(
            $this->coreTranslations->configuredLocaleCode()->text(),
            isTranslatedByWordPress: true,
        )];
        $destinations = $this->resultOf('weglot_get_destination_languages');

        foreach (is_array($destinations) ? $destinations : [] as $destination) {
            $language = self::publicLanguage($destination);
            $code = $language === null ? null : self::localeCode($language);

            if ($code !== null) {
                $locales[] = new SiteLocale(
                    $code->text(),
                    isTranslatedByWordPress: false,
                );
            }
        }

        return $locales;
    }

    public function preservedWordsFilter(): string
    {
        return 'weglot_preserve_words_list';
    }

    public function preservedWordsSwitch(): string
    {
        return 'weglot_preserve_words_enabled';
    }

    /**
     * the shortest of the texts, as many as Weglot can preserve
     * with the words, since its pattern holds more of the shorter ones;
     * the number of the others is reported
     */
    public function textsPreservedBeside(array $words, array $texts): array
    {
        usort(
            $texts,
            static fn(string $text, string $other): int
                => strlen($text) <=> strlen($other),
        );
        $keptCount = self::preservableCount($words, $texts);

        if ($keptCount < count($texts)) {
            $this->failureReports->reportOnce(
                __METHOD__,
                Failure::ValuesWentToTranslation,
                'Weglot',
                (string) (count($texts) - $keptCount),
            );
        }

        return array_slice($texts, 0, $keptCount);
    }

    /**
     * what a function of Weglot returns,
     * or null where the active release does not declare it:
     * `isActive()` tells of `weglot_get_current_language()` alone
     */
    private function resultOf(string $functionName): mixed
    {
        return $this->functions->has($functionName)
            ? $this->functions->call($functionName)
            : null;
    }

    /**
     * how many of the texts, from the first one,
     * Weglot can preserve with the words:
     * the most that its pattern compiles with.
     * all of them compile at the first try
     * on a page of fewer texts than the pattern holds,
     * and halving finds the number on another
     *
     * @param array<mixed> $words
     * @param list<string> $texts
     */
    private static function preservableCount(array $words, array $texts): int
    {
        $fittingCount = 0;
        $failingCount = count($texts) + 1;
        $count = count($texts);

        while ($count > $fittingCount) {
            $tried = [...$words, ...array_slice($texts, 0, $count)];

            if (self::compiles($tried)) {
                $fittingCount = $count;
            } else {
                $failingCount = $count;
            }

            $count = intdiv($fittingCount + $failingCount, 2);
        }

        return $fittingCount;
    }

    /**
     * whether Weglot can preserve the words:
     * PCRE compiles the pattern that Weglot matches them by,
     * an alternation of the words that are texts and not empty,
     * between two assertions.
     * PCRE compiles a pattern up to a size
     *
     * @param array<mixed> $words
     */
    private static function compiles(array $words): bool
    {
        $alternatives = [];

        foreach ($words as $word) {
            if (is_string($word) && $word !== '') {
                $alternatives[] = preg_quote($word, '/');
            }
        }

        $pattern = '/(?<![\pL\pN_])(' . implode('|', $alternatives)
            . ')(?![\pL\pN_])/u';

        // the warning of a pattern that does not compile is the answer
        // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
        return @preg_match($pattern, '') !== false;
    }

    /**
     * the locale code of a language as Weglot names it,
     * or null for a text that is no locale code
     */
    private static function localeCode(string $language): ?Code
    {
        return Code::tryFrom(
            self::LOCALE_CODES[$language] ?? $language,
        );
    }

    /**
     * the language of a public destination, as Weglot names it:
     * the code itself, as the documentation of Weglot gives it,
     * or the code `language_to` of an entry that is `public`,
     * as Weglot returns it; null for another
     */
    private static function publicLanguage(mixed $destination): ?string
    {
        if (is_string($destination)) {
            return $destination;
        }

        if (
            !is_array($destination)
            || ($destination['public'] ?? false) !== true
        ) {
            return null;
        }

        $code = $destination['language_to'] ?? null;

        return is_string($code) ? $code : null;
    }
}
