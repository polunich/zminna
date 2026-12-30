<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Locale\Infrastructure\TranslationPlugin\Bogo;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Infrastructure\PluginFunction\StaticProperty;
use Polunich\Zminna\Locale\Infrastructure\TranslationPlugin\Bogo\TermNames;
use Polunich\Zminna\Shared\Infrastructure\WordPressSites;
use Polunich\Zminna\Shared\Presentation\Hook\GuardedHookCallbacks;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;
use Polunich\Zminna\Tests\Integration\Locale\Infrastructure\PluginFunction\PluginFunctionsSpy;
use Polunich\Zminna\Tests\Unit\Locale\Application\ObjectTranslation\TranslationChangeListenerSpy;
use Polunich\Zminna\Tests\Unit\Shared\Application\RuntimeCacheStub;

final class TermNamesTest extends WordPressTestCase
{
    #[Test]
    public function readsTermsWithTheirNamesInTheLocale(): void
    {
        $names = new \ArrayObject(['de_DE' => 'Tassen', 'en_US' => 'Mugs']);
        TermNamesFake::$loadedLocales = [];
        TermNamesFake::load($names, 'en_US');
        $termNames = self::termNames($names);
        $read = static fn(string $locale): mixed => $termNames
            ->readIn(Locale::fromIdentifier($locale), TermNamesFake::name(...));

        self::assertSame('Tassen', $read('de_DE'));
        self::assertSame('Mugs', TermNamesFake::name());
        self::assertSame('Tassen', $read('de_DE'));
        self::assertNull($read('de_AT'));
        self::assertSame('Mugs', TermNamesFake::name());
        self::assertSame(
            ['en_US', 'de_DE', 'de_AT'],
            TermNamesFake::$loadedLocales,
        );
    }

    #[Test]
    public function looksOnceForTheNamesOfALocaleWithoutAFile(): void
    {
        $termNames = self::termNames(new \ArrayObject());
        TermNamesFake::$loadedLocales = [];

        $termNames->readIn(
            Locale::fromIdentifier('de-DE'),
            TermNamesFake::name(...),
        );
        $termNames->readIn(
            Locale::fromIdentifier('de-DE'),
            TermNamesFake::name(...),
        );

        self::assertSame(['de_DE'], TermNamesFake::$loadedLocales);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function localesOfTheSerbianNames(): iterable
    {
        yield 'locale' => ['sr-Latn'];
        yield 'locale with an extension' => ['sr-Latn-u-nu-latn'];
    }

    /**
     * the name of a language file may have its letters in another case,
     * as `sr_latn.mo`, and Bogo then keeps the names under `sr_latn`
     */
    #[Test]
    #[DataProvider('localesOfTheSerbianNames')]
    public function loadsTheNamesOfALocaleByTheNameThatBogoKnows(
        string $identifier,
    ): void {
        $names = new \ArrayObject(['sr_latn' => "\u{0160}olje"]);

        self::assertSame(
            "\u{0160}olje",
            self::termNames($names, ['sr_latn'])
                ->readIn(
                    Locale::fromIdentifier($identifier),
                    TermNamesFake::name(...),
                ),
        );
    }

    /**
     * Bogo of another version may give no list of its locales
     */
    #[Test]
    public function loadsTheNamesOfALocaleByItsNameInWordPressWithoutAList(
    ): void {
        $names = new \ArrayObject(['sr_Latn' => "\u{0160}olje"]);

        self::assertSame(
            "\u{0160}olje",
            self::termNames($names, 'sr_latn')
                ->readIn(
                    Locale::fromIdentifier('sr-Latn'),
                    TermNamesFake::name(...),
                ),
        );
    }

    #[Test]
    public function readsTermsWithTheNamesOfTheirSite(): void
    {
        self::skipWithoutNetwork();
        $siteId = self::factory()->blog->create();
        $termNames = new TermNames(
            new PluginFunctionsSpy([
                'bogo_available_locales' => static fn(): array => ['de_DE'],
                'Bogo_POMO::import' => static fn(string $locale): bool
                    => TermNamesFake::load(
                        new \ArrayObject([$locale => get_bloginfo('name')]),
                        $locale,
                    ),
            ]),
            new StaticProperty(TermNamesFake::class, 'name'),
            new GuardedHookCallbacks(),
            new WordPressSites(),
            new RuntimeCacheStub(),
        );
        $read = static fn(): mixed => $termNames
            ->readIn(Locale::fromIdentifier('de-DE'), TermNamesFake::name(...));
        update_option('blogname', 'first');
        update_blog_option($siteId, 'blogname', 'second');

        $name = $read();
        switch_to_blog($siteId);

        try {
            $nameOfOtherSite = $read();
        } finally {
            restore_current_blog();
        }

        self::assertSame(['first', 'second'], [$name, $nameOfOtherSite]);
    }

    #[Test]
    public function bringsTheNamesOfTheRequestBackAfterAReadThatThrows(): void
    {
        $names = new \ArrayObject(['de_DE' => 'Tassen', 'en_US' => 'Mugs']);
        TermNamesFake::load($names, 'en_US');
        $exception = new \RuntimeException('no term');
        $caught = null;

        try {
            self::termNames($names)->readIn(
                Locale::fromIdentifier('de-DE'),
                static fn(): never => throw $exception,
            );
        } catch (\RuntimeException $caught) {
        }

        self::assertSame($exception, $caught);
        self::assertSame('Mugs', TermNamesFake::name());
    }

    /**
     * a file of names that is not whole
     */
    #[Test]
    public function bringsTheNamesOfTheRequestBackWhereOthersDoNotLoad(): void
    {
        TermNamesFake::load(new \ArrayObject(['en_US' => 'Mugs']), 'en_US');
        $exception = new \RuntimeException('no names');
        $caught = null;
        $termNames = new TermNames(
            new PluginFunctionsSpy([
                'bogo_available_locales' => static fn(): array => ['de_DE'],
                'Bogo_POMO::import' => static fn(): never => throw $exception,
            ]),
            new StaticProperty(TermNamesFake::class, 'name'),
            new GuardedHookCallbacks(),
            new WordPressSites(),
            new RuntimeCacheStub(),
        );

        try {
            $termNames
                ->readIn(
                    Locale::fromIdentifier('de-DE'),
                    TermNamesFake::name(...),
                );
        } catch (\RuntimeException $caught) {
        }

        self::assertSame($exception, $caught);
        self::assertSame('Mugs', TermNamesFake::name());
    }

    /**
     * Bogo of another version may keep the names elsewhere
     */
    #[Test]
    public function readsTermsAsTheyAreWhereTheNamesAreNotFound(): void
    {
        TermNamesFake::load(new \ArrayObject(['en_US' => 'Mugs']), 'en_US');
        $termNames = new TermNames(
            new PluginFunctionsSpy(),
            new StaticProperty('Bogo_POMO', 'mo'),
            new GuardedHookCallbacks(),
            new WordPressSites(),
            new RuntimeCacheStub(),
        );

        self::assertSame(
            'Mugs',
            $termNames
                ->readIn(
                    Locale::fromIdentifier('de-DE'),
                    TermNamesFake::name(...),
                ),
        );
    }

    #[Test]
    public function loadsTheNamesAgainAfterAFlushOfTheCache(): void
    {
        $names = new \ArrayObject(['de_DE' => 'Tassen']);
        $runtimeCache = new RuntimeCacheStub();
        $termNames = self::termNames($names, runtimeCache: $runtimeCache);
        $read = static fn(): mixed => $termNames
            ->readIn(Locale::fromIdentifier('de-DE'), TermNamesFake::name(...));
        self::assertSame('Tassen', $read());

        $names['de_DE'] = 'Becher';
        self::assertSame('Tassen', $read());
        $runtimeCache->lastFlushTime = '0.25 2';

        self::assertSame('Becher', $read());
    }

    #[Test]
    public function readsTheNamesThatBogoSavesAndTellsOfEveryTerm(): void
    {
        $names = new \ArrayObject(['de_DE' => 'Tassen']);
        $termNames = self::termNames($names);
        $listener = new TranslationChangeListenerSpy();
        $termNames->addChangeListener($listener);
        $read = static fn(): mixed => $termNames
            ->readIn(Locale::fromIdentifier('de-DE'), TermNamesFake::name(...));
        self::assertSame('Tassen', $read());
        $address = 'https://example.org/wp-admin/admin.php?page=bogo-texts'
            . '&locale=de_DE&message=translation_saved&paged=1';

        $names['de_DE'] = 'Becher';
        $location = apply_filters('wp_redirect', $address, 302);

        self::assertSame($address, $location);
        self::assertSame('Becher', $read());
        self::assertSame([['changed', 'term', null]], $listener->rows);
    }

    /**
     * a callback of any priority may read the terms
     */
    #[Test]
    public function givesTheNamesThatBogoSavesToTheCallbacksOfTheHook(): void
    {
        $names = new \ArrayObject(['de_DE' => 'Tassen']);
        $termNames = self::termNames($names);
        $read = static fn(): mixed => $termNames
            ->readIn(Locale::fromIdentifier('de-DE'), TermNamesFake::name(...));
        $read();
        $name = null;
        add_filter(
            'wp_redirect',
            static function (string $location) use ($read, &$name): string {
                $name = $read();

                return $location;
            },
            1,
        );

        $names['de_DE'] = 'Becher';
        apply_filters(
            'wp_redirect',
            'https://example.org/?page=bogo-texts&message=translation_saved',
            302,
        );

        self::assertSame('Becher', $name);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function otherLocations(): iterable
    {
        $page = 'https://example.org/wp-admin/admin.php?page=';

        yield 'names that were not saved' => [
            "{$page}bogo-texts&message=translation_failed",
        ];
        yield 'page of the names' => ["{$page}bogo-texts"];
        yield 'another page' => ["{$page}acme&message=translation_saved"];
        yield 'address without a query' => ['https://example.org/'];
        yield 'no address' => [false];
        yield 'list in place of an address' => [['https://example.org/']];
    }

    #[Test]
    #[DataProvider('otherLocations')]
    public function tellsOfNoTermAsWordPressLeadsElsewhere(
        mixed $location,
    ): void {
        $listener = new TranslationChangeListenerSpy();
        self::termNames(new \ArrayObject())->addChangeListener($listener);

        self::assertSame(
            $location,
            apply_filters('wp_redirect', $location, 302),
        );
        self::assertSame([], $listener->rows);
    }

    /**
     * the names as `Bogo_POMO` loads them
     *
     * @param \ArrayObject<string, string> $names by locale
     * @param mixed $locales those of the site, a list of their names
     */
    private static function termNames(
        \ArrayObject $names,
        mixed $locales = ['en_US', 'de_DE'],
        RuntimeCacheStub $runtimeCache = new RuntimeCacheStub(),
    ): TermNames {
        $termNames = new TermNames(
            new PluginFunctionsSpy([
                'bogo_available_locales' => static fn(): mixed => $locales,
                'Bogo_POMO::import' => static fn(string $locale): bool
                    => TermNamesFake::load($names, $locale),
            ]),
            new StaticProperty(TermNamesFake::class, 'name'),
            new GuardedHookCallbacks(),
            new WordPressSites(),
            $runtimeCache,
        );
        $termNames->addHooks();

        return $termNames;
    }
}
