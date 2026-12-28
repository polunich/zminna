<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Locale\Application\TranslationPlugin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Locale\Application\TranslationPlugin\MultilingualTextTranslationPlugin;
use Polunich\Zminna\Locale\Application\TranslationPlugin\Plugins;
use Polunich\Zminna\Locale\Application\TranslationPlugin\TranslationPlugin;
use Polunich\Zminna\Locale\Domain\Code;
use Polunich\Zminna\Locale\Domain\SiteLocale;
use Polunich\Zminna\Tests\Extensions;
use Polunich\Zminna\Tests\Unit\Shared\Application\ExtensionCallStack;

final class PluginsTest extends TestCase
{
    #[Test]
    public function givesTheAnswersOfTheFirstActivePlugin(): void
    {
        $locales = [new SiteLocale('fr_FR', true)];
        $inactive = new TranslationPluginSpy(
            false,
            'pl_PL',
            [new SiteLocale('pl_PL', true)],
        );
        $later = new TranslationPluginSpy(
            true,
            'de_DE',
            [new SiteLocale('de_DE', true)],
        );
        $plugins = new Plugins(
            [
                $inactive,
                new TranslationPluginSpy(true, 'fr_FR', $locales),
                $later,
            ],
            Extensions::calls(),
        );

        self::assertTrue($plugins->hasActive());
        self::assertSame('fr_FR', $plugins->pageLocaleCode()?->text());
        self::assertSame($locales, $plugins->locales());
        self::assertSame(0, $inactive->pageLocaleCodeCallCount);
        self::assertSame(0, $inactive->localesCallCount);
        self::assertSame(0, $later->pageLocaleCodeCallCount);
        self::assertSame(0, $later->localesCallCount);
    }

    #[Test]
    public function givesNoAnswerWhereNoPluginIsActive(): void
    {
        $plugins = new Plugins(
            [
                new TranslationPluginSpy(
                    false,
                    'pl_PL',
                    [new SiteLocale('pl_PL', true)],
                ),
            ],
            Extensions::calls(),
        );

        self::assertFalse($plugins->hasActive());
        self::assertNull($plugins->pageLocaleCode());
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
            $plugins->textIn(Code::from('de_DE'), 'en_US=mug&de_DE=Tasse'),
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
            $plugins->textIn(Code::from('de_DE'), 'en_US=mug&de_DE=Tasse'),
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
            static fn(Plugins $plugins): ?Code
                => $plugins->pageLocaleCode(),
            ['isActive', 'pageLocaleCode'],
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
                => $plugins->textIn(Code::from('uk'), 'a'),
            ['isActive', 'textIn'],
        ];
    }

    /**
     * the call stack tells the code that reads it
     * that a text made meanwhile goes into an answer of the plugin
     *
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

            public function pageLocaleCode(): ?Code
            {
                $this->shown[__FUNCTION__] = ExtensionCallStack::showsACall();

                return null;
            }

            public function locales(): ?array
            {
                $this->shown[__FUNCTION__] = ExtensionCallStack::showsACall();

                return null;
            }

            public function textIn(Code $locale, string $text): string
            {
                $this->shown[__FUNCTION__] = ExtensionCallStack::showsACall();

                return $text;
            }
        };

        $answer(new Plugins([$plugin], Extensions::calls()));

        self::assertSame(array_fill_keys($calls, true), $plugin->shown);
    }
}
