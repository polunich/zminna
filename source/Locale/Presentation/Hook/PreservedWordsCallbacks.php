<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Presentation\Hook;

use Polunich\Zminna\Locale\Application\TranslationPlugin\OutputTranslationPlugin;
use Polunich\Zminna\Locale\Application\TranslationPlugin\ShownValues;
use Polunich\Zminna\Shared\Presentation\Hook\GuardedCallback;

/**
 * gives the shown values to the plugins
 * that translate the output, among the words that they keep.
 * the hooks are those of the plugins, which may load later,
 * and fire only where such a plugin is active
 *
 * @internal
 */
final readonly class PreservedWordsCallbacks
{
    /**
     * @param list<OutputTranslationPlugin> $plugins
     */
    public function __construct(
        private array $plugins,
        private ShownValues $shownValues,
    ) {}

    public function addHooks(): void
    {
        foreach ($this->plugins as $plugin) {
            $switch = $plugin->preservedWordsSwitch();

            if ($switch !== null) {
                GuardedCallback::add($switch, static fn(): true => true);
            }

            GuardedCallback::add(
                $plugin->preservedWordsFilter(),
                fn(mixed $words): mixed => $this->withShownValues(
                    $words,
                    $plugin,
                ),
            );
        }
    }

    /**
     * the words that the plugin keeps, with the values shown after them;
     * a value that is no list of words is left as it is
     */
    private function withShownValues(
        mixed $words,
        OutputTranslationPlugin $plugin,
    ): mixed {
        if (!is_array($words)) {
            return $words;
        }

        return [
            ...$words,
            ...$plugin->textsPreservedBeside(
                $words,
                $this->shownValues->texts(),
            ),
        ];
    }
}
