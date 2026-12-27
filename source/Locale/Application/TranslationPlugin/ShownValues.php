<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Application\TranslationPlugin;

/**
 * the texts of the values that show in the response, each once,
 * as they are and as HTML holds them,
 * which a plugin that translates the output keeps untranslated:
 * they are in the language of the page already.
 * without such a plugin nobody asks for them, and none is recorded
 *
 * @internal
 */
final class ShownValues
{
    /**
     * @var array<string, true>
     */
    private array $texts = [];

    /**
     * @param Plugins $plugins those that translate the output
     *        and keep the texts untranslated
     */
    public function __construct(private readonly Plugins $plugins) {}

    /**
     * records the text of a value and its form in HTML
     * while one of the plugins is active
     */
    public function add(string $text, string $html): void
    {
        if (!$this->plugins->hasActive()) {
            return;
        }

        foreach ([$text, $html] as $form) {
            if ($form !== '') {
                $this->texts[$form] = true;
            }
        }
    }

    /**
     * the recorded texts, in the order first recorded
     *
     * @return list<string>
     */
    public function texts(): array
    {
        return array_map(strval(...), array_keys($this->texts));
    }
}
