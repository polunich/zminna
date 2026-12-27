<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Presentation\Hook;

use Polunich\Zminna\Shared\Application\Sites;
use Polunich\Zminna\Shared\Presentation\Hook\GuardedCallback;
use Polunich\Zminna\Shared\Presentation\Hook\HookArguments;
use Polunich\Zminna\Source\Application\DependentObject\PostChangeTracker;
use Polunich\Zminna\Source\Application\ObjectChange\CacheCleaning;
use Polunich\Zminna\Source\Application\ObjectChange\ValuesBySite;

/**
 * tells of the updates and the deletions of posts that WordPress makes
 *
 * @internal
 */
final readonly class PostChangeCallbacks
{
    /**
     * the attachments that WordPress deleted
     * and has yet to clean from its cache, by their ID
     *
     * @var ValuesBySite<true>
     */
    private ValuesBySite $deletedAttachments;

    public function __construct(
        private PostChangeTracker $postChangeTracker,
        private CacheCleaning $cacheCleaning,
        Sites $sites,
    ) {
        $this->deletedAttachments = new ValuesBySite($sites);
    }

    public function addHooks(): void
    {
        $this->addHooksOfUpdates();
        $this->addHooksOfDeletions();
    }

    private function addHooksOfUpdates(): void
    {
        GuardedCallback::add(
            'pre_post_update',
            fn(mixed $id) => $this->beginUpdate($id),
        );
        GuardedCallback::add(
            'transition_post_status',
            fn(mixed $newStatus, mixed $oldStatus, mixed $post) => $this
                ->changeStatus($newStatus, $oldStatus, $post),
            10,
            3,
        );
        $endUpdate = fn(mixed $id, mixed $postAfter, mixed $postBefore)
            => $this->endUpdate($id, $postBefore);
        GuardedCallback::add('post_updated', $endUpdate, 10, 3);
        GuardedCallback::add('attachment_updated', $endUpdate, 10, 3);
    }

    private function addHooksOfDeletions(): void
    {
        $beginDeletion = fn(mixed $id, mixed $post) => $this
            ->beginDeletion($post);
        GuardedCallback::add('before_delete_post', $beginDeletion, 10, 2);
        GuardedCallback::add('delete_attachment', $beginDeletion, 10, 2);
        GuardedCallback::add(
            'after_delete_post',
            fn(mixed $id) => $this->endDeletion($id),
        );
        GuardedCallback::add(
            'deleted_post',
            fn(mixed $id, mixed $post) => $this
                ->endDeletionOfAttachment($post),
            10,
            2,
        );
        GuardedCallback::add(
            'clean_post_cache',
            fn(mixed $id) => $this->endDeletionOfCleanedAttachment($id),
        );
    }

    private function beginUpdate(mixed $postId): void
    {
        $id = HookArguments::id($postId);

        if ($id !== null) {
            $this->postChangeTracker->beginUpdate($id);
        }
    }

    /**
     * the former post may be out of date:
     * WordPress reads it before the callbacks of the update,
     * which may update the post again,
     * and from its cache, whose cleaning may be suspended
     */
    private function endUpdate(mixed $postId, mixed $postBefore): void
    {
        $id = HookArguments::id($postId);

        if ($id !== null) {
            $this->postChangeTracker->endUpdate(
                $id,
                $postBefore instanceof \WP_Post
                    ? get_object_vars($postBefore)
                    : null,
            );
        }
    }

    /**
     * the action gives the post as the cache of WordPress holds it,
     * so its ID alone is taken from it
     */
    private function changeStatus(
        mixed $newStatus,
        mixed $oldStatus,
        mixed $post,
    ): void {
        if (
            $post instanceof \WP_Post
            && is_string($oldStatus)
            && is_string($newStatus)
        ) {
            $this->postChangeTracker
                ->changeStatus($post->ID, $oldStatus, $newStatus);
        }
    }

    private function beginDeletion(mixed $post): void
    {
        if ($post instanceof \WP_Post) {
            $this->postChangeTracker
                ->beginDeletion($post->ID, get_object_vars($post));
        }
    }

    private function endDeletion(mixed $postId): void
    {
        $id = HookArguments::id($postId);

        if ($id !== null) {
            $this->postChangeTracker->endDeletion($id);
        }
    }

    /**
     * no action tells the end of the deletion of an attachment:
     * the cleaning of its cache comes next.
     * while that is suspended nothing comes next, and the deletion ends here
     */
    private function endDeletionOfAttachment(mixed $post): void
    {
        if (!$post instanceof \WP_Post || $post->post_type !== 'attachment') {
            return;
        }

        if ($this->cacheCleaning->isSuspended()) {
            $this->postChangeTracker->endDeletion($post->ID);
        } else {
            $this->deletedAttachments->set($post->ID, true);
        }
    }

    /**
     * WordPress also cleans the cache of an attachment
     * before it deletes the attachment, as it counts its comments
     */
    private function endDeletionOfCleanedAttachment(mixed $postId): void
    {
        $id = HookArguments::id($postId);

        if ($id !== null && $this->deletedAttachments->get($id) !== null) {
            $this->deletedAttachments->remove($id);
            $this->postChangeTracker->endDeletion($id);
        }
    }
}
