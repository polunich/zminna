<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Locale\Infrastructure\TranslationPlugin\Bogo;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Infrastructure\PluginFunction\StaticProperty;
use Polunich\Zminna\Locale\Infrastructure\TranslationPlugin\Bogo\Bogo;
use Polunich\Zminna\Shared\Domain\ObjectType;
use Polunich\Zminna\Shared\Infrastructure\WordPressSites;
use Polunich\Zminna\Shared\Presentation\Hook\GuardedHookCallbacks;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;
use Polunich\Zminna\Tests\Integration\Locale\Infrastructure\PluginFunction\PluginFunctionsSpy;
use Polunich\Zminna\Tests\Integration\Locale\Infrastructure\TranslationPlugin\LocaleRows;
use Polunich\Zminna\Tests\Integration\Locale\Infrastructure\TranslationPlugin\TranslationRows;
use Polunich\Zminna\Tests\Unit\Locale\Application\ObjectTranslation\TranslationChangeListenerSpy;
use Polunich\Zminna\Tests\Unit\Shared\Application\RuntimeCacheStub;

final class BogoTest extends WordPressTestCase
{
    #[Test]
    public function isActiveWhereItsListOfLocalesIsDeclared(): void
    {
        self::assertFalse(self::bogoOver(new PluginFunctionsSpy())->isActive());
        self::assertTrue(self::bogo([])->isActive());
    }

    #[Test]
    public function leavesTheLocaleOfThePageToWordPress(): void
    {
        self::assertNull(self::bogo([])->pageLocale());
    }

    /**
     * Bogo removes duplicates and keeps the keys of the locales left
     */
    #[Test]
    public function givesItsLocalesAsOnesThatWordPressTranslates(): void
    {
        $bogo = self::bogo([0 => 'uk', 2 => 'en_US']);

        self::assertSame(
            [['uk', true], ['en-US', true]],
            LocaleRows::of($bogo->locales()),
        );
    }

    #[Test]
    public function givesNoLocalesWhereItsListIsNoArray(): void
    {
        self::assertNull(self::bogo(null)->locales());
    }

    #[Test]
    public function translatesAPostByAnotherOne(): void
    {
        $bogo = self::bogo(['en_US', 'de_DE']);
        $id = self::factory()->post->create();
        $germanId = self::factory()->post->create(['meta_input' => [
            '_locale' => 'de_DE',
            '_original_post' => (string) $id,
        ]]);

        self::assertSame(
            [$id => [$germanId => 'de-DE', $id => 'en-US']],
            TranslationRows::of($bogo->translations(ObjectType::Post, [$id])),
        );
    }

    /**
     * @return iterable<string, array{ObjectType}>
     */
    public static function typesWithoutTranslations(): iterable
    {
        yield 'term' => [ObjectType::Term];
        yield 'comment' => [ObjectType::Comment];
        yield 'user' => [ObjectType::User];
    }

    /**
     * Bogo translates the name of a term, and not the term by another one.
     * the ID is that of a post, which is no object of the type
     */
    #[Test]
    #[DataProvider('typesWithoutTranslations')]
    public function translatesNoObjectOfAnotherTypeByAnotherOne(
        ObjectType $type,
    ): void {
        $id = self::factory()->post->create();

        self::assertSame(
            [],
            self::bogo(['en_US', 'de_DE'])->translations($type, [$id]),
        );
    }

    /**
     * a post holds its texts itself
     */
    #[Test]
    public function readsTermsAloneWithOtherNames(): void
    {
        TermNamesFake::load(new \ArrayObject(['en_US' => 'Mugs']), 'en_US');
        $bogo = self::bogo(['en_US', 'de_DE'], ['de_DE' => 'Tassen']);
        $read = static fn(ObjectType $type): mixed => $bogo
            ->readIn(
                Locale::fromIdentifier('de-DE'),
                $type,
                TermNamesFake::name(...),
            );

        self::assertSame('Tassen', $read(ObjectType::Term));
        self::assertSame('Mugs', $read(ObjectType::Post));
    }

    #[Test]
    public function tellsOfTheChangesOfPostsAndOfTerms(): void
    {
        $id = self::factory()->post->create();
        $listener = TranslationChangeListenerSpy::on(
            self::bogo(['en_US', 'de_DE']),
        );

        add_post_meta($id, '_locale', 'de_DE');
        apply_filters(
            'wp_redirect',
            'https://example.org/?page=bogo-texts&message=translation_saved',
            302,
        );

        self::assertSame(
            [['changed', 'post', [$id]], ['changed', 'term', null]],
            $listener->rows,
        );
    }

    /**
     * a site in the locales
     *
     * @param array<string, string> $termNames the name of every term,
     *        by locale
     */
    private static function bogo(
        mixed $locales,
        array $termNames = [],
    ): Bogo {
        return self::bogoOver(new PluginFunctionsSpy([
            'bogo_available_locales' => static fn(): mixed => $locales,
            'bogo_is_available_locale' => static fn(): bool => true,
            'bogo_is_localizable_post_type' => static fn(): bool => true,
            'bogo_get_post_locale' => static function (int $id): mixed {
                $locale = get_post_meta($id, '_locale', true);

                return $locale === '' ? 'en_US' : $locale;
            },
            'Bogo_POMO::import' => static fn(string $locale): bool
                => TermNamesFake::load(new \ArrayObject($termNames), $locale),
        ]));
    }

    private static function bogoOver(PluginFunctionsSpy $functions): Bogo
    {
        $bogo = new Bogo(
            $functions,
            new StaticProperty(TermNamesFake::class, 'name'),
            new GuardedHookCallbacks(),
            new WordPressSites(),
            new RuntimeCacheStub(),
        );
        $bogo->addHooks();

        return $bogo;
    }
}
