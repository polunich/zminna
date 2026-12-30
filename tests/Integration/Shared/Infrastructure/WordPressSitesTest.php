<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Shared\Infrastructure;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Shared\Infrastructure\WordPressSites;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

final class WordPressSitesTest extends WordPressTestCase
{
    #[Test]
    public function givesTheIdOfTheCurrentSite(): void
    {
        self::assertSame(
            get_current_blog_id(),
            (new WordPressSites())->currentId(),
        );
    }

    #[Test]
    public function givesTheIdOfTheSiteItIsSwitchedTo(): void
    {
        self::skipWithoutNetwork();
        $siteId = self::factory()->blog->create();

        switch_to_blog($siteId);

        self::assertSame($siteId, (new WordPressSites())->currentId());
    }

    #[Test]
    public function givesTheIdOfTheSiteThatServesTheRequest(): void
    {
        self::assertSame(
            get_current_blog_id(),
            (new WordPressSites())->servingId(),
        );
    }

    #[Test]
    public function givesTheIdOfTheSiteThatServesTheRequestAfterASwitch(
    ): void {
        self::skipWithoutNetwork();
        $servingId = get_current_blog_id();

        switch_to_blog(self::factory()->blog->create());

        self::assertSame($servingId, (new WordPressSites())->servingId());
    }

    #[Test]
    public function tellsThatTheCurrentSiteExists(): void
    {
        self::assertTrue(
            (new WordPressSites())->has(get_current_blog_id()),
        );
    }

    #[Test]
    public function tellsThatNoSiteHasAnIdThatNoneWasGiven(): void
    {
        self::assertFalse((new WordPressSites())->has(999_999));
    }

    #[Test]
    public function tellsThatAnotherSiteOfTheNetworkExists(): void
    {
        self::skipWithoutNetwork();
        $siteId = self::factory()->blog->create();

        self::assertTrue((new WordPressSites())->has($siteId));
    }

    /**
     * WordPress keeps the row of a site that it marks as deleted
     */
    #[Test]
    public function tellsThatADeletedSiteIsGone(): void
    {
        self::skipWithoutNetwork();
        $siteId = self::factory()->blog->create();
        wpmu_delete_blog($siteId);

        self::assertInstanceOf(\WP_Site::class, get_site($siteId));
        self::assertFalse((new WordPressSites())->has($siteId));
    }

    #[Test]
    public function runsAnOperationOnAnotherSiteAndComesBack(): void
    {
        self::skipWithoutNetwork();
        $firstId = get_current_blog_id();
        $siteId = self::factory()->blog->create();

        $seenId = (new WordPressSites())
            ->within($siteId, static fn(): int => get_current_blog_id());

        self::assertSame([$siteId, $firstId], [$seenId, get_current_blog_id()]);
    }

    #[Test]
    public function comesBackFromAnOperationThatThrows(): void
    {
        self::skipWithoutNetwork();
        $firstId = get_current_blog_id();
        $siteId = self::factory()->blog->create();

        try {
            (new WordPressSites())->within(
                $siteId,
                static function (): void {
                    throw new \RuntimeException('stopped.');
                },
            );
        } catch (\RuntimeException) {
        }

        self::assertSame($firstId, get_current_blog_id());
    }
}
