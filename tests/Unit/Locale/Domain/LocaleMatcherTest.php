<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Locale\Domain;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\LocaleMatcher;

final class LocaleMatcherTest extends TestCase
{
    /**
     * @return iterable<string, array{
     *     array<array-key, string>,
     *     string,
     *     int|string|null,
     * }>
     */
    public static function locales(): iterable
    {
        yield 'equal one' => [
            ['en' => 'en-US', 'de' => 'de-DE'],
            'de-DE',
            'de',
        ];
        yield 'first of two equal ones' => [['de-DE', 'de-DE'], 'de-DE', 0];
        yield 'keyword of the desired one' => [
            ['en' => 'en-US', 'de' => 'de-DE'],
            'de-DE-u-nu-latn',
            'de',
        ];
        yield 'transform of the desired one' => [
            ['en' => 'en-US', 'ja' => 'ja'],
            'ja-t-en',
            'ja',
        ];
        yield 'keyword of the supported one' => [
            ['ar' => 'ar-EG-u-nu-latn'],
            'ar-EG',
            'ar',
        ];
        yield 'first of two that differ in a keyword' => [
            ['ar-EG-u-nu-latn', 'ar-EG-u-nu-arab'],
            'ar-EG',
            0,
        ];
        yield 'equal one after another of its language pack' => [
            ['ar-EG', 'ar-EG-u-nu-latn'],
            'ar-EG-u-nu-latn',
            1,
        ];
        yield 'other region' => [['de-DE'], 'de-AT', null];
        yield 'no region' => [['de-DE'], 'de', null];
        yield 'other script' => [['sr-Latn'], 'sr-Cyrl', null];
        yield 'no variant' => [['de-DE-formal'], 'de-DE', null];
        yield 'no private use' => [['de-DE-x-sie'], 'de-DE', null];
        yield 'no supported one' => [[], 'de-DE', null];
    }

    /**
     * @param array<array-key, string> $supportedIdentifiers
     */
    #[Test]
    #[DataProvider('locales')]
    public function findsTheLocaleWhoseTranslationsServeTheDesiredOne(
        array $supportedIdentifiers,
        string $desiredIdentifier,
        int|string|null $key,
    ): void {
        $matcher = new LocaleMatcher(array_map(
            static fn(string $identifier): Locale
                => Locale::fromIdentifier($identifier),
            $supportedIdentifiers,
        ));

        self::assertSame(
            $key,
            $matcher->bestMatchKey(Locale::fromIdentifier($desiredIdentifier)),
        );
    }
}
