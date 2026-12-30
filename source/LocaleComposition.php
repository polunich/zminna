<?php

declare(strict_types=1);

namespace Polunich\Zminna;

use Polunich\Zminna\Locale\Application\CoreLocale;
use Polunich\Zminna\Locale\Application\DeterminePageLocale;
use Polunich\Zminna\Locale\Application\ListLocales;
use Polunich\Zminna\Locale\Application\ObjectTranslation\ObjectTranslations;
use Polunich\Zminna\Locale\Application\SiteLocales;
use Polunich\Zminna\Locale\Application\TranslationPlugin\HeaderTranslationPlugin;
use Polunich\Zminna\Locale\Application\TranslationPlugin\OutputTranslationPlugin;
use Polunich\Zminna\Locale\Application\TranslationPlugin\Plugins;
use Polunich\Zminna\Locale\Application\TranslationPlugin\ShownValues;
use Polunich\Zminna\Locale\Application\TranslationPlugin\TranslationPlugin;
use Polunich\Zminna\Locale\Infrastructure\PluginFunction\GlobalFunctions;
use Polunich\Zminna\Locale\Infrastructure\PluginFunction\StaticProperty;
use Polunich\Zminna\Locale\Infrastructure\TranslationPlugin\Bogo\Bogo;
use Polunich\Zminna\Locale\Infrastructure\TranslationPlugin\GTranslate;
use Polunich\Zminna\Locale\Infrastructure\TranslationPlugin\Polylang;
use Polunich\Zminna\Locale\Infrastructure\TranslationPlugin\TranslatePress;
use Polunich\Zminna\Locale\Infrastructure\TranslationPlugin\Weglot;
use Polunich\Zminna\Locale\Infrastructure\TranslationPlugin\WpGlobus;
use Polunich\Zminna\Locale\Infrastructure\TranslationPlugin\Wpml\Wpml;
use Polunich\Zminna\Locale\Infrastructure\TranslationPlugin\WpMultilang;
use Polunich\Zminna\Locale\Infrastructure\WordPressCoreTranslations;
use Polunich\Zminna\Locale\Infrastructure\WordPressFailureReports;
use Polunich\Zminna\Locale\Infrastructure\WordPressHooks;
use Polunich\Zminna\Locale\Infrastructure\WordPressWrongUseReports;
use Polunich\Zminna\Locale\Presentation\Hook\PreservedWordsCallbacks;
use Polunich\Zminna\Locale\Presentation\Hook\VaryHeaderCallbacks;
use Polunich\Zminna\Locale\Presentation\RestApi\ListLocalesHandler;
use Polunich\Zminna\Shared\Application\ExtensionCalls;
use Polunich\Zminna\Shared\Application\HookCallbacks;
use Polunich\Zminna\Shared\Application\Lifecycle;
use Polunich\Zminna\Shared\Application\RuntimeCache;
use Polunich\Zminna\Shared\Application\Sites;
use Polunich\Zminna\Shared\Presentation\RestApi\Refusals;

/**
 * builds the objects of the module `Locale`
 * and has them add their hooks
 *
 * @internal
 */
final readonly class LocaleComposition
{
    public WordPressWrongUseReports $wrongUseReports;

    public ShownValues $shownValues;

    public Plugins $translationPlugins;

    public ObjectTranslations $objectTranslations;

    public DeterminePageLocale $determinePageLocale;

    public SiteLocales $siteLocales;

    public CoreLocale $coreLocale;

    public ListLocales $listLocales;

    private PreservedWordsCallbacks $preservedWordsCallbacks;

    private VaryHeaderCallbacks $varyHeaderCallbacks;

    private Bogo $bogo;

    private WpMultilang $wpMultilang;

    private Wpml $wpml;

    public function __construct(
        Lifecycle $lifecycle,
        Sites $sites,
        RuntimeCache $runtimeCache,
        ExtensionCalls $extensionCalls,
        HookCallbacks $hookCallbacks,
    ) {
        $this->wrongUseReports = new WordPressWrongUseReports();
        $failureReports = new WordPressFailureReports();
        $coreTranslations = new WordPressCoreTranslations(
            $failureReports,
            $sites,
        );
        $functions = new GlobalFunctions();
        $this->bogo = new Bogo(
            $functions,
            new StaticProperty('Bogo_POMO', 'mo'),
            $hookCallbacks,
            $sites,
            $runtimeCache,
        );
        $this->wpMultilang = new WpMultilang($functions, $hookCallbacks);
        $this->wpml = new Wpml($hookCallbacks);
        // the first active one names the locale of the page:
        // those that set the locale of WordPress come before those
        // that only translate the output, and WPML comes last,
        // since Polylang and TranslatePress answer its filters as well
        $translationPlugins = [
            new Polylang($functions, $hookCallbacks),
            new TranslatePress($functions),
            $this->bogo,
            $this->wpMultilang,
            new WpGlobus($functions),
            new Weglot($functions, $coreTranslations, $failureReports),
            new GTranslate($functions),
            $this->wpml,
        ];
        $outputTranslators = array_values(array_filter(
            $translationPlugins,
            static fn(TranslationPlugin $plugin): bool
                => $plugin instanceof OutputTranslationPlugin,
        ));
        $this->shownValues = new ShownValues(
            new Plugins($outputTranslators, $extensionCalls),
        );
        $this->preservedWordsCallbacks = new PreservedWordsCallbacks(
            $outputTranslators,
            $this->shownValues,
        );
        $this->varyHeaderCallbacks = new VaryHeaderCallbacks(
            array_values(array_filter(
                $translationPlugins,
                static fn(TranslationPlugin $plugin): bool
                    => $plugin instanceof HeaderTranslationPlugin,
            )),
            $extensionCalls,
        );
        $plugins = new Plugins($translationPlugins, $extensionCalls);
        $this->translationPlugins = $plugins;
        $this->objectTranslations = new ObjectTranslations($plugins);
        $hooks = new WordPressHooks();
        $this->siteLocales = new SiteLocales(
            $plugins,
            $coreTranslations,
            $hooks,
            $this->wrongUseReports,
            $sites,
        );
        $this->coreLocale = new CoreLocale(
            $coreTranslations,
        );
        $this->determinePageLocale = new DeterminePageLocale(
            $plugins,
            $this->siteLocales,
            $this->coreLocale,
            $hooks,
            $this->wrongUseReports,
            $sites,
        );
        $this->listLocales = new ListLocales(
            $this->siteLocales,
            $lifecycle,
        );
    }

    public function addHooks(): void
    {
        $this->preservedWordsCallbacks->addHooks();
        $this->varyHeaderCallbacks->addHooks();
        $this->bogo->addHooks();
        $this->wpMultilang->addHooks();
        $this->wpml->addHooks();
    }

    /**
     * the handlers of the routes of the module
     *
     * @return list<object>
     */
    public function endpointEntries(): array
    {
        return [
            new ListLocalesHandler(
                $this->listLocales,
                new Refusals($this->wrongUseReports),
            ),
        ];
    }
}
