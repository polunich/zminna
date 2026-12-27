<?php

declare(strict_types=1);

namespace Polunich\Zminna;

use Polunich\Zminna\Locale\Application\CoreLocale;
use Polunich\Zminna\Locale\Application\CoreTranslations;
use Polunich\Zminna\Locale\Application\ListLocales;
use Polunich\Zminna\Locale\Application\PageLocale;
use Polunich\Zminna\Locale\Application\Report\FailureReports;
use Polunich\Zminna\Locale\Application\SiteLocales;
use Polunich\Zminna\Locale\Application\TranslationPlugin\HeaderTranslationPlugin;
use Polunich\Zminna\Locale\Application\TranslationPlugin\OutputTranslationPlugin;
use Polunich\Zminna\Locale\Application\TranslationPlugin\Plugins;
use Polunich\Zminna\Locale\Application\TranslationPlugin\ShownValues;
use Polunich\Zminna\Locale\Application\TranslationPlugin\TranslationPlugin;
use Polunich\Zminna\Locale\Infrastructure\PluginFunction\GlobalFunctions;
use Polunich\Zminna\Locale\Infrastructure\TranslationPlugin\Bogo;
use Polunich\Zminna\Locale\Infrastructure\TranslationPlugin\GTranslate;
use Polunich\Zminna\Locale\Infrastructure\TranslationPlugin\Polylang;
use Polunich\Zminna\Locale\Infrastructure\TranslationPlugin\TranslatePress;
use Polunich\Zminna\Locale\Infrastructure\TranslationPlugin\Weglot;
use Polunich\Zminna\Locale\Infrastructure\TranslationPlugin\WpGlobus;
use Polunich\Zminna\Locale\Infrastructure\TranslationPlugin\Wpml;
use Polunich\Zminna\Locale\Infrastructure\TranslationPlugin\WpMultilang;
use Polunich\Zminna\Locale\Infrastructure\WordPressCoreTranslations;
use Polunich\Zminna\Locale\Infrastructure\WordPressFailureReports;
use Polunich\Zminna\Locale\Infrastructure\WordPressHooks;
use Polunich\Zminna\Locale\Infrastructure\WordPressWrongUseReports;
use Polunich\Zminna\Locale\Presentation\Hook\PreservedWordsCallbacks;
use Polunich\Zminna\Locale\Presentation\Hook\VaryHeaderCallbacks;
use Polunich\Zminna\Locale\Presentation\RestApi\ListLocalesHandler;
use Polunich\Zminna\Shared\Application\ExtensionCalls;
use Polunich\Zminna\Shared\Application\Lifecycle;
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

    public PageLocale $pageLocale;

    public SiteLocales $siteLocales;

    public CoreLocale $coreLocale;

    public ListLocales $listLocales;

    private PreservedWordsCallbacks $preservedWordsCallbacks;

    private VaryHeaderCallbacks $varyHeaderCallbacks;

    public function __construct(
        Lifecycle $lifecycle,
        ExtensionCalls $extensionCalls,
    ) {
        $this->wrongUseReports = new WordPressWrongUseReports();
        $failureReports = new WordPressFailureReports();
        $coreTranslations = new WordPressCoreTranslations($failureReports);
        $translationPlugins = self::translationPlugins(
            $coreTranslations,
            $failureReports,
        );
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
        $hooks = new WordPressHooks();
        $this->siteLocales = new SiteLocales(
            $plugins,
            $coreTranslations,
            $hooks,
            $this->wrongUseReports,
        );
        $this->coreLocale = new CoreLocale(
            $coreTranslations,
        );
        $this->pageLocale = new PageLocale(
            $plugins,
            $this->siteLocales,
            $this->coreLocale,
            $hooks,
            $this->wrongUseReports,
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

    /**
     * the translation plugins, of which the first active one
     * names the locale of the page:
     * those that set the locale of WordPress come before those
     * that only translate the output, and WPML comes last,
     * since Polylang and TranslatePress answer its filters as well
     *
     * @return list<TranslationPlugin>
     */
    private static function translationPlugins(
        CoreTranslations $coreTranslations,
        FailureReports $failureReports,
    ): array {
        $functions = new GlobalFunctions();

        return [
            new Polylang($functions),
            new TranslatePress($functions),
            new Bogo($functions),
            new WpMultilang($functions),
            new WpGlobus($functions),
            new Weglot($functions, $coreTranslations, $failureReports),
            new GTranslate($functions),
            new Wpml(),
        ];
    }
}
