<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Replacement\Application\Interactivity;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Application\TranslationPlugin\Plugins;
use Polunich\Zminna\Locale\Application\TranslationPlugin\ShownValues;
use Polunich\Zminna\Replacement\Application\Interactivity\ReplacePlaceholdersInInteractivityData;
use Polunich\Zminna\Replacement\Application\Report\WrongUse;
use Polunich\Zminna\Source\Application\Registry\Registry;
use Polunich\Zminna\Tests\Extensions;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;
use Polunich\Zminna\Tests\Integration\Source\Application\InMemorySource;
use Polunich\Zminna\Tests\Unit\Replacement\Application\Report\WrongUseReportsSpy;
use Polunich\Zminna\Tests\Unit\Replacement\Application\TagDisplay\ServedRequestStub;

/**
 * the data of the stores of the Interactivity API,
 * into which a block copies a text of a post with its placeholders
 */
final class ReplacePlaceholdersInInteractivityDataTest extends WordPressTestCase
{
    private ServedRequestStub $servedRequest;

    private WrongUseReportsSpy $wrongUseReports;

    private ReplacePlaceholdersInInteractivityData $replacePlaceholdersInInteractivityData;

    protected function setUp(): void
    {
        parent::setUp();

        add_action(
            'zminna_register',
            static function (Registry $registry): void {
                $registry->registerSource(
                    new InMemorySource(['k' => 'Tom & <Jerry>']),
                );
            },
        );
        add_filter(
            'zminna_interactivity_texts',
            static fn(array $texts): array => [
                ...$texts,
                'my/slider' => ['$.state.slides.*.caption', '$.config.label'],
                'my/menu' => ['$.state.labels'],
            ],
        );
        $this->servedRequest = new ServedRequestStub();
        $this->wrongUseReports = new WrongUseReportsSpy();
        $this->replacePlaceholdersInInteractivityData
            = new ReplacePlaceholdersInInteractivityData(
                self::replacer(
                    self::reader(),
                    null,
                    new ShownValues(new Plugins([], Extensions::calls())),
                    $this->servedRequest,
                ),
                self::interactivityTexts(),
                self::placeholders(),
                $this->wrongUseReports,
            );
    }

    /**
     * a script puts such a string into the page as text,
     * so the value comes as it is, with nothing encoded
     */
    #[Test]
    public function putsTheValuesIntoTheStringsThatAScriptShowsAsText(): void
    {
        $data = ($this->replacePlaceholdersInInteractivityData)([
            'state' => [
                'my/slider' => [
                    'slides' => [
                        ['caption' => 'c ' . self::valuePlaceholder('k')],
                        ['caption' => 'd ' . self::valuePlaceholder('k')],
                    ],
                ],
            ],
            'config' => [
                'my/slider' => ['label' => 'l ' . self::valuePlaceholder('k')],
            ],
        ]);

        self::assertSame(
            [
                'state' => [
                    'my/slider' => [
                        'slides' => [
                            ['caption' => 'c Tom & <Jerry>'],
                            ['caption' => 'd Tom & <Jerry>'],
                        ],
                    ],
                ],
                'config' => ['my/slider' => ['label' => 'l Tom & <Jerry>']],
            ],
            $data,
        );
        self::assertSame([], $this->wrongUseReports->wrongUses);
    }

    #[Test]
    public function putsTheValuesIntoEveryStringInsideANamedValue(): void
    {
        $data = ($this->replacePlaceholdersInInteractivityData)([
            'state' => [
                'my/menu' => [
                    'labels' => [
                        'open' => self::valuePlaceholder('k'),
                        'more' => ['next' => self::valuePlaceholder('k')],
                    ],
                ],
            ],
        ]);

        self::assertSame(
            ['state' => ['my/menu' => ['labels' => [
                'open' => 'Tom & <Jerry>',
                'more' => ['next' => 'Tom & <Jerry>'],
            ]]]],
            $data,
        );
        self::assertSame([], $this->wrongUseReports->wrongUses);
    }

    /**
     * a store often holds its items under their IDs,
     * which PHP holds as integer keys
     */
    #[Test]
    public function putsTheValueIntoAStringUnderANameOfDigits(): void
    {
        $data = ($this->replacePlaceholdersInInteractivityData)([
            'state' => [
                'my/slider' => [
                    'slides' => [
                        '12' => ['caption' => self::valuePlaceholder('k')],
                    ],
                ],
            ],
        ]);

        self::assertSame(
            [
                'state' => [
                    'my/slider' => [
                        'slides' => ['12' => ['caption' => 'Tom & <Jerry>']],
                    ],
                ],
            ],
            $data,
        );
        self::assertSame([], $this->wrongUseReports->wrongUses);
    }

    /**
     * no source may be read before the end of `init`
     */
    #[Test]
    public function givesTheTagsBackBeforeInitAndReportsIt(): void
    {
        self::rewindBeforeInit();

        $data = ($this->replacePlaceholdersInInteractivityData)([
            'config' => [
                'my/slider' => ['label' => self::valuePlaceholder('k')],
            ],
        ]);

        self::assertSame(
            [
                'config' => [
                    'my/slider' => ['label' => InMemorySource::tag('k')],
                ],
            ],
            $data,
        );
        self::assertSame(
            [[
                ReplacePlaceholdersInInteractivityData::class . '::__invoke',
                WrongUse::EarlyRead,
                [],
            ]],
            $this->wrongUseReports->wrongUses,
        );
    }

    /**
     * a script may give such a string to the page as an address or as HTML,
     * where a value would run
     */
    #[Test]
    public function putsNothingIntoAnyOtherStringAndReportsTheFirst(): void
    {
        $data = ($this->replacePlaceholdersInInteractivityData)([
            'state' => [
                'my/slider' => [
                    'link' => '/a/' . self::valuePlaceholder('k') . '/b',
                    'slides' => [['html' => self::valuePlaceholder('k')]],
                ],
            ],
            'config' => [
                'my/slider' => ['caption' => self::valuePlaceholder('k')],
            ],
        ]);

        self::assertSame(
            [
                'state' => [
                    'my/slider' => [
                        'link' => '/a//b',
                        'slides' => [['html' => '']],
                    ],
                ],
                'config' => ['my/slider' => ['caption' => '']],
            ],
            $data,
        );
        self::assertSame(
            [
                [
                    ReplacePlaceholdersInInteractivityData::class . '::__invoke',
                    WrongUse::UnnamedInteractivityText,
                    ['my/slider', "\$['state']['link']"],
                ],
                [
                    ReplacePlaceholdersInInteractivityData::class . '::__invoke',
                    WrongUse::UnnamedInteractivityText,
                    ['my/slider', "\$['config']['caption']"],
                ],
            ],
            $this->wrongUseReports->wrongUses,
        );
    }

    /**
     * the queries of a store select no string of another store
     */
    #[Test]
    public function readsTheStringsOfAStoreByItsOwnQueries(): void
    {
        $data = ($this->replacePlaceholdersInInteractivityData)([
            'state' => [
                'my/other' => [
                    'slides' => [['caption' => self::valuePlaceholder('k')]],
                ],
                'core/image' => [
                    'metadata' => [
                        'a1' => ['alt' => 'a ' . self::valuePlaceholder('k')],
                    ],
                ],
            ],
        ]);

        self::assertSame(
            [
                'state' => [
                    'my/other' => ['slides' => [['caption' => '']]],
                    'core/image' => [
                        'metadata' => ['a1' => ['alt' => 'a Tom & <Jerry>']],
                    ],
                ],
            ],
            $data,
        );
    }

    /**
     * no tag of the data is read: what a block keeps for its script
     * is no text of a display filter
     */
    #[Test]
    public function keepsEverythingWithoutAPlaceholder(): void
    {
        $data = [
            'state' => [
                'my/slider' => [
                    'slides' => [['caption' => InMemorySource::tag('k')]],
                    'count' => 2,
                    'isOpen' => false,
                    'link' => '/a',
                ],
                7 => 'no store',
            ],
            'config' => 'no stores',
            'other' => ['my/slider' => ['caption' => 'c']],
        ];

        self::assertSame(
            $data,
            ($this->replacePlaceholdersInInteractivityData)($data),
        );
        self::assertSame([], $this->wrongUseReports->wrongUses);
    }

    /**
     * the block editor shows the author the tags of a text
     * that a block renders on the server
     */
    #[Test]
    public function givesTheTagsBackInARequestForTheAdmin(): void
    {
        $this->servedRequest->isForTheAdmin = true;

        $data = ($this->replacePlaceholdersInInteractivityData)([
            'state' => [
                'my/slider' => [
                    'slides' => [
                        ['caption' => 'c ' . self::valuePlaceholder('k')],
                    ],
                    'link' => '/a/' . self::valuePlaceholder('k'),
                ],
            ],
        ]);

        self::assertSame(
            [
                'state' => [
                    'my/slider' => [
                        'slides' => [
                            ['caption' => 'c ' . InMemorySource::tag('k')],
                        ],
                        'link' => '/a/' . InMemorySource::tag('k'),
                    ],
                ],
            ],
            $data,
        );
    }
}
