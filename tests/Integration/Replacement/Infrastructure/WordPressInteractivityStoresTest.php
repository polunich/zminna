<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Replacement\Infrastructure;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Replacement\Infrastructure\WordPressInteractivityStores;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

final class WordPressInteractivityStoresTest extends WordPressTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->useEmptyInteractivityStores();
    }

    /**
     * since WordPress 6.7 the filter of the data of a script module
     * gives the data of the stores, which the footer printed before
     */
    #[Test]
    public function tellsWhetherWordPressPrintsTheStoresThroughAFilter(): void
    {
        self::assertSame(
            is_wp_version_compatible('6.7'),
            (new WordPressInteractivityStores())->arePrintedThroughFilter(),
        );
    }

    #[Test]
    public function givesTheStateAndTheConfigurationOfEachStore(): void
    {
        wp_interactivity_state('my/slider', ['caption' => 'c']);
        wp_interactivity_config('my/slider', ['label' => 'l']);
        wp_interactivity_state('my/other', ['note' => 'n']);
        wp_interactivity_state('my/unread', ['note' => 'n']);

        self::assertSame(
            [
                'state' => [
                    'my/slider' => ['caption' => 'c'],
                    'my/other' => ['note' => 'n'],
                    'my/empty' => [],
                ],
                'config' => [
                    'my/slider' => ['label' => 'l'],
                    'my/other' => [],
                    'my/empty' => [],
                ],
            ],
            (new WordPressInteractivityStores())
                ->data(['my/slider', 'my/other', 'my/empty']),
        );
    }

    #[Test]
    public function putsTheDataInPlaceOfThatOfTheStoresThatItNames(): void
    {
        wp_interactivity_state('my/slider', [
            'slides' => [['caption' => 'c', 'link' => '/a']],
            'count' => 1,
        ]);
        wp_interactivity_config('my/slider', ['label' => 'l']);
        wp_interactivity_state('my/other', ['note' => 'n']);

        (new WordPressInteractivityStores())->replaceData([
            'state' => [
                'my/slider' => ['slides' => [['caption' => 'changed']]],
            ],
            'config' => ['my/slider' => ['label' => 'changed']],
        ]);

        self::assertSame(
            [
                [
                    'slides' => [['caption' => 'changed', 'link' => '/a']],
                    'count' => 1,
                ],
                ['label' => 'changed'],
                ['note' => 'n'],
            ],
            [
                wp_interactivity_state('my/slider'),
                wp_interactivity_config('my/slider'),
                wp_interactivity_state('my/other'),
            ],
        );
    }

    #[Test]
    public function keepsTheStoresWhereTheDataHoldsNoneOfTheirs(): void
    {
        wp_interactivity_state('my/slider', ['caption' => 'c']);

        (new WordPressInteractivityStores())->replaceData([
            'state' => ['my/slider' => 'no data', 7 => ['caption' => 'd']],
            'config' => 'no stores',
        ]);

        self::assertSame(
            ['caption' => 'c'],
            wp_interactivity_state('my/slider'),
        );
        self::assertSame(['caption' => 'd'], wp_interactivity_state('7'));
    }
}
