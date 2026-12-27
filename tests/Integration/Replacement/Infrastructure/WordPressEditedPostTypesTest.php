<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Replacement\Infrastructure;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Replacement\Infrastructure\WordPressEditedPostTypes;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

final class WordPressEditedPostTypesTest extends WordPressTestCase
{
    private const POST_TYPE = 'zminna_test_type';

    protected function tearDown(): void
    {
        unregister_post_type(self::POST_TYPE);

        parent::tearDown();
    }

    /**
     * whether the type has a screen of the admin,
     * whether it is in the REST API, and whether authors edit its posts
     *
     * @return iterable<string, array{bool, bool, bool}>
     */
    public static function postTypes(): iterable
    {
        yield 'a screen of the admin' => [true, false, true];
        yield 'the REST API, for the block editor' => [false, true, true];
        yield 'neither, as what code keeps for itself' => [false, false, false];
    }

    #[Test]
    #[DataProvider('postTypes')]
    public function tellsWhetherAuthorsEditThePostsOfAType(
        bool $showsUi,
        bool $showsInRest,
        bool $isEdited,
    ): void {
        register_post_type(self::POST_TYPE, [
            'public' => false,
            'show_ui' => $showsUi,
            'show_in_rest' => $showsInRest,
        ]);

        self::assertSame(
            $isEdited,
            (new WordPressEditedPostTypes())->contain(self::POST_TYPE),
        );
    }

    #[Test]
    public function tellsThatNoAuthorEditsThePostsOfATypeThatIsNotRegistered(
    ): void {
        self::assertFalse(
            (new WordPressEditedPostTypes())->contain(self::POST_TYPE),
        );
    }
}
