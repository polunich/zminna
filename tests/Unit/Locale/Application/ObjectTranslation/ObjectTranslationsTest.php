<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Locale\Application\ObjectTranslation;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Locale\Application\ObjectTranslation\ObjectReadTranslationPlugin;
use Polunich\Zminna\Locale\Application\ObjectTranslation\ObjectTranslationPlugin;
use Polunich\Zminna\Locale\Application\ObjectTranslation\ObjectTranslations;
use Polunich\Zminna\Locale\Application\ObjectTranslation\TranslationChange;
use Polunich\Zminna\Locale\Application\ObjectTranslation\TranslationChangeListener;
use Polunich\Zminna\Locale\Application\TranslationPlugin\Plugins;
use Polunich\Zminna\Locale\Application\TranslationPlugin\TranslationPlugin;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Shared\Domain\ObjectType;
use Polunich\Zminna\Tests\Extensions;
use Polunich\Zminna\Tests\Unit\Locale\Application\TranslationPlugin\TranslationPluginSpy;
use Polunich\Zminna\Tests\Unit\Shared\Application\ExtensionCallStack;

final class ObjectTranslationsTest extends TestCase
{
    /**
     * 5 has a German translation, 6 is the German one of its group,
     * 7 has none in German, and 8 has no translation at all
     */
    #[Test]
    public function namesTheTranslationOfEachObjectThatHasAnotherOneInTheLocale(): void
    {
        $plugin = new ObjectTranslationPluginSpy([
            [5 => 'en-US', 50 => 'de-DE'],
            [60 => 'en-US', 6 => 'de-DE'],
            [7 => 'en-US', 70 => 'uk'],
        ]);

        $ids = self::translations($plugin)
            ->idsIn(
                Locale::fromIdentifier('de-DE'),
                ObjectType::Post,
                [5, 6, 7, 8],
            );

        self::assertSame([5 => 50], $ids);
        self::assertSame(
            [[ObjectType::Post, [5, 6, 7, 8]]],
            $plugin->calls,
        );
    }

    #[Test]
    public function namesTheTranslationThatServesALocaleWithAnExtension(): void
    {
        $plugin = new ObjectTranslationPluginSpy([
            [5 => 'en-US', 50 => 'de-DE'],
            [60 => 'en-US', 6 => 'de-DE'],
        ]);

        self::assertSame(
            [5 => 50],
            self::translations($plugin)->idsIn(
                Locale::fromIdentifier('de-DE-u-nu-latn'),
                ObjectType::Post,
                [5, 6],
            ),
        );
    }

    /**
     * a plugin may show a site in two languages of one locale,
     * or keep an earlier translation beside a later one
     */
    #[Test]
    public function namesTheFirstOfSeveralTranslationsAndNoneOfAnObjectInTheLocale(): void
    {
        $plugin = new ObjectTranslationPluginSpy([
            [5 => 'en-US', 50 => 'de-DE', 51 => 'de-DE'],
        ]);

        self::assertSame(
            [5 => 50],
            self::translations($plugin)->idsIn(
                Locale::fromIdentifier('de-DE'),
                ObjectType::Post,
                [5, 51],
            ),
        );
    }

    #[Test]
    public function namesTheGroupOfEachObjectWithItselfFirst(): void
    {
        $plugin = new ObjectTranslationPluginSpy([
            [5 => 'en-US', 50 => 'de-DE', 500 => 'uk'],
        ]);

        self::assertSame(
            [50 => [50, 5, 500], 8 => [8]],
            self::translations($plugin)
                ->groupMemberIds(ObjectType::Post, [50, 8]),
        );
    }

    #[Test]
    public function asksForNoTranslationsWithoutAnObject(): void
    {
        $plugin = new ObjectTranslationPluginSpy();
        $translations = self::translations($plugin);

        self::assertSame([], $translations->groupMemberIds(ObjectType::Post, []));
        self::assertSame(
            [],
            $translations->idsIn(
                Locale::fromIdentifier('uk'),
                ObjectType::Post,
                [],
            ),
        );
        self::assertSame([], $plugin->calls);
    }

    #[Test]
    public function givesEachObjectAloneWhereThePluginGroupsNone(): void
    {
        $translations = self::translations(new TranslationPluginSpy());

        self::assertSame(
            [5 => [5]],
            $translations->groupMemberIds(ObjectType::Post, [5]),
        );
        self::assertSame(
            [],
            $translations->idsIn(
                Locale::fromIdentifier('uk'),
                ObjectType::Post,
                [5],
            ),
        );
    }

    #[Test]
    public function readsAnObjectInTheLocaleThatThePluginTranslatesTo(): void
    {
        $plugin = new ObjectReadTranslationPluginFake('en-US');

        $read = self::translations($plugin)->readIn(
            Locale::fromIdentifier('de-DE'),
            ObjectType::Term,
            static fn(): array => [$plugin->locale, $plugin->type],
        );

        self::assertSame(['de-DE', ObjectType::Term], $read);
    }

    #[Test]
    public function readsAnObjectAsItIsWhereThePluginDoesNotTranslateIt(): void
    {
        $read = self::translations(new TranslationPluginSpy())->readIn(
            Locale::fromIdentifier('de-DE'),
            ObjectType::Term,
            static fn(): string => 'mug',
        );

        self::assertSame('mug', $read);
    }

    #[Test]
    public function tellsAListenerOfTheChangesOfTheActivePlugin(): void
    {
        $plugin = new ObjectTranslationPluginSpy();
        $listener = new TranslationChangeListenerSpy();
        self::translations($plugin)->addChangeListener($listener);
        $ids = [5, 50];
        $change = new TranslationChange(
            ObjectType::Post,
            '5',
            static function () use (&$ids): array {
                return $ids;
            },
        );

        $plugin->listener?->onTranslationsChanging($change);
        $ids = [5];
        $plugin->listener?->onTranslationsChanged($change);

        self::assertSame(
            [['changing', 'post', [5, 50]], ['changed', 'post', [5]]],
            $listener->rows,
        );
        self::assertSame(
            ['5', '5'],
            array_column($listener->changes, 'key'),
        );
    }

    /**
     * the plugins of a site, the index of the one that changes a group,
     * and what the listener hears of it
     *
     * @return iterable<string, array{
     *     list<ObjectTranslationPluginSpy>,
     *     int,
     *     list<array{string, string, null}>,
     * }>
     */
    public static function pluginsThatChangeAGroup(): iterable
    {
        $plugins = static fn(): array => [
            new ObjectTranslationPluginSpy(isActive: false),
            new ObjectTranslationPluginSpy(),
            new ObjectTranslationPluginSpy(),
        ];

        yield 'inactive' => [$plugins(), 0, []];
        yield 'first active one' => [
            $plugins(),
            1,
            [['changing', 'post', null], ['changed', 'post', null]],
        ];
        yield 'later active one' => [$plugins(), 2, []];
    }

    /**
     * WordPress tells of an update of a post on every site,
     * and Polylang answers the filters of WPML as well
     *
     * @param list<ObjectTranslationPluginSpy> $plugins
     * @param list<array{string, string, null}> $rows
     */
    #[Test]
    #[DataProvider('pluginsThatChangeAGroup')]
    public function tellsAListenerOfAChangeOfTheFirstActivePluginAlone(
        array $plugins,
        int $changing,
        array $rows,
    ): void {
        $listener = new TranslationChangeListenerSpy();
        self::translations(...$plugins)->addChangeListener($listener);
        $change = TranslationChange::ofAnyObject(ObjectType::Post);

        $plugins[$changing]->listener?->onTranslationsChanging($change);
        $plugins[$changing]->listener?->onTranslationsChanged($change);

        self::assertSame($rows, $listener->rows);
    }

    /**
     * `ExtensionCalls::make()` marks each call in the call stack,
     * so that the tags of a text rendered in it get their values at once
     */
    #[Test]
    public function asksThePluginInCallsThatTheCallStackShows(): void
    {
        $plugin = new class implements ObjectReadTranslationPlugin, ObjectTranslationPlugin {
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
                return null;
            }

            public function locales(): ?array
            {
                return null;
            }

            public function translations(ObjectType $type, array $ids): array
            {
                $this->shown[__FUNCTION__] = ExtensionCallStack::showsACall();

                return [];
            }

            public function addChangeListener(
                TranslationChangeListener $listener,
            ): void {
                $listener->onTranslationsChanged(new TranslationChange(
                    ObjectType::Post,
                    '5',
                    function (): array {
                        $this->shown['objectIds']
                            = ExtensionCallStack::showsACall();

                        return [5];
                    },
                ));
            }

            public function readIn(
                Locale $locale,
                ObjectType $type,
                \Closure $read,
            ): mixed {
                $this->shown[__FUNCTION__] = ExtensionCallStack::showsACall();

                return $read();
            }
        };
        $translations = self::translations($plugin);

        $translations->groupMemberIds(ObjectType::Post, [5]);
        $translations->readIn(
            Locale::fromIdentifier('uk'),
            ObjectType::Post,
            static fn(): string => 'a',
        );
        $translations->addChangeListener(new TranslationChangeListenerSpy());

        self::assertSame(
            [
                'isActive' => true,
                'translations' => true,
                'readIn' => true,
                'objectIds' => true,
            ],
            $plugin->shown,
        );
    }

    private static function translations(
        TranslationPlugin ...$plugins,
    ): ObjectTranslations {
        return new ObjectTranslations(
            new Plugins(array_values($plugins), Extensions::calls()),
        );
    }
}
