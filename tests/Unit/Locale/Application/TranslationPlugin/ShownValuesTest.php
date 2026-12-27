<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Locale\Application\TranslationPlugin;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Locale\Application\TranslationPlugin\Plugins;
use Polunich\Zminna\Locale\Application\TranslationPlugin\ShownValues;
use Polunich\Zminna\Tests\Extensions;

final class ShownValuesTest extends TestCase
{
    /**
     * a text that PHP keeps as an integer key of an array stays a string
     */
    #[Test]
    public function givesEachFormOfAValueOnceInTheOrderRecorded(): void
    {
        $shownValues = new ShownValues(
            new Plugins([new TranslationPluginSpy()], Extensions::calls()),
        );
        $shownValues->add('Tom & Jerry', 'Tom &amp; Jerry');
        $shownValues->add('12', '12');
        $shownValues->add('Tom & Jerry', 'Tom &amp; Jerry');
        $shownValues->add('', '');

        self::assertSame(
            ['Tom & Jerry', 'Tom &amp; Jerry', '12'],
            $shownValues->texts(),
        );
    }

    /**
     * nobody asks for the texts there,
     * and a process that runs for long would keep each of them
     */
    #[Test]
    public function recordsNothingWhileNoPluginIsActive(): void
    {
        $plugin = new TranslationPluginSpy(isActive: false);
        $shownValues = new ShownValues(new Plugins(
            [
                new TranslationPluginSpy(isActive: false),
                $plugin,
            ],
            Extensions::calls(),
        ));

        $shownValues->add('Tom', 'Tom');
        $plugin->isActive = true;
        $shownValues->add('Jerry', 'Jerry');

        self::assertSame(['Jerry'], $shownValues->texts());
    }
}
