<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Application\TranslationPlugin;

/**
 * a translation plugin that translates the output of WordPress,
 * and keeps the words that a filter of its own gives untranslated
 *
 * @internal
 */
interface OutputTranslationPlugin extends TranslationPlugin
{
    /**
     * the name of the filter that gives the plugin
     * the list of the words that it keeps
     */
    public function preservedWordsFilter(): string;

    /**
     * the name of the filter that turns the keeping of words on,
     * or null where the plugin always keeps them
     */
    public function preservedWordsSwitch(): ?string;

    /**
     * those of the texts that the plugin can keep beside the words
     *
     * @param array<mixed> $words
     * @param list<string> $texts
     *
     * @return list<string>
     */
    public function textsPreservedBeside(array $words, array $texts): array;
}
