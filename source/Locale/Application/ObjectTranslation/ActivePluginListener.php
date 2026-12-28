<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Application\ObjectTranslation;

use Polunich\Zminna\Locale\Application\TranslationPlugin\Plugins;

/**
 * passes the changes on that a translation plugin tells of
 * while it is the one that answers for the site.
 * a hook that tells of one may fire on any site,
 * as that of an update of a post
 *
 * @internal
 */
final readonly class ActivePluginListener implements TranslationChangeListener
{
    public function __construct(
        private ObjectTranslationPlugin $plugin,
        private Plugins $plugins,
        private TranslationChangeListener $listener,
    ) {}

    public function onTranslationsChanging(TranslationChange $change): void
    {
        if ($this->plugins->isActive($this->plugin)) {
            $this->listener->onTranslationsChanging($this->readable($change));
        }
    }

    public function onTranslationsChanged(TranslationChange $change): void
    {
        if ($this->plugins->isActive($this->plugin)) {
            $this->listener->onTranslationsChanged($this->readable($change));
        }
    }

    /**
     * the same change, which reads its objects through `Plugins`:
     * that read is a call to the plugin as well,
     * and each of them goes through `ExtensionCalls`
     */
    private function readable(TranslationChange $change): TranslationChange
    {
        return new TranslationChange(
            $change->type,
            $change->key,
            fn(): ?array => $this->plugins->withActive(
                static fn(): ?array => $change->objectIds(),
            ),
        );
    }
}
