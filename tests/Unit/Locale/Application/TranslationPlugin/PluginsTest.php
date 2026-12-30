<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Locale\Application\TranslationPlugin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Locale\Application\TranslationPlugin\MultilingualTextTranslationPlugin;
use Polunich\Zminna\Locale\Application\TranslationPlugin\Plugins;
use Polunich\Zminna\Locale\Application\TranslationPlugin\TranslationPlugin;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\SiteLocale;
use Polunich\Zminna\Tests\Extensions;
use Polunich\Zminna\Tests\Unit\Shared\Application\ExtensionCallStack;

final class PluginsTest extends TestCase
{
    #[Test]
    public function givesTheAnswersOfTheFirstActivePlugin(): void
    {
        $locales = [new SiteLocale(Locale::fromIdentifier('fr-FR'), true)];
        $inactive = new TranslationPluginSpy(
            false,
            'pl-PL',
            [new SiteLocale(Locale::fromIdentifier('pl-PL'), true)],
        );
        $later = new TranslationPluginSpy(
            true,
            'de-DE',
            [new SiteLocale(Locale::fromIdentifier('de-DE'), true)],
        );
        $plugins = new Plugins(
            [
                $inactive,
                new TranslationPluginSpy(true, 'fr-FR', $locales),
                $later,
            ],
            Extensions::calls(),
        );

        self::assertTrue($plugins->hasActive());
        self::assertEquals(
            Locale::fromIdentifier('fr-FR'),
            $plugins->pageLocale(),
        );
        self::assertSame($locales, $plugins->locales());
        self::assertSame(0, $inactive->pageLocaleCallCount);
        self::assertSame(0, $inactive->localesCallCount);
        self::assertSame(0, $later->pageLocaleCallCount);
        self::assertSame(0, $later->localesCallCount);
    }

    #[Test]
    public function givesNoAnswerWhereNoPluginIsActive(): void
    {
        $plugins = new Plugins(
            [
                new TranslationPluginSpy(
                    false,
                    'pl-PL',
                    [new SiteLocale(Locale::fromIdentifier('pl-PL'), true)],
                ),
            ],
            Extensions::calls(),
        );

        self::assertFalse($plugins->hasActive());
        self::assertNull($plugins->pageLocale());
        self::assertNull($plugins->locales());
    }

    /**
     * @return iterable<string, array{list<TranslationPlugin>, bool}>
     */
    public static function pluginsOfAHeader(): iterable
    {
        yield 'active plugin of a header' => [
            [new HeaderTranslationPluginStub('X-Acme-Lang')],
            true,
        ];
        yield 'plugin of a header that is not active' => [
            [new HeaderTranslationPluginStub('X-Acme-Lang', isActive: false)],
            false,
        ];
        yield 'plugin of a header after the active one' => [
            [
                new TranslationPluginSpy(),
                new HeaderTranslationPluginStub('X-Acme-Lang'),
            ],
            false,
        ];
        yield 'no plugin' => [[], false];
    }

    /**
     * @param list<TranslationPlugin> $translationPlugins
     */
    #[Test]
    #[DataProvider('pluginsOfAHeader')]
    public function tellsWhetherTheActivePluginTakesTheLocaleFromAHeader(
        array $translationPlugins,
        bool $takesLocaleFromHeader,
    ): void {
        $plugins = new Plugins($translationPlugins, Extensions::calls());

        self::assertSame(
            $takesLocaleFromHeader,
            $plugins->takesLocaleFromHeader(),
        );
    }

    #[Test]
    public function givesTheTextOfTheLocaleOutOfAMultilingualText(): void
    {
        $plugins = new Plugins(
            [new MultilingualTextTranslationPluginFake()],
            Extensions::calls(),
        );

        self::assertSame(
            'Tasse',
            $plugins->textIn(
                Locale::fromIdentifier('de-DE'),
                'en_US=mug&de_DE=Tasse',
            ),
        );
    }

    /**
     * @return iterable<string, array{list<TranslationPlugin>}>
     */
    public static function pluginsWithoutMultilingualTexts(): iterable
    {
        yield 'no plugin' => [[]];
        yield 'plugin that is not active' => [
            [new MultilingualTextTranslationPluginFake(isActive: false)],
        ];
        yield 'plugin after the active one' => [
            [
                new TranslationPluginSpy(),
                new MultilingualTextTranslationPluginFake(),
            ],
        ];
    }

    /**
     * @param list<TranslationPlugin> $translationPlugins
     */
    #[Test]
    #[DataProvider('pluginsWithoutMultilingualTexts')]
    public function leavesATextAsItIsWhereTheActivePluginKeepsNoTranslationsInIt(
        array $translationPlugins,
    ): void {
        $plugins = new Plugins($translationPlugins, Extensions::calls());

        self::assertSame(
            'en_US=mug&de_DE=Tasse',
            $plugins->textIn(
                Locale::fromIdentifier('de-DE'),
                'en_US=mug&de_DE=Tasse',
            ),
        );
    }

    /**
     * each answer that the translation plugins are asked for,
     * with the calls that the active plugin gets for it
     *
     * @return iterable<string, array{\Closure(Plugins): mixed, list<string>}>
     */
    public static function answers(): iterable
    {
        yield 'whether one is active' => [
            static fn(Plugins $plugins): bool => $plugins->hasActive(),
            ['isActive'],
        ];
        yield 'locale of the page' => [
            static fn(Plugins $plugins): ?Locale
                => $plugins->pageLocale(),
            ['isActive', 'pageLocale'],
        ];
        yield 'whether the locale comes from a header' => [
            static fn(Plugins $plugins): bool
                => $plugins->takesLocaleFromHeader(),
            ['isActive'],
        ];
        yield 'locales' => [
            static fn(Plugins $plugins): ?array => $plugins->locales(),
            ['isActive', 'locales'],
        ];
        yield 'text of a locale' => [
            static fn(Plugins $plugins): string
                => $plugins->textIn(Locale::fromIdentifier('uk'), 'a'),
            ['isActive', 'textIn'],
        ];
    }

    /**
     * @param \Closure(Plugins): mixed $answer
     * @param list<string> $calls
     */
    #[Test]
    #[DataProvider('answers')]
    public function asksAPluginInACallThatTheCallStackShows(
        \Closure $answer,
        array $calls,
    ): void {
        $plugin = new class implements MultilingualTextTranslationPlugin {
            /**
             * whether the call stack showed each call, by its method
             *
             * @var array<string, bool>
             */
            public array $shown = [];

            public function isActive(): bool
            {
                $this->shown[__FUNCTION__] = ExtensionCallStack::showsACall();

                return true;
            }

            public function pageLocale(): ?Locale
            {
                $this->shown[__FUNCTION__] = ExtensionCallStack::showsACall();

                return null;
            }

            public function locales(): ?array
            {
                $this->shown[__FUNCTION__] = ExtensionCallStack::showsACall();

                return null;
            }

            public function textIn(Locale $locale, string $text): string
            {
                $this->shown[__FUNCTION__] = ExtensionCallStack::showsACall();

                return $text;
            }
        };

        $answer(new Plugins([$plugin], Extensions::calls()));

        self::assertSame(array_fill_keys($calls, true), $plugin->shown);
    }
}
