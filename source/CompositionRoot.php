<?php

declare(strict_types=1);

namespace Polunich\Zminna;

use Polunich\WpJsonApi\Api;
use Polunich\WpJsonApi\JsonApi;
use Polunich\Zminna\Replacement\Application\Replacer\LatePlaceholderReplacer;
use Polunich\Zminna\Shared\Application\ExtensionCalls;
use Polunich\Zminna\Shared\Infrastructure\WordPressCurrentHooks;
use Polunich\Zminna\Shared\Infrastructure\WordPressLifecycle;
use Polunich\Zminna\Shared\Infrastructure\WordPressRuntimeCache;
use Polunich\Zminna\Shared\Infrastructure\WordPressSites;
use Polunich\Zminna\Shared\Presentation\Hook\GuardedHookCallbacks;
use Polunich\Zminna\Shared\Presentation\RestApi\EndpointContainer;

/**
 * builds the objects of the plugin and has them add their hooks,
 * keeps the service that `zminna()` returns,
 * and registers the routes of `RestApi` over the same objects
 *
 * @internal
 */
final class CompositionRoot
{
    /**
     * the service of the composition that added its hooks last
     */
    private static ?Zminna $zminna = null;

    /**
     * the service that `zminna()` returns, which shares its objects
     * with the hooks, so that a change it announces
     * reaches the results that they remember
     *
     * @throws \LogicException before a composition adds its hooks,
     *         which the main file does right after it loads `zminna()`
     */
    public static function zminna(): Zminna
    {
        if (self::$zminna === null) {
            throw new \LogicException(
                'zminna() is called before CompositionRoot::compose().',
            );
        }

        return self::$zminna;
    }

    public function compose(): void
    {
        $lifecycle = new WordPressLifecycle();
        $sites = new WordPressSites();
        $runtimeCache = new WordPressRuntimeCache();
        $currentHooks = new WordPressCurrentHooks();
        $extensionCalls = new ExtensionCalls($currentHooks);
        $latePlaceholderReplacer = new LatePlaceholderReplacer();
        $localeComposition = new LocaleComposition(
            $lifecycle,
            $sites,
            $runtimeCache,
            $extensionCalls,
            new GuardedHookCallbacks(),
        );
        $sourceComposition = new SourceComposition(
            $lifecycle,
            $sites,
            $runtimeCache,
            $currentHooks,
            $extensionCalls,
            $localeComposition,
            $latePlaceholderReplacer,
        );
        $replacementComposition = new ReplacementComposition(
            $lifecycle,
            $sites,
            $runtimeCache,
            $localeComposition->shownValues,
            $sourceComposition->reader,
        );
        $latePlaceholderReplacer->setPlaceholderReplacer(
            $replacementComposition->placeholderReplacer,
        );

        $sourceComposition->addHooks();
        $localeComposition->addHooks();
        $replacementComposition->addHooks();

        self::$zminna = new Facade(
            $replacementComposition->replaceTags,
            $replacementComposition->replacePlaceholders,
            $sourceComposition->announceChange,
            $sourceComposition->writeTag,
            $sourceComposition->previewTag,
            $replacementComposition->findTags,
            $sourceComposition->searchSuggestions,
            $sourceComposition->listSources,
            $sourceComposition->listFormatters,
            $replacementComposition->listTextAttributes,
            $localeComposition->listLocales,
            $replacementComposition->wrongUseReports,
            $sourceComposition->wrongUseReports,
            $localeComposition->wrongUseReports,
        );
        $endpoints = new EndpointContainer(
            ...$sourceComposition->endpointEntries(),
            ...$localeComposition->endpointEntries(),
            ...$replacementComposition->endpointEntries(),
        );
        JsonApi::register(
            static fn(): Api => RestApi::define()
                ->container($endpoints)
                ->build(),
        );

        // the callbacks of the filters that it applies may call `zminna()`
        $replacementComposition->addHooksOnceInitEnds();
    }
}
