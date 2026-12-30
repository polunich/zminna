<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Infrastructure\TranslationPlugin\Bogo;

use Polunich\Zminna\Locale\Application\ObjectTranslation\ObjectReadTranslationPlugin;
use Polunich\Zminna\Locale\Application\ObjectTranslation\ObjectTranslationPlugin;
use Polunich\Zminna\Locale\Application\ObjectTranslation\TranslationChangeListener;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Infrastructure\PluginFunction\PluginFunctions;
use Polunich\Zminna\Locale\Infrastructure\PluginFunction\PluginLocales;
use Polunich\Zminna\Locale\Infrastructure\PluginFunction\StaticProperty;
use Polunich\Zminna\Shared\Application\HookCallbacks;
use Polunich\Zminna\Shared\Application\RuntimeCache;
use Polunich\Zminna\Shared\Application\Sites;
use Polunich\Zminna\Shared\Domain\ObjectType;

/**
 * Bogo, which sets the locale of WordPress to that of the request,
 * so that WordPress gives the locale of the page;
 * its locales are those of `bogo_available_locales()`.
 * it translates a post by another post, and a term by another name
 *
 * @internal
 */
final readonly class Bogo implements ObjectReadTranslationPlugin, ObjectTranslationPlugin
{
    private PostGroups $postGroups;

    private TermNames $termNames;

    /**
     * @param StaticProperty $loadedTermNames the names that Bogo loaded,
     *        which no function of it gives back
     */
    public function __construct(
        private PluginFunctions $functions,
        StaticProperty $loadedTermNames,
        HookCallbacks $hookCallbacks,
        Sites $sites,
        RuntimeCache $runtimeCache,
    ) {
        $this->postGroups = new PostGroups(
            $functions,
            $hookCallbacks,
            $sites,
            $runtimeCache,
        );
        $this->termNames = new TermNames(
            $functions,
            $loadedTermNames,
            $hookCallbacks,
            $sites,
            $runtimeCache,
        );
    }

    /**
     * adds the hooks by which it forgets the groups of posts
     * and the names of terms that change after it has read them
     */
    public function addHooks(): void
    {
        $this->postGroups->addHooks();
        $this->termNames->addHooks();
    }

    public function isActive(): bool
    {
        return $this->functions->has('bogo_available_locales');
    }

    public function pageLocale(): ?Locale
    {
        return null;
    }

    public function locales(): ?array
    {
        return PluginLocales::fromNames(
            $this->functions->call('bogo_available_locales'),
        );
    }

    public function translations(ObjectType $type, array $ids): array
    {
        return $type === ObjectType::Post
            ? $this->postGroups->translations($ids)
            : [];
    }

    public function addChangeListener(TranslationChangeListener $listener): void
    {
        $this->postGroups->addChangeListener($listener);
        $this->termNames->addChangeListener($listener);
    }

    public function readIn(
        Locale $locale,
        ObjectType $type,
        \Closure $read,
    ): mixed {
        return $type === ObjectType::Term
            ? $this->termNames->readIn($locale, $read)
            : $read();
    }
}
