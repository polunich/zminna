<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Locale\Application;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Locale\Application\CoreLocale;
use Polunich\Zminna\Locale\Domain\Code;
use Polunich\Zminna\Locale\Domain\Locale;

final class CoreLocaleTest extends TestCase
{
    private CoreTranslationsSpy $coreTranslations;

    private CoreLocale $translation;

    protected function setUp(): void
    {
        $this->coreTranslations = new CoreTranslationsSpy();
        $this->translation = new CoreLocale($this->coreTranslations);
    }

    #[Test]
    public function translatesTheRequestInTheLocaleWhoseCoreTranslationItHolds(
    ): void {
        self::assertEquals(
            new Locale('uk', isLoadedByWordPress: true),
            $this->translation->current(),
        );
    }

    #[Test]
    public function countsALocaleWithoutItsCoreTranslationAsNotLoaded(): void
    {
        $this->coreTranslations->installedLocaleCodes = ['en_US'];

        self::assertEquals(
            new Locale('uk', isLoadedByWordPress: false),
            $this->translation->current(),
        );
    }

    #[Test]
    public function readsTheInstalledLocalesOnceInARequest(): void
    {
        $this->translation->current();
        $this->translation->current();

        self::assertSame(
            1,
            $this->coreTranslations->installedLocaleCodesCallCount,
        );
    }

    /**
     * a callback of a filter of the locale of WordPress may show a value,
     * which asks for the locale while WordPress determines its own
     */
    #[Test]
    public function givesACallbackOfWordPressTheLocaleOfItsTranslations(): void
    {
        $translation = $this->translation;
        $this->coreTranslations->translationLocaleCode = 'de_DE';
        $meanwhile = [];
        $listener = static function () use ($translation, &$meanwhile): void {
            $meanwhile[] = $translation->current();
        };
        $this->coreTranslations->determinedLocaleCodeListener = $listener;

        $locales = [$translation->current(), $translation->current()];

        self::assertEquals(
            [
                new Locale('uk', isLoadedByWordPress: true),
                new Locale('uk', isLoadedByWordPress: true),
            ],
            $locales,
        );
        self::assertEquals(
            [
                new Locale('de_DE', isLoadedByWordPress: false),
                new Locale('de_DE', isLoadedByWordPress: false),
            ],
            $meanwhile,
        );
    }

    /**
     * code that catches what a callback of WordPress threw goes on,
     * and a later value asks WordPress for its locale again
     */
    #[Test]
    public function asksWordPressAgainAfterItsCallbackThrew(): void
    {
        $this->coreTranslations->translationLocaleCode = 'de_DE';
        $this->coreTranslations->determinedLocaleCodeListener
            = static fn(): never => throw new \RuntimeException('broken.');
        $message = null;

        try {
            $this->translation->current();
        } catch (\RuntimeException $exception) {
            $message = $exception->getMessage();
        }

        $this->coreTranslations->determinedLocaleCodeListener = null;

        self::assertSame('broken.', $message);
        self::assertEquals(
            new Locale('uk', isLoadedByWordPress: true),
            $this->translation->current(),
        );
    }

    #[Test]
    public function switchesToAnInstalledLocaleAndRestoresIt(): void
    {
        $hasSwitched = $this->translation->switchTo(Code::from('en_US'));
        $switched = $this->translation->current();
        $this->translation->restore();

        self::assertTrue($hasSwitched);
        self::assertEquals(
            new Locale('en_US', isLoadedByWordPress: true),
            $switched,
        );
        self::assertEquals(
            new Locale('uk', isLoadedByWordPress: true),
            $this->translation->current(),
        );
    }

    #[Test]
    public function switchesNeitherToTheCurrentLocaleNorToOneNotInstalled(
    ): void {
        self::assertFalse(
            $this->translation->switchTo(Code::from('uk')),
        );
        self::assertFalse(
            $this->translation->switchTo(Code::from('de_DE')),
        );
        self::assertSame([], $this->coreTranslations->switchedFrom);
    }
}
