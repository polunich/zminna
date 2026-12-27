<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Locale\Presentation\Hook;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Application\TranslationPlugin\Plugins;
use Polunich\Zminna\Locale\Application\TranslationPlugin\ShownValues;
use Polunich\Zminna\Locale\Presentation\Hook\PreservedWordsCallbacks;
use Polunich\Zminna\Tests\Extensions;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;
use Polunich\Zminna\Tests\Unit\Locale\Application\TranslationPlugin\OutputTranslationPluginStub;

final class PreservedWordsCallbacksTest extends WordPressTestCase
{
    #[Test]
    public function addsTheValuesShownAfterTheWordsOfThePlugin(): void
    {
        self::addCallbacks(new OutputTranslationPluginStub());

        self::assertSame(
            ['kept', 'Tom & Jerry', 'Tom &amp; Jerry'],
            apply_filters('acme_words', ['kept'], 'sentence', 'de_DE'),
        );
    }

    #[Test]
    public function addsNoMoreValuesThanThePluginCanKeep(): void
    {
        self::addCallbacks(new OutputTranslationPluginStub(keptCount: 1));

        self::assertSame(
            ['kept', 'Tom & Jerry'],
            apply_filters('acme_words', ['kept']),
        );
    }

    #[Test]
    public function turnsTheKeepingOfWordsOnWhereThePluginHasASwitch(): void
    {
        self::addCallbacks(
            new OutputTranslationPluginStub(switch: 'acme_keeps'),
        );

        self::assertTrue(apply_filters('acme_keeps', false));
    }

    #[Test]
    public function addsTheValuesAfterACallbackThatRemovesItself(): void
    {
        self::addCallbacks(new OutputTranslationPluginStub());
        self::addCallbackThatRemovesItself('acme_words', 8);

        self::assertSame(
            ['kept', 'Tom & Jerry', 'Tom &amp; Jerry'],
            apply_filters('acme_words', ['kept']),
        );
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function valuesThatAreNoList(): iterable
    {
        yield 'text' => ['kept'];
        yield 'nothing' => [null];
    }

    #[Test]
    #[DataProvider('valuesThatAreNoList')]
    public function leavesAValueThatIsNoListAsItIs(mixed $words): void
    {
        self::addCallbacks(new OutputTranslationPluginStub());

        self::assertSame($words, apply_filters('acme_words', $words));
    }

    /**
     * adds the hooks for the plugin and one value shown
     */
    private static function addCallbacks(
        OutputTranslationPluginStub $plugin,
    ): void {
        $shownValues = new ShownValues(
            new Plugins([$plugin], Extensions::calls()),
        );
        $shownValues->add('Tom & Jerry', 'Tom &amp; Jerry');
        (new PreservedWordsCallbacks([$plugin], $shownValues))->addHooks();
    }
}
