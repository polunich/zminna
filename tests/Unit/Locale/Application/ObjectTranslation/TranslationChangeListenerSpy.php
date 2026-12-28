<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Locale\Application\ObjectTranslation;

use Polunich\Zminna\Locale\Application\ObjectTranslation\ObjectTranslationPlugin;
use Polunich\Zminna\Locale\Application\ObjectTranslation\TranslationChange;
use Polunich\Zminna\Locale\Application\ObjectTranslation\TranslationChangeListener;

/**
 * records the changes that it is told of,
 * with the objects that they name at the time of the call
 */
final class TranslationChangeListenerSpy implements TranslationChangeListener
{
    /**
     * the moment, `changing` or `changed`, the type of the objects
     * and their IDs in ascending order: their order means nothing
     *
     * @var list<array{string, string, list<int>|null}>
     */
    public array $rows = [];

    /**
     * the changes themselves, in the order of the rows
     *
     * @var list<TranslationChange>
     */
    public array $changes = [];

    /**
     * a spy that the plugin tells of its changes
     */
    public static function on(ObjectTranslationPlugin $plugin): self
    {
        $spy = new self();
        $plugin->addChangeListener($spy);

        return $spy;
    }

    public function onTranslationsChanging(TranslationChange $change): void
    {
        $this->record('changing', $change);
    }

    public function onTranslationsChanged(TranslationChange $change): void
    {
        $this->record('changed', $change);
    }

    private function record(string $moment, TranslationChange $change): void
    {
        $ids = $change->objectIds();

        if ($ids !== null) {
            sort($ids);
        }

        $this->rows[] = [$moment, $change->type->value, $ids];
        $this->changes[] = $change;
    }
}
