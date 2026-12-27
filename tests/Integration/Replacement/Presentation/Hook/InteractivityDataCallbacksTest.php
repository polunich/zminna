<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Replacement\Presentation\Hook;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Replacement\Application\Interactivity\ReplacePlaceholdersInInteractivityData;
use Polunich\Zminna\Replacement\Presentation\Hook\InteractivityDataCallbacks;
use Polunich\Zminna\Source\Application\Registry\Registry;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;
use Polunich\Zminna\Tests\Integration\Source\Application\InMemorySource;
use Polunich\Zminna\Tests\Unit\Replacement\Application\Interactivity\InteractivityStoresFake;
use Polunich\Zminna\Tests\Unit\Replacement\Application\Report\WrongUseReportsSpy;

/**
 * the data of the Interactivity API as WordPress prints it:
 * through a filter since WordPress 6.7, and in the footer before it
 */
final class InteractivityDataCallbacksTest extends WordPressTestCase
{
    private const FILTER = 'script_module_data_@wordpress/interactivity';

    private InteractivityStoresFake $interactivityStores;

    protected function setUp(): void
    {
        parent::setUp();

        add_action(
            'zminna_register',
            static function (Registry $registry): void {
                $registry->registerSource(
                    new InMemorySource(['k' => 'Tom & Jerry']),
                );
            },
        );
        add_filter(
            'zminna_interactivity_texts',
            static fn(array $texts): array => [
                ...$texts,
                'my/slider' => ['$.state.caption'],
            ],
        );
        $this->interactivityStores = new InteractivityStoresFake();
        // what WordPress and its tests print there is no part of the tests
        remove_all_filters(self::FILTER);
        remove_all_actions('wp_footer');
    }

    #[Test]
    public function replacesThePlaceholdersInTheDataThatTheFilterGives(): void
    {
        $this->addHooks();

        $data = apply_filters(self::FILTER, [
            'state' => [
                'my/slider' => [
                    'caption' => 'c ' . self::valuePlaceholder('k'),
                    'link' => '/a/' . self::valuePlaceholder('k'),
                ],
            ],
        ]);

        self::assertSame(
            [
                'state' => [
                    'my/slider' => [
                        'caption' => 'c Tom & Jerry',
                        'link' => '/a/',
                    ],
                ],
            ],
            $data,
        );
    }

    #[Test]
    public function replacesAfterTheOtherCallbacksOfTheFilter(): void
    {
        $this->addHooks();
        add_filter(
            self::FILTER,
            static fn(): array => [
                'state' => [
                    'my/slider' => [
                        'caption' => 'c ' . self::valuePlaceholder('k'),
                    ],
                ],
            ],
            PHP_INT_MAX - 2,
        );
        self::addCallbackThatRemovesItself(self::FILTER, PHP_INT_MAX - 1);

        self::assertSame(
            ['state' => ['my/slider' => ['caption' => 'c Tom & Jerry']]],
            apply_filters(self::FILTER, []),
        );
    }

    #[Test]
    public function keepsWhatACallbackGivesInPlaceOfTheData(): void
    {
        $this->addHooks();

        self::assertNull(apply_filters(self::FILTER, null));
    }

    /**
     * without the filter WordPress gives the data of a store
     * by its name alone, so that only the stores with a named text are read
     */
    #[Test]
    public function replacesInTheStoresBeforeTheFooterPrintsThem(): void
    {
        $this->interactivityStores->arePrintedThroughFilter = false;
        $this->interactivityStores->data['state'] = [
            'my/slider' => [
                'caption' => 'c ' . self::valuePlaceholder('k'),
                'count' => 2,
            ],
            'my/unnamed' => ['caption' => self::valuePlaceholder('k')],
        ];
        $this->interactivityStores->data['config'] = [
            'my/slider' => ['link' => '/a/' . self::valuePlaceholder('k')],
        ];
        $this->addHooks();
        $printed = null;
        add_action('wp_footer', function () use (&$printed): void {
            $printed = $this->interactivityStores->data;
        });

        do_action('wp_footer');

        self::assertSame(
            [
                'state' => [
                    'my/slider' => ['caption' => 'c Tom & Jerry', 'count' => 2],
                    'my/unnamed' => ['caption' => self::valuePlaceholder('k')],
                    'core/image' => [],
                    'core/playlist' => [],
                ],
                'config' => [
                    'my/slider' => ['link' => '/a/'],
                    'core/image' => [],
                    'core/playlist' => [],
                ],
            ],
            $printed,
        );
        self::assertSame(
            [['core/image', 'core/playlist', 'my/slider']],
            $this->interactivityStores->readStores,
        );
    }

    #[Test]
    public function replacesInTheStoresAfterACallbackThatRemovedItself(): void
    {
        $this->interactivityStores->arePrintedThroughFilter = false;
        $this->interactivityStores->data['state'] = [
            'my/slider' => ['caption' => 'c ' . self::valuePlaceholder('k')],
        ];
        $this->addHooks();
        self::addCallbackThatRemovesItself('wp_footer', 8);

        do_action('wp_footer');

        self::assertSame(
            ['caption' => 'c Tom & Jerry'],
            $this->interactivityStores->data['state']['my/slider'],
        );
    }

    /**
     * each version of WordPress prints the data in one of the two ways
     */
    #[Test]
    public function replacesOnlyWhereWordPressPrintsTheData(): void
    {
        $data = [
            'state' => [
                'my/slider' => ['caption' => self::valuePlaceholder('k')],
            ],
        ];
        $this->interactivityStores->data['state'] = $data['state'];
        $this->addHooks();

        do_action('wp_footer');

        self::assertSame(
            $data['state'],
            $this->interactivityStores->data['state'],
        );

        remove_all_filters(self::FILTER);
        $this->interactivityStores->arePrintedThroughFilter = false;
        $this->addHooks();

        self::assertSame($data, apply_filters(self::FILTER, $data));
    }

    private function addHooks(): void
    {
        $interactivityTexts = self::interactivityTexts();
        (new InteractivityDataCallbacks(
            new ReplacePlaceholdersInInteractivityData(
                self::replacer(self::reader()),
                $interactivityTexts,
                self::placeholders(),
                new WrongUseReportsSpy(),
            ),
            $this->interactivityStores,
            $interactivityTexts,
        ))->addHooks();
    }
}
