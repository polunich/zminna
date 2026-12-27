<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Infrastructure\DependentObject;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Source\Domain\Object\PostChange;
use Polunich\Zminna\Source\Infrastructure\DependentObject\WordPressDirectDependents;
use Polunich\Zminna\Source\Infrastructure\Object\Comments;
use Polunich\Zminna\Source\Infrastructure\Object\Posts;
use Polunich\Zminna\Source\Infrastructure\Object\Terms;
use Polunich\Zminna\Source\Infrastructure\Object\Users;
use Polunich\Zminna\Tests\Integration\Source\Infrastructure\Object\WordPressObjectsTestCase;

final class WordPressDirectDependentsTest extends WordPressObjectsTestCase
{
    /**
     * the comment and the attachment of the attachment
     * depend on the change of the attachment, not on that of the post
     */
    #[Test]
    public function findsWhatDependsOnThePostItself(): void
    {
        $authorId = self::factory()->user->create();
        $post = self::post(
            self::factory()->post->create(['post_author' => $authorId]),
        );
        $attachment = self::attachment($post->ID);
        self::attachment($attachment->ID);
        $comment = self::comment($post->ID);
        self::comment($attachment->ID);

        $change = PostChange::between(
            $post->ID,
            get_object_vars($post),
            ['post_status' => 'draft'] + get_object_vars($post),
        );
        $ids = [];

        foreach (self::directDependents()->ids($change) as $type => $idsOfType) {
            $ids[$type->value] = [...$idsOfType];
        }

        self::assertSame(
            [
                'post' => [$attachment->ID],
                'term' => [],
                'comment' => [(int) $comment->comment_ID],
                'user' => [$authorId],
            ],
            $ids,
        );
    }

    private static function directDependents(): WordPressDirectDependents
    {
        return new WordPressDirectDependents(
            [new Posts(), new Terms(), new Comments(), new Users()],
        );
    }
}
