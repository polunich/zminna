<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Domain;

/**
 * finds the locale whose translations serve another one:
 * the equal one, or else the first of the same language pack,
 * the one that `IdentifierStandard::WordPress` names.
 *
 * an extension says how a locale writes its numbers and its dates,
 * not which words it has,
 * so the translations of `de-DE` serve `de-DE-u-nu-latn`.
 * no other part is passed over: those of `de-DE` do not serve `de-AT`
 *
 * @internal
 *
 * @template TKey of array-key
 */
final readonly class LocaleMatcher
{
    /**
     * @param array<TKey, Locale> $supportedLocales those with translations
     */
    public function __construct(private array $supportedLocales) {}

    /**
     * the key of the locale whose translations serve the desired one,
     * or null where those of none do
     *
     * @return TKey|null
     */
    public function bestMatchKey(Locale $desiredLocale): int|string|null
    {
        foreach ($this->supportedLocales as $key => $locale) {
            if ($locale->equals($desiredLocale)) {
                return $key;
            }
        }

        $languagePack = $desiredLocale
            ->identifier(IdentifierStandard::WordPress);

        foreach ($this->supportedLocales as $key => $locale) {
            $name = $locale->identifier(IdentifierStandard::WordPress);

            if ($name === $languagePack) {
                return $key;
            }
        }

        return null;
    }
}
