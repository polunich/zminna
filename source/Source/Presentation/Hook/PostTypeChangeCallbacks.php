<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Presentation\Hook;

use Polunich\Zminna\Shared\Presentation\Hook\GuardedCallback;
use Polunich\Zminna\Source\Application\DependentObject\PostChangeTracker;

/**
 * tells of the posts whose type `set_post_type()` wrote.
 * it writes the type through SQL:
 * it filters the type with `pre_post_type` before that,
 * and cleans the cache of the post after it.
 * an update filters the type as well,
 * but then filters the fields of the post before it cleans the cache,
 * which tells the two apart
 *
 * @internal
 */
final class PostTypeChangeCallbacks
{
    /**
     * whether `set_post_type()` is about to write the type of a post
     */
    private bool $isTypeWritten = false;

    public function __construct(
        private readonly PostChangeTracker $postChangeTracker,
    ) {}

    public function addHooks(): void
    {
        $forgetType = function (mixed $fields): mixed {
            $this->isTypeWritten = false;

            return $fields;
        };
        GuardedCallback::add(
            'pre_post_type',
            function (mixed $type): mixed {
                $this->isTypeWritten = true;

                return $type;
            },
        );
        GuardedCallback::add('wp_insert_post_data', $forgetType);
        GuardedCallback::add('wp_insert_attachment_data', $forgetType);
        GuardedCallback::add(
            'clean_post_cache',
            fn(mixed $id, mixed $post) => $this->changeType($post),
            10,
            2,
        );
    }

    private function changeType(mixed $post): void
    {
        if ($this->isTypeWritten && $post instanceof \WP_Post) {
            $this->isTypeWritten = false;
            $this->postChangeTracker->changeType($post->ID);
        }
    }
}
