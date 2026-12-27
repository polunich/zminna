<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Replacement\Application\Edit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Application\TranslationPlugin\Plugins;
use Polunich\Zminna\Locale\Application\TranslationPlugin\ShownValues;
use Polunich\Zminna\Placeholder\Application\Placeholders;
use Polunich\Zminna\Replacement\Application\Edit\EditedTexts;
use Polunich\Zminna\Replacement\Application\HookCall\OpenCalls;
use Polunich\Zminna\Replacement\Application\Replacer\PlaceholderReplacer;
use Polunich\Zminna\Replacement\Application\Replacer\TagResolver;
use Polunich\Zminna\Replacement\Application\Replacer\WrittenCharacterReferences;
use Polunich\Zminna\Replacement\Application\Report\Notification;
use Polunich\Zminna\Replacement\Infrastructure\WordPressHtmlEscaper;
use Polunich\Zminna\Shared\Infrastructure\WordPressSites;
use Polunich\Zminna\Source\Application\Registry\Registry;
use Polunich\Zminna\Tests\Extensions;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;
use Polunich\Zminna\Tests\Integration\Source\Application\InMemorySource;
use Polunich\Zminna\Tests\Unit\Replacement\Application\Report\FailureReportsSpy;
use Polunich\Zminna\Tests\Unit\Replacement\Application\TagDisplay\ServedRequestStub;

/**
 * the texts that authors edit, which hold no placeholder
 */
final class EditedTextsTest extends WordPressTestCase
{
    /**
     * a string in the form of a placeholder that the site did not sign
     */
    private const UNREADABLE = 'ZmInNa0123456789abcdefghijZ';

    private ServedRequestStub $servedRequest;

    private OpenCalls $openCalls;

    private Placeholders $placeholders;

    private FailureReportsSpy $failureReports;

    private EditedTexts $editedTexts;

    protected function setUp(): void
    {
        parent::setUp();

        add_action(
            'zminna_register',
            static function (Registry $registry): void {
                $registry->registerSource(
                    new InMemorySource(['a' => 'Tom & Jerry']),
                );
            },
        );
        $this->servedRequest = new ServedRequestStub();
        $tagDisplayPolicy = self::currentRequest($this->servedRequest);
        $this->openCalls = self::openFrames($tagDisplayPolicy);
        $this->placeholders = self::placeholders();
        $this->failureReports = new FailureReportsSpy();
        $this->editedTexts = new EditedTexts(
            $tagDisplayPolicy,
            $this->openCalls,
            $this->placeholders,
            new PlaceholderReplacer(
                $this->placeholders,
                self::textSinks(),
                new TagResolver(
                    self::reader(),
                    new WordPressSites(),
                    self::replacementHooks(),
                    new WordPressHtmlEscaper(),
                    new ShownValues(new Plugins([], Extensions::calls())),
                ),
                $this->failureReports,
                new WrittenCharacterReferences(),
            ),
        );
    }

    /**
     * the author of the post finds in the editor the tags that they wrote
     */
    #[Test]
    public function givesTheTagsBackToHtmlSavedInARequestForTheAdmin(): void
    {
        $this->servedRequest->isForTheAdmin = true;

        self::assertSame(
            '<a href="/' . InMemorySource::tag('a') . '">'
                . InMemorySource::tag('a') . '</a>',
            $this->editedTexts->saved(
                '<a href="/' . self::valuePlaceholder('a') . '">'
                    . self::valuePlaceholder('a') . '</a>',
                new Notification(),
            ),
        );
    }

    /**
     * a text that is saved becomes a part of no text of the request,
     * also where code saves it while a filter of a text runs
     */
    #[Test]
    public function givesTheTagsBackToHtmlSavedInsideACallOfAFilter(): void
    {
        $this->servedRequest->isForTheAdmin = true;

        self::assertSame(
            ['t ' . InMemorySource::tag('a')],
            $this->insideACall(fn(): string => $this->editedTexts->saved(
                't ' . self::valuePlaceholder('a'),
                new Notification(),
            )),
        );
    }

    /**
     * a post that a page of the site saves holds what the page shows,
     * as whatever leaves the request
     */
    #[Test]
    public function putsTheValuesIntoHtmlSavedInAnyOtherRequest(): void
    {
        self::assertSame(
            '<a href="/">Tom &amp; Jerry</a>',
            $this->editedTexts->saved(
                '<a href="/' . self::valuePlaceholder('a') . '">'
                    . self::valuePlaceholder('a') . '</a>',
                new Notification(),
            ),
        );
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function requests(): iterable
    {
        yield 'for the admin' => [true];
        yield 'for the site' => [false];
    }

    /**
     * an author may write about a placeholder in the post
     */
    #[Test]
    #[DataProvider('requests')]
    public function keepsAStringOfSavedHtmlThatOnlyLooksLikeAPlaceholder(
        bool $isForTheAdmin,
    ): void {
        $this->servedRequest->isForTheAdmin = $isForTheAdmin;
        $html = '<p>' . self::UNREADABLE . '</p>';

        self::assertSame(
            $html,
            $this->editedTexts->saved($html, new Notification()),
        );
        self::assertSame([], $this->failureReports->failures);
    }

    #[Test]
    public function givesTheTagsBackInEachStringOfTheDataOfTheAdmin(): void
    {
        $this->servedRequest->isForTheAdmin = true;
        $data = [
            'id' => 5,
            'title' => ['rendered' => 't ' . self::valuePlaceholder('a')],
            'blocks' => [
                (object) [
                    'html' => '<p>' . self::valuePlaceholder('a') . '</p>',
                ],
            ],
            'slug' => self::UNREADABLE,
        ];

        self::assertEquals(
            [
                'id' => 5,
                'title' => ['rendered' => 't ' . InMemorySource::tag('a')],
                'blocks' => [
                    (object) [
                        'html' => '<p>' . InMemorySource::tag('a') . '</p>',
                    ],
                ],
                'slug' => self::UNREADABLE,
            ],
            $this->editedTexts->shown($data),
        );
        self::assertSame([], $this->failureReports->failures);
    }

    #[Test]
    public function keepsTheDataOfARequestForTheSite(): void
    {
        $data = ['title' => 't ' . self::valuePlaceholder('a')];

        self::assertSame($data, $this->editedTexts->shown($data));
    }

    /**
     * a request that a callback of a filter dispatches answers that callback,
     * whose text is finished at the end of the call
     */
    #[Test]
    public function keepsTheDataThatBecomesAPartOfAnotherTextOfTheAdmin(): void
    {
        $this->servedRequest->isForTheAdmin = true;
        $data = ['title' => 't ' . self::valuePlaceholder('a')];

        self::assertSame(
            [$data],
            $this->insideACall(fn(): array => $this->editedTexts->shown($data)),
        );
    }

    /**
     * what the calls give, each made by a callback of a display filter
     *
     * @template T
     *
     * @param \Closure(): T ...$calls
     *
     * @return list<T>
     */
    private function insideACall(\Closure ...$calls): array
    {
        $replacer = self::replacer(
            self::reader(),
            $this->openCalls,
            servedRequest: $this->servedRequest,
        );
        self::addDisplayFilter($replacer, 'test_call');
        $results = [];
        add_filter(
            'test_call',
            static function (string $text) use ($calls, &$results): string {
                foreach ($calls as $call) {
                    $results[] = $call();
                }

                return $text;
            },
        );
        apply_filters('test_call', 't');

        return $results;
    }
}
