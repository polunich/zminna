<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Infrastructure\Object;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Source\Domain\Object\PostChange;
use Polunich\Zminna\Source\Infrastructure\Object\Users;

final class UsersTest extends WordPressObjectsTestCase
{
    #[Test]
    public function seesAUserWithAPublishedPostOfATypeThatTheRestApiShows(
    ): void {
        register_post_type('zminna_note', [
            'public' => true,
            'show_in_rest' => false,
        ]);
        $author = self::user(self::factory()->user->create());
        self::factory()->post->create(['post_author' => $author->ID]);
        $drafter = self::user(self::factory()->user->create());
        self::factory()->post->create([
            'post_author' => $drafter->ID,
            'post_status' => 'draft',
        ]);
        $noteWriter = self::user(self::factory()->user->create());
        self::factory()->post->create([
            'post_author' => $noteWriter->ID,
            'post_type' => 'zminna_note',
        ]);
        $reader = self::user(self::factory()->user->create());

        self::assertSame(
            [$author->ID],
            self::publicIds(new Users(), [$author, $drafter, $noteWriter, $reader]),
        );
    }

    /**
     * WordPress counts the private posts for a user who may read them
     */
    #[Test]
    public function decidesTheSameForEveryReader(): void
    {
        $author = self::user(self::factory()->user->create());
        self::factory()->post->create([
            'post_author' => $author->ID,
            'post_status' => 'private',
        ]);
        wp_set_current_user(
            self::factory()->user->create(['role' => 'administrator']),
        );

        self::assertSame([], self::publicIds(new Users(), [$author]));
    }

    #[Test]
    public function showsTheFieldsThatTheRestApiShowsForAUser(): void
    {
        $user = self::user(self::factory()->user->create());

        self::assertSame(
            ['ID', 'display_name', 'user_nicename', 'user_url'],
            self::shownFields(new Users(), $user),
        );
    }

    /**
     * the REST API keeps the other names of a user for editing
     */
    #[Test]
    public function showsTheBiographicalInfoAsTheRestApiShowsIt(): void
    {
        $user = self::user(self::factory()->user->create([
            'description' => 'a bio',
            'first_name' => 'John',
            'nickname' => 'johnny',
        ]));
        self::factory()->post->create(['post_author' => $user->ID]);
        $keys = ['description', 'first_name', 'nickname'];

        $data = rest_do_request("/wp/v2/users/{$user->ID}")->get_data();
        $shownKeys = array_values(array_filter(
            $keys,
            static fn(string $key): bool
                => (new Users())->showsMeta($user, $key),
        ));

        self::assertIsArray($data);
        self::assertSame(
            ['description' => 'a bio'],
            array_intersect_key($data, array_flip($keys)),
        );
        self::assertSame(['description'], $shownKeys);
    }

    /**
     * @return iterable<
     *     string,
     *     array{array<string, string>, array<string, string>, list<int>}
     * >
     */
    public static function changesOfAPost(): iterable
    {
        $published = [
            'post_type' => 'post',
            'post_status' => 'publish',
            'post_author' => '7',
        ];
        yield 'published' => [
            ['post_status' => 'draft'] + $published,
            $published,
            [7],
        ];
        yield 'withdrawn' => [
            $published,
            ['post_status' => 'draft'] + $published,
            [7],
        ];
        yield 'of another type' => [
            $published,
            ['post_type' => 'page'] + $published,
            [7],
        ];
        yield 'of another author' => [
            $published,
            ['post_author' => '8'] + $published,
            [7, 8],
        ];
        yield 'deleted' => [$published, [], [7]];
        yield 'never published' => [
            ['post_status' => 'draft'] + $published,
            ['post_status' => 'private', 'post_author' => '8'] + $published,
            [],
        ];
        yield 'of another title' => [
            ['post_title' => 'a'] + $published,
            ['post_title' => 'b'] + $published,
            [],
        ];
    }

    /**
     * @param array<string, string> $before
     * @param array<string, string> $after
     * @param list<int> $ids
     */
    #[Test]
    #[DataProvider('changesOfAPost')]
    public function dependsOnAPublishedPostWithItsAuthors(
        array $before,
        array $after,
        array $ids,
    ): void {
        self::assertSame(
            $ids,
            (new Users())->dependentIds(PostChange::between(1, $before, $after)),
        );
    }
}
