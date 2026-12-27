<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Domain\Object;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Source\Domain\Object\PostChange;

final class PostChangeTest extends TestCase
{
    private const POST = [
        'post_type' => 'post',
        'post_status' => 'publish',
        'post_author' => '7',
        'post_parent' => 0,
    ];

    #[Test]
    public function touchesTheFieldsThatDiffer(): void
    {
        $change = PostChange::between(
            5,
            self::POST,
            ['post_type' => 'page'] + self::POST,
        );

        self::assertSame([5], $change->postIds);
        self::assertTrue($change->touches('post_type'));
        self::assertTrue($change->touches('post_status', 'post_type'));
        self::assertFalse($change->touches('post_status', 'post_author'));
    }

    #[Test]
    public function touchesEveryFieldOfADeletedPost(): void
    {
        $change = PostChange::between(5, self::POST, []);

        foreach (array_keys(self::POST) as $field) {
            self::assertTrue($change->touches($field), $field);
        }
    }

    /**
     * an attachment takes the status of its parent; a page does not
     */
    #[Test]
    public function touchesTheStatusOfAnAttachmentWithAnotherParent(): void
    {
        $parents = [['post_parent' => 1], ['post_parent' => 2]];
        $ofAnAttachment = PostChange::between(5, ...array_map(
            static fn(array $parent): array
                => $parent + ['post_type' => 'attachment'],
            $parents,
        ));
        $ofAPage = PostChange::between(5, ...array_map(
            static fn(array $parent): array => $parent + ['post_type' => 'page'],
            $parents,
        ));

        self::assertTrue($ofAnAttachment->touches('post_status'));
        self::assertFalse($ofAPage->touches('post_status'));
    }

    #[Test]
    public function holdsTheAuthorsOfAPostPublishedBeforeOrAfter(): void
    {
        $draft = ['post_status' => 'draft', 'post_author' => '8'] + self::POST;

        self::assertSame(
            [7],
            PostChange::between(5, self::POST, $draft)->publishedAuthorIds,
        );
        self::assertSame(
            [7],
            PostChange::between(5, $draft, self::POST)->publishedAuthorIds,
        );
        self::assertSame(
            [7],
            PostChange::between(5, self::POST, self::POST)->publishedAuthorIds,
        );
        self::assertSame(
            [],
            PostChange::between(5, $draft, [])->publishedAuthorIds,
        );
    }

    #[Test]
    public function touchesTheStatusAloneOfAttachmentsThatInheritIt(): void
    {
        $change = PostChange::ofInheritedStatus([5, 6]);

        self::assertSame([5, 6], $change->postIds);
        self::assertTrue($change->touches('post_status'));
        self::assertFalse($change->touches(
            'post_type',
            'post_password',
            'post_author',
            'post_parent',
        ));
        self::assertSame([], $change->publishedAuthorIds);
    }
}
