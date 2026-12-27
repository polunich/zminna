<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Presentation\Hook;

use Polunich\Zminna\Shared\Presentation\Hook\GuardedCallback;
use Polunich\Zminna\Shared\Presentation\Hook\HookArguments;
use Polunich\Zminna\Source\Application\ObjectChange\SuspendedChangeTracker;
use Polunich\Zminna\Source\Domain\Object\ObjectType;

/**
 * tells of the posts and the terms that change
 * by the actions around the change:
 * those of the cleaning of a cache do not fire while it is suspended
 *
 * @internal
 */
final readonly class SuspendedInvalidationCallbacks
{
    public function __construct(
        private SuspendedChangeTracker $suspendedChangeTracker,
    ) {}

    public function addHooks(): void
    {
        $this->addHooksOfPosts();
        $this->addHooksOfFormerAuthors();
        $this->addHooksOfTerms();
    }

    private function addHooksOfPosts(): void
    {
        $announce = fn(mixed $id) => $this->announce(ObjectType::Post, $id);
        GuardedCallback::add('wp_insert_post', $announce);
        GuardedCallback::add('add_attachment', $announce);
        GuardedCallback::add('attachment_updated', $announce);
        GuardedCallback::add(
            'before_delete_post',
            fn(mixed $id) => $this->beginDeletion($id),
        );
        GuardedCallback::add(
            'deleted_post',
            fn(mixed $id) => $this->endDeletion($id),
        );
    }

    /**
     * WordPress gives the posts of a user to another one
     * as it deletes the user or removes the user from a site of a network,
     * and cleans the cache of the user after it
     */
    private function addHooksOfFormerAuthors(): void
    {
        GuardedCallback::add(
            'delete_user',
            fn(mixed $id, mixed $newAuthorId) => $this
                ->beginReassignment($id, $newAuthorId),
            10,
            2,
        );
        GuardedCallback::add(
            'remove_user_from_blog',
            fn(mixed $id, mixed $siteId, mixed $newAuthorId) => $this
                ->beginReassignment($id, $newAuthorId),
            10,
            3,
        );
        GuardedCallback::add(
            'clean_user_cache',
            fn(mixed $id) => $this->endReassignment($id),
        );
    }

    /**
     * a term is named by its ID in its taxonomy
     * where its fields or its count change,
     * and as it takes the parent of its deleted parent
     */
    private function addHooksOfTerms(): void
    {
        $announce = fn(mixed $id) => $this->announce(ObjectType::Term, $id);
        GuardedCallback::add('created_term', $announce);
        GuardedCallback::add('delete_term', $announce);
        $announceInTaxonomy = fn(mixed $ids) => $this->suspendedChangeTracker
            ->announceTermsInTaxonomy(HookArguments::ids($ids));
        GuardedCallback::add('edited_term_taxonomy', $announceInTaxonomy);
        GuardedCallback::add('edited_term_taxonomies', $announceInTaxonomy);
    }

    private function announce(ObjectType $type, mixed $id): void
    {
        $this->suspendedChangeTracker
            ->announceObjects($type, HookArguments::ids($id));
    }

    private function beginDeletion(mixed $postId): void
    {
        $id = HookArguments::id($postId);

        if ($id !== null) {
            $this->suspendedChangeTracker->beginDeletion($id);
        }
    }

    private function endDeletion(mixed $postId): void
    {
        $id = HookArguments::id($postId);

        if ($id !== null) {
            $this->suspendedChangeTracker->endDeletion($id);
        }
    }

    /**
     * WordPress names no other user where it deletes the posts instead
     */
    private function beginReassignment(
        mixed $userId,
        mixed $newAuthorId,
    ): void {
        $id = HookArguments::id($userId);

        if ($id !== null && HookArguments::id($newAuthorId) !== null) {
            $this->suspendedChangeTracker->beginReassignment($id);
        }
    }

    /**
     * another callback may clean the cache of the user
     * before WordPress moves the posts
     */
    private function endReassignment(mixed $userId): void
    {
        $id = HookArguments::id($userId);

        if ($id !== null) {
            $this->suspendedChangeTracker->endReassignment($id);
        }
    }
}
