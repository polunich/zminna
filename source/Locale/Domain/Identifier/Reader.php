<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Domain\Identifier;

/**
 * reads the subtags of a text once, from the first to the last:
 * each method reads one production of the grammar of UTS #35
 * (https://www.unicode.org/reports/tr35/#Unicode_locale_identifier)
 * from the subtag where the one before it stopped,
 * and gives null where the text is not well-formed there.
 * the time of a reading grows with the length of the text alone
 *
 * @internal
 */
final class Reader
{
    /** the place of the subtag that is read next */
    private int $index = 0;

    /**
     * @param non-empty-list<string> $subtags in lower case
     */
    private function __construct(private readonly array $subtags) {}

    /**
     * a reader of the text, whose subtags `-` and `_` separate alike
     * and whose letters are of either case,
     * or null where a part between two separators is no subtag
     */
    public static function of(string $text): ?self
    {
        $subtags = explode(Grammar::SEPARATOR, strtolower(strtr(
            $text,
            Grammar::CLDR_SEPARATOR,
            Grammar::SEPARATOR,
        )));

        foreach ($subtags as $subtag) {
            if (!Grammar::isSubtag($subtag)) {
                return null;
            }
        }

        return new self($subtags);
    }

    /**
     * the subtag that is read next, or null at the end of the text
     */
    public function next(): ?string
    {
        return $this->subtags[$this->index] ?? null;
    }

    /**
     * `unicode_language_id`: `root`,
     * or a language, a script or both in this order,
     * followed by a region and variants where the text has them
     *
     * @param array<string, string> $variantSpellings
     *        the variant by each spelling that a notation has for one
     */
    public function readLanguageIdentifier(
        array $variantSpellings = [],
    ): ?Subtags {
        $first = $this->subtags[$this->index];

        if ($first === Grammar::ROOT) {
            $this->index++;

            return new Subtags(Grammar::UNDETERMINED_LANGUAGE);
        }

        if (Grammar::isLanguage($first)) {
            $this->index++;

            return $this->readFieldsAfter($first, $variantSpellings);
        }

        if (Grammar::isScript($first)) {
            return $this->readFieldsAfter(
                Grammar::UNDETERMINED_LANGUAGE,
                $variantSpellings,
            );
        }

        return null;
    }

    /**
     * the subtags of the whole identifier: those of its language identifier
     * with the extensions and the private use that follow,
     * to the end of the text
     */
    public function readExtensions(Subtags $languageIdentifier): ?Subtags
    {
        $unicode = [[], []];
        $transform = [null, []];
        $otherExtensions = [];
        $privateUse = [];
        $singletons = [];

        while (($singleton = $this->next()) !== null) {
            if (
                !Grammar::isSingleton($singleton)
                || isset($singletons[$singleton])
            ) {
                return null;
            }

            $singletons[$singleton] = true;
            $this->index++;
            $first = $this->index;

            if ($singleton === Grammar::PRIVATE_USE_SINGLETON) {
                $privateUse = $this->readRest();
            } elseif ($singleton === Grammar::UNICODE_SINGLETON) {
                $unicode = $this->readUnicodeExtension();
            } elseif ($singleton === Grammar::TRANSFORM_SINGLETON) {
                $transform = $this->readTransformExtension();
            } else {
                $otherExtensions[$singleton] = $this->takeWhile(
                    Grammar::isOtherExtensionSubtag(...),
                );
            }

            // an extension holds a subtag at least
            if (
                $unicode === null
                || $transform === null
                || $this->index === $first
            ) {
                return null;
            }
        }

        ksort($otherExtensions, SORT_STRING);

        return new Subtags(
            $languageIdentifier->language,
            $languageIdentifier->script,
            $languageIdentifier->region,
            $languageIdentifier->variants,
            $unicode[0],
            $unicode[1],
            $transform[0],
            $transform[1],
            $otherExtensions,
            $privateUse,
        );
    }

    /**
     * every subtag that is left
     *
     * @return list<string>
     */
    public function readRest(): array
    {
        $rest = array_slice($this->subtags, $this->index);
        $this->index = count($this->subtags);

        return $rest;
    }

    /**
     * a script, a region and the variants after the language,
     * each where the text has it; null where a variant stands twice
     *
     * @param array<string, string> $variantSpellings
     */
    private function readFieldsAfter(
        string $language,
        array $variantSpellings,
    ): ?Subtags {
        $script = $this->take(Grammar::isScript(...));
        $region = $this->take(Grammar::isRegion(...));
        $variants = [];
        $seen = [];

        while (($subtag = $this->next()) !== null) {
            $variant = $variantSpellings[$subtag] ?? $subtag;

            if (!Grammar::isVariant($variant)) {
                break;
            }

            if (isset($seen[$variant])) {
                return null;
            }

            $seen[$variant] = true;
            $variants[] = $variant;
            $this->index++;
        }

        sort($variants, SORT_STRING);

        return new Subtags(
            $language,
            $script === null ? null : ucfirst($script),
            $region === null ? null : strtoupper($region),
            $variants,
        );
    }

    /**
     * the attributes, each once, and the keywords of the extension `u`:
     * `(sep keyword)+ | (sep uattribute)+ (sep ufield)*`.
     * null where a key stands twice
     *
     * @return array{list<string>, array<string, string>}|null
     */
    private function readUnicodeExtension(): ?array
    {
        $attributes = array_values(array_unique(
            $this->takeWhile(Grammar::isValue(...)),
        ));
        $keywords = [];

        while (($key = $this->take(Grammar::isUnicodeKey(...))) !== null) {
            if (isset($keywords[$key])) {
                return null;
            }

            $type = $this->takeWhile(Grammar::isValue(...));
            $keywords[$key] = $type === []
                ? Grammar::TYPE_OF_A_BARE_KEY
                : implode(Grammar::SEPARATOR, $type);
        }

        sort($attributes, SORT_STRING);
        ksort($keywords, SORT_STRING);

        return [$attributes, $keywords];
    }

    /**
     * the language and the fields of the extension `t`:
     * `(sep tlang (sep tfield)*) | (sep tfield)+`.
     * null where a key stands twice or has no value.
     * a variant that stands twice in the language is left unread:
     * it is no key and no singleton,
     * so `readExtensions()` refuses the text at it
     *
     * @return array{Subtags|null, array<string, string>}|null
     */
    private function readTransformExtension(): ?array
    {
        $first = $this->take(Grammar::isLanguage(...));
        $language = $first === null
            ? null
            : $this->readFieldsAfter($first, []);
        $fields = [];

        while (($key = $this->take(Grammar::isTransformKey(...))) !== null) {
            $value = $this->takeWhile(Grammar::isValue(...));

            if ($value === [] || isset($fields[$key])) {
                return null;
            }

            $fields[$key] = implode(Grammar::SEPARATOR, $value);
        }

        ksort($fields, SORT_STRING);

        return [$language, $fields];
    }

    /**
     * reads the next subtag where it is of the kind, and gives it
     *
     * @param callable(string): bool $isOfKind
     */
    private function take(callable $isOfKind): ?string
    {
        $subtag = $this->next();

        if ($subtag === null || !$isOfKind($subtag)) {
            return null;
        }

        $this->index++;

        return $subtag;
    }

    /**
     * reads the subtags of the kind up to the first one of another kind
     *
     * @param callable(string): bool $isOfKind
     *
     * @return list<string>
     */
    private function takeWhile(callable $isOfKind): array
    {
        $subtags = [];

        while (($subtag = $this->take($isOfKind)) !== null) {
            $subtags[] = $subtag;
        }

        return $subtags;
    }
}
