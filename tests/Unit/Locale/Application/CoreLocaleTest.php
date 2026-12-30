<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Locale\Application;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Locale\Application\CoreLocale;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\PageLocale;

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
            new PageLocale(
                Locale::fromIdentifier('uk'),
                isLoadedByWordPress: true,
            ),
            $this->translation->current(),
        );
    }

    #[Test]
    public function countsALocaleWithoutItsCoreTranslationAsNotLoaded(): void
    {
        $this->coreTranslations->determinedLocale = 'de-AT';
        $this->coreTranslations->installedLocales = ['en-US', 'de-DE'];

        self::assertEquals(
            new PageLocale(
                Locale::fromIdentifier('de-AT'),
                isLoadedByWordPress: false,
            ),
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
            $this->coreTranslations->installedLocalesCallCount,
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
        $this->coreTranslations->translationLocale = 'de-DE';
        $meanwhile = [];
        $listener = static function () use ($translation, &$meanwhile): void {
            $meanwhile[] = $translation->current();
        };
        $this->coreTranslations->determinedLocaleListener = $listener;

        $locales = [$translation->current(), $translation->current()];

        self::assertEquals(
            [
                new PageLocale(
                    Locale::fromIdentifier('uk'),
                    isLoadedByWordPress: true,
                ),
                new PageLocale(
                    Locale::fromIdentifier('uk'),
                    isLoadedByWordPress: true,
                ),
            ],
            $locales,
        );
        self::assertEquals(
            [
                new PageLocale(
                    Locale::fromIdentifier('de-DE'),
                    isLoadedByWordPress: false,
                ),
                new PageLocale(
                    Locale::fromIdentifier('de-DE'),
                    isLoadedByWordPress: false,
                ),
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
        $this->coreTranslations->translationLocale = 'de-DE';
        $this->coreTranslations->determinedLocaleListener
            = static fn(): never => throw new \RuntimeException('broken.');
        $message = null;

        try {
            $this->translation->current();
        } catch (\RuntimeException $exception) {
            $message = $exception->getMessage();
        }

        $this->coreTranslations->determinedLocaleListener = null;

        self::assertSame('broken.', $message);
        self::assertEquals(
            new PageLocale(
                Locale::fromIdentifier('uk'),
                isLoadedByWordPress: true,
            ),
            $this->translation->current(),
        );
    }

    #[Test]
    public function switchesToAnInstalledLocaleAndRestoresIt(): void
    {
        $hasSwitched = $this->translation->switchTo(
            Locale::fromIdentifier('en-US'),
        );
        $switched = $this->translation->current();
        $this->translation->restore();

        self::assertTrue($hasSwitched);
        self::assertEquals(
            new PageLocale(
                Locale::fromIdentifier('en-US'),
                isLoadedByWordPress: true,
            ),
            $switched,
        );
        self::assertEquals(
            new PageLocale(
                Locale::fromIdentifier('uk'),
                isLoadedByWordPress: true,
            ),
            $this->translation->current(),
        );
    }

    #[Test]
    public function switchesNeitherToTheCurrentLocaleNorToOneNotInstalled(
    ): void {
        self::assertFalse(
            $this->translation->switchTo(Locale::fromIdentifier('uk')),
        );
        self::assertFalse(
            $this->translation->switchTo(Locale::fromIdentifier('de-DE')),
        );
        self::assertSame([], $this->coreTranslations->switchedFrom);
    }
}
