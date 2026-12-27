<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Application\TagDisplay;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Replacement\Application\Report\WrongUse;
use Polunich\Zminna\Replacement\Application\TagDisplay\Policy;
use Polunich\Zminna\Replacement\Domain\HookCall\Destination;
use Polunich\Zminna\Replacement\Domain\TagDisplay;
use Polunich\Zminna\Tests\Unit\Replacement\Application\HooksSpy;
use Polunich\Zminna\Tests\Unit\Replacement\Application\Report\WrongUseReportsSpy;

final class PolicyTest extends TestCase
{
    private HooksSpy $hooks;

    private WrongUseReportsSpy $wrongUseReports;

    private ServedRequestStub $servedRequest;

    protected function setUp(): void
    {
        $this->hooks = new HooksSpy();
        $this->hooks->keepsTags = static fn(bool $byDefault): bool
            => $byDefault;
        $this->wrongUseReports = new WrongUseReportsSpy();
        $this->servedRequest = new ServedRequestStub();
    }

    /**
     * whether the request is for the admin, where the text goes,
     * what the filter gets, and what the text shows
     *
     * @return iterable<string, array{bool, Destination, bool, TagDisplay}>
     */
    public static function destinations(): iterable
    {
        foreach (Destination::cases() as $destination) {
            yield "{$destination->name} on the site" => [
                false,
                $destination,
                false,
                TagDisplay::Values,
            ];
        }

        yield 'the page of the admin' => [
            true,
            Destination::Page,
            true,
            TagDisplay::Tags,
        ];
        yield 'the tag of an element in the admin' => [
            true,
            Destination::HtmlTag,
            true,
            TagDisplay::Tags,
        ];
        yield 'a call in the admin' => [
            true,
            Destination::OpenCall,
            false,
            TagDisplay::Undecided,
        ];
        yield 'a block in the admin' => [
            true,
            Destination::Rendering,
            false,
            TagDisplay::Undecided,
        ];
        yield 'a log in the admin' => [
            true,
            Destination::Elsewhere,
            false,
            TagDisplay::Values,
        ];
    }

    #[Test]
    #[DataProvider('destinations')]
    public function showsTheTagsInATextThatTheAdminShows(
        bool $isForTheAdmin,
        Destination $destination,
        bool $byDefault,
        TagDisplay $expected,
    ): void {
        $this->servedRequest->isForTheAdmin = $isForTheAdmin;

        $tagDisplay = $this->tagDisplayPolicy()->tagDisplay($destination);

        self::assertSame($expected, $tagDisplay);
        self::assertSame([$byDefault], $this->hooks->keepsTagsArguments);
        self::assertSame([], $this->wrongUseReports->wrongUses);
    }

    /**
     * whether the request is for the admin, where the text goes,
     * what the filter returns, and what the text shows
     *
     * @return iterable<string, array{bool, Destination, bool, TagDisplay}>
     */
    public static function answers(): iterable
    {
        foreach (Destination::cases() as $destination) {
            yield "{$destination->name} on the site" => [
                false,
                $destination,
                true,
                TagDisplay::Tags,
            ];
            yield "{$destination->name} in the admin" => [
                true,
                $destination,
                true,
                TagDisplay::Tags,
            ];
        }

        yield 'a text of the admin with values' => [
            true,
            Destination::Page,
            false,
            TagDisplay::Values,
        ];
        yield 'a text inside a text of the admin with values' => [
            true,
            Destination::OpenCall,
            false,
            TagDisplay::Undecided,
        ];
    }

    #[Test]
    #[DataProvider('answers')]
    public function followsTheFilter(
        bool $isForTheAdmin,
        Destination $destination,
        bool $answer,
        TagDisplay $expected,
    ): void {
        $this->servedRequest->isForTheAdmin = $isForTheAdmin;
        $this->hooks->keepsTags = $answer;

        self::assertSame(
            $expected,
            $this->tagDisplayPolicy()->tagDisplay($destination),
        );
    }

    /**
     * whether the request is for the admin, where the text goes,
     * and whether it shows its tags
     *
     * @return iterable<string, array{bool, Destination, bool}>
     */
    public static function finishedTexts(): iterable
    {
        foreach (Destination::cases() as $destination) {
            yield "{$destination->name} on the site" => [
                false,
                $destination,
                false,
            ];
            yield "{$destination->name} in the admin" => [
                true,
                $destination,
                $destination !== Destination::Elsewhere,
            ];
        }
    }

    #[Test]
    #[DataProvider('finishedTexts')]
    public function showsTheTagsInATextThatItsCodeFinishesForTheAdmin(
        bool $isForTheAdmin,
        Destination $destination,
        bool $expected,
    ): void {
        $this->servedRequest->isForTheAdmin = $isForTheAdmin;

        $keepsTags = $this->tagDisplayPolicy()->keepsTags($destination);

        self::assertSame($expected, $keepsTags);
        self::assertSame([$expected], $this->hooks->keepsTagsArguments);
    }

    /**
     * whether the request is for the admin, what the filter returns,
     * the type of that, and what a text of the page shows
     *
     * @return iterable<string, array{bool, mixed, string, TagDisplay}>
     */
    public static function otherAnswers(): iterable
    {
        yield 'an integer for the admin' => [true, 0, 'int', TagDisplay::Tags];
        yield 'a string for the site' => [
            false,
            'yes',
            'string',
            TagDisplay::Values,
        ];
        yield 'null for the admin' => [true, null, 'null', TagDisplay::Tags];
    }

    #[Test]
    #[DataProvider('otherAnswers')]
    public function reportsAnAnswerThatIsNoBooleanAndFollowsTheDefault(
        bool $isForTheAdmin,
        mixed $answer,
        string $type,
        TagDisplay $expected,
    ): void {
        $this->servedRequest->isForTheAdmin = $isForTheAdmin;
        $this->hooks->keepsTags = static fn(): mixed => $answer;

        $tagDisplay = $this->tagDisplayPolicy()->tagDisplay(Destination::Page);

        self::assertSame($expected, $tagDisplay);
        self::assertSame(
            [[
                Policy::class . '::filteredDecision',
                WrongUse::NonBooleanKeepsTags,
                [$type],
            ]],
            $this->wrongUseReports->wrongUses,
        );
    }

    /**
     * a callback of the filter may show a text, such as the title of a post
     */
    #[Test]
    public function followsTheDefaultInACallbackOfTheFilter(): void
    {
        $this->servedRequest->isForTheAdmin = true;
        $tagDisplayPolicy = $this->tagDisplayPolicy();
        $inside = [];
        $this->hooks->keepsTags = static function () use (
            $tagDisplayPolicy,
            &$inside,
        ): bool {
            $inside[] = $tagDisplayPolicy->tagDisplay(Destination::Page);

            return false;
        };

        self::assertSame(
            [TagDisplay::Values, TagDisplay::Values],
            [
                $tagDisplayPolicy->tagDisplay(Destination::Page),
                $tagDisplayPolicy->tagDisplay(Destination::Page),
            ],
        );
        self::assertSame([TagDisplay::Tags, TagDisplay::Tags], $inside);
    }

    /**
     * a part of a page may wait in a fiber while the filter answers:
     * the code that goes on meanwhile is no callback of the filter
     */
    #[Test]
    public function asksTheFilterBesideACallThatWaitsInAnotherFiber(): void
    {
        $this->servedRequest->isForTheAdmin = true;
        $this->hooks->keepsTags = static function (): bool {
            if (\Fiber::getCurrent() !== null) {
                \Fiber::suspend();
            }

            return false;
        };
        $tagDisplayPolicy = $this->tagDisplayPolicy();
        $waiting = new \Fiber(
            static fn(): TagDisplay
                => $tagDisplayPolicy->tagDisplay(Destination::Page),
        );
        $waiting->start();

        $beside = $tagDisplayPolicy->tagDisplay(Destination::Page);
        $waiting->resume();

        self::assertSame(TagDisplay::Values, $beside);
        self::assertSame(TagDisplay::Values, $waiting->getReturn());
    }

    private function tagDisplayPolicy(): Policy
    {
        return new Policy(
            $this->servedRequest,
            $this->hooks,
            $this->wrongUseReports,
        );
    }
}
