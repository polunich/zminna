<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Infrastructure\TranslationPlugin\Bogo;

use Polunich\Zminna\Locale\Application\ObjectTranslation\TranslationChange;
use Polunich\Zminna\Locale\Application\ObjectTranslation\TranslationChangeListener;
use Polunich\Zminna\Locale\Domain\Code;
use Polunich\Zminna\Locale\Infrastructure\PluginFunction\PluginFunctions;
use Polunich\Zminna\Locale\Infrastructure\PluginFunction\StaticProperty;
use Polunich\Zminna\Shared\Application\HookCallbacks;
use Polunich\Zminna\Shared\Application\RuntimeCache;
use Polunich\Zminna\Shared\Application\RuntimeCachedObject;
use Polunich\Zminna\Shared\Application\Sites;
use Polunich\Zminna\Shared\Domain\ObjectType;

/**
 * the names of the terms in Bogo, which keeps a file of them for each locale.
 * Bogo loads the file of the request on `init`,
 * and names each term from it as WordPress reads the term.
 * it fires no hook as it saves a file:
 * the page of the names then leads the browser to an address that says so
 *
 * @internal
 */
final readonly class TermNames
{
    /**
     * the names, as `Bogo_POMO` keeps them,
     * by the ID of the site and the code of the locale;
     * null for a locale without a file
     *
     * @var RuntimeCachedObject<\ArrayObject<string, mixed>>
     */
    private RuntimeCachedObject $namesByLocale;

    /**
     * @param StaticProperty $loadedNames the names that Bogo loaded
     */
    public function __construct(
        private PluginFunctions $functions,
        private StaticProperty $loadedNames,
        private HookCallbacks $hookCallbacks,
        private Sites $sites,
        RuntimeCache $runtimeCache,
    ) {
        $this->namesByLocale = new RuntimeCachedObject(
            $runtimeCache,
            self::noNames(...),
        );
    }

    /**
     * forgets the names as Bogo saves others,
     * before any other callback reads them
     */
    public function addHooks(): void
    {
        $this->addSaveCallback(
            fn() => $this->namesByLocale->current()->exchangeArray([]),
            PHP_INT_MIN,
        );
    }

    public function addChangeListener(TranslationChangeListener $listener): void
    {
        $this->addSaveCallback(
            static fn() => $listener->onTranslationsChanged(
                TranslationChange::ofAnyObject(ObjectType::Term),
            ),
            10,
        );
    }

    /**
     * the read gets the names of the terms in the locale,
     * or their stored names where the locale has no file.
     * where Bogo no longer keeps the names as this class reads them,
     * the terms show in the locale of the request
     *
     * @template T
     *
     * @param \Closure(): T $read
     *
     * @return T
     */
    public function readIn(Code $locale, \Closure $read): mixed
    {
        if (!$this->loadedNames->exists()) {
            return $read();
        }

        $namesOfRequest = $this->loadedNames->value();

        try {
            $this->loadedNames->setValue($this->namesIn($locale));

            return $read();
        } finally {
            $this->loadedNames->setValue($namesOfRequest);
        }
    }

    /**
     * the names in the locale, read once in a request.
     * it leaves other names loaded than it found
     */
    private function namesIn(Code $locale): mixed
    {
        $namesByLocale = $this->namesByLocale->current();
        $key = "{$this->sites->currentId()} {$locale->text()}";

        if (!$namesByLocale->offsetExists($key)) {
            $this->loadedNames->setValue(null);
            $this->functions
                ->call('Bogo_POMO::import', $this->localeName($locale));
            $namesByLocale[$key] = $this->loadedNames->value();
        }

        return $namesByLocale[$key];
    }

    /**
     * @return \ArrayObject<string, mixed>
     */
    private static function noNames(): \ArrayObject
    {
        return new \ArrayObject();
    }

    /**
     * the name by which Bogo knows the locale, or its code for one
     * that Bogo does not show the site in
     */
    private function localeName(Code $locale): string
    {
        $names = $this->functions->call('bogo_available_locales');

        foreach (is_array($names) ? $names : [] as $name) {
            if (
                is_string($name)
                && Code::tryFrom($name)?->equals($locale) === true
            ) {
                return $name;
            }
        }

        return $locale->text();
    }

    /**
     * has the callback run once Bogo has saved the names of a locale
     *
     * @param \Closure(): mixed $callback
     */
    private function addSaveCallback(\Closure $callback, int $priority): void
    {
        $this->hookCallbacks->add(
            'wp_redirect',
            static function (mixed $location) use ($callback): mixed {
                if (self::tellsOfSave($location)) {
                    $callback();
                }

                return $location;
            },
            $priority,
        );
    }

    /**
     * whether the address is the one to which Bogo leads after a save
     */
    private static function tellsOfSave(mixed $location): bool
    {
        $query = is_string($location)
            ? wp_parse_url($location, PHP_URL_QUERY)
            : null;

        if (!is_string($query)) {
            return false;
        }

        wp_parse_str($query, $arguments);

        return ($arguments['page'] ?? null) === 'bogo-texts'
            && ($arguments['message'] ?? null) === 'translation_saved';
    }
}
