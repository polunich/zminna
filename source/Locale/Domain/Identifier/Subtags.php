<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Domain\Identifier;

/**
 * the subtags of a Unicode locale identifier,
 * in the case and the order of the canonical syntax of UTS #35
 * (https://www.unicode.org/reports/tr35/#Unicode_locale_identifier)
 *
 * @internal
 */
final readonly class Subtags
{
    /**
     * @param list<string> $variants
     * @param list<string> $unicodeAttributes
     * @param array<string, string> $unicodeKeywords the type of each key,
     *        its subtags joined by `-`
     * @param self|null $transformLanguage the language of the extension `t`
     *        with its script, region and variants, and no other part
     * @param array<string, string> $transformFields the value of each key,
     *        its subtags joined by `-`
     * @param array<array-key, list<string>> $otherExtensions
     *        the subtags of each extension by its letter or its digit,
     *        the digit as the integer that PHP makes of such a key
     * @param list<string> $privateUse
     */
    public function __construct(
        public string $language,
        public ?string $script = null,
        public ?string $region = null,
        public array $variants = [],
        public array $unicodeAttributes = [],
        public array $unicodeKeywords = [],
        public ?self $transformLanguage = null,
        public array $transformFields = [],
        public array $otherExtensions = [],
        public array $privateUse = [],
    ) {}

    /**
     * the subtags with the type of the key
     */
    public function withUnicodeKeyword(string $key, string $type): self
    {
        $keywords = [...$this->unicodeKeywords, $key => $type];
        ksort($keywords, SORT_STRING);

        return $this->withUnicodeKeywords($keywords);
    }

    /**
     * the subtags without the key and its type
     */
    public function withoutUnicodeKeyword(string $key): self
    {
        return $this->withUnicodeKeywords(
            array_diff_key($this->unicodeKeywords, [$key => true]),
        );
    }

    /**
     * the subtags with the keywords in place of theirs
     *
     * @param array<string, string> $keywords in the order of the keys
     */
    private function withUnicodeKeywords(array $keywords): self
    {
        return new self(
            $this->language,
            $this->script,
            $this->region,
            $this->variants,
            $this->unicodeAttributes,
            $keywords,
            $this->transformLanguage,
            $this->transformFields,
            $this->otherExtensions,
            $this->privateUse,
        );
    }

    /**
     * the language, the script, the region and the variants,
     * the subtags of the language identifier
     *
     * @return list<string>
     */
    public function languageSubtags(): array
    {
        $subtags = [$this->language];

        if ($this->script !== null) {
            $subtags[] = $this->script;
        }

        if ($this->region !== null) {
            $subtags[] = $this->region;
        }

        return [...$subtags, ...$this->variants];
    }

    /**
     * every subtag in the order of the canonical syntax:
     * those of the language identifier, the extensions by their letters,
     * then the private use
     *
     * @return list<string>
     */
    public function inOrder(): array
    {
        $extensions = $this->otherExtensions;
        $transform = $this->transformSubtags();
        $unicode = $this->unicodeSubtags();

        if ($transform !== []) {
            $extensions[Grammar::TRANSFORM_SINGLETON] = $transform;
        }

        if ($unicode !== []) {
            $extensions[Grammar::UNICODE_SINGLETON] = $unicode;
        }

        ksort($extensions, SORT_STRING);
        $subtags = [$this->languageSubtags()];

        foreach ($extensions as $singleton => $extension) {
            $subtags[] = [(string) $singleton, ...$extension];
        }

        if ($this->privateUse !== []) {
            $subtags[] = [
                Grammar::PRIVATE_USE_SINGLETON,
                ...$this->privateUse,
            ];
        }

        return array_merge(...$subtags);
    }

    /**
     * the subtags of the extension `t`, all in lower case:
     * its language, then each key with its value.
     * a value `true` stays, though the canonical syntax of UTS #35 drops it:
     * the grammar of UTS #35 gives every field a value,
     * so a key alone would make the identifier ill-formed
     *
     * @return list<string>
     */
    private function transformSubtags(): array
    {
        $language = $this->transformLanguage?->languageSubtags() ?? [];
        $subtags = [array_map(strtolower(...), $language)];

        foreach ($this->transformFields as $key => $value) {
            $subtags[] = [$key, ...explode(Grammar::SEPARATOR, $value)];
        }

        return array_merge(...$subtags);
    }

    /**
     * the subtags of the extension `u`:
     * its attributes, then each key with its type
     *
     * @return list<string>
     */
    private function unicodeSubtags(): array
    {
        $subtags = [$this->unicodeAttributes];

        foreach ($this->unicodeKeywords as $key => $type) {
            $subtags[] = $type === Grammar::TYPE_OF_A_BARE_KEY
                ? [$key]
                : [$key, ...explode(Grammar::SEPARATOR, $type)];
        }

        return array_merge(...$subtags);
    }
}
