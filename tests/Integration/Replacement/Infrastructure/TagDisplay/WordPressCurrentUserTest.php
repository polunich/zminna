<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Replacement\Infrastructure\TagDisplay;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Replacement\Infrastructure\TagDisplay\WordPressCurrentUser;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

final class WordPressCurrentUserTest extends WordPressTestCase
{
    /**
     * a role that a test adds with the capabilities it needs
     */
    private const ROLE = 'zminna_test_role';

    /**
     * a post type of a plugin with capabilities of its own
     */
    private const POST_TYPE = 'zminna_product';

    protected function setUp(): void
    {
        parent::setUp();

        register_post_type(self::POST_TYPE, [
            'capability_type' => [self::POST_TYPE, self::POST_TYPE . 's'],
            'map_meta_cap' => true,
        ]);
    }

    protected function tearDown(): void
    {
        remove_role(self::ROLE);
        unregister_post_type(self::POST_TYPE);

        parent::tearDown();
    }

    /**
     * the capability of editing
     * that posts, pages, templates and a post type of a plugin declare
     *
     * @return iterable<string, array{string}>
     */
    public static function editCapabilities(): iterable
    {
        yield 'posts' => ['edit_posts'];
        yield 'pages' => ['edit_pages'];
        yield 'templates' => ['edit_theme_options'];
        yield 'a post type of a plugin' => ['edit_' . self::POST_TYPE . 's'];
    }

    #[Test]
    #[DataProvider('editCapabilities')]
    public function tellsThatAUserCanEditPostsByTheCapabilityOfAPostType(
        string $capability,
    ): void {
        add_role(self::ROLE, 'test', ['read' => true, $capability => true]);
        wp_set_current_user(
            self::factory()->user->create(['role' => self::ROLE]),
        );

        self::assertTrue((new WordPressCurrentUser())->canEditPosts());
    }

    /**
     * no post type declares any of them for editing its posts
     */
    #[Test]
    public function tellsThatAUserWithOtherCapabilitiesCannotEditPosts(): void
    {
        add_role(self::ROLE, 'test', [
            'read' => true,
            'moderate_comments' => true,
            'delete_posts' => true,
        ]);
        wp_set_current_user(
            self::factory()->user->create(['role' => self::ROLE]),
        );

        self::assertFalse((new WordPressCurrentUser())->canEditPosts());
    }

    #[Test]
    public function tellsThatAVisitorCannotEditPosts(): void
    {
        wp_set_current_user(0);

        self::assertFalse((new WordPressCurrentUser())->canEditPosts());
    }
}
