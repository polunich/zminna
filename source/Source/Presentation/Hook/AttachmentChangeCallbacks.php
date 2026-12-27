<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Presentation\Hook;

use Polunich\Zminna\Shared\Presentation\Hook\GuardedCallback;
use Polunich\Zminna\Shared\Presentation\Hook\HookArguments;
use Polunich\Zminna\Source\Application\DependentObject\PostChangeTracker;

/**
 * tells of the media that WordPress attached to a post or detached.
 * the media library does so through SQL, and cleans the cache of each.
 * XML-RPC attaches the media that the text of a post names
 * and cleans no cache:
 * the actions end the methods of Blogger and MetaWeblog,
 * and the filter follows the attaching in those of WordPress
 *
 * @internal
 */
final readonly class AttachmentChangeCallbacks
{
    public function __construct(
        private PostChangeTracker $postChangeTracker,
    ) {}

    public function addHooks(): void
    {
        GuardedCallback::add(
            'clean_attachment_cache',
            fn(mixed $id) => $this->changeParent($id),
        );
        $refresh = fn(mixed $postId) => $this->refreshAttachments($postId);
        GuardedCallback::add('xmlrpc_call_success_blogger_newPost', $refresh);
        GuardedCallback::add('xmlrpc_call_success_blogger_editPost', $refresh);
        GuardedCallback::add('xmlrpc_call_success_mw_newPost', $refresh);
        GuardedCallback::add('xmlrpc_call_success_mw_editPost', $refresh);
        GuardedCallback::add(
            'xmlrpc_wp_insert_post_data',
            fn(mixed $fields): mixed => $this->refreshAttachmentsOf($fields),
        );
    }

    /**
     * the fields of the post, whose attachments it refreshes
     */
    private function refreshAttachmentsOf(mixed $fields): mixed
    {
        if (is_array($fields)) {
            $this->refreshAttachments($fields['ID'] ?? null);
        }

        return $fields;
    }

    private function changeParent(mixed $attachmentId): void
    {
        $id = HookArguments::id($attachmentId);

        if ($id !== null) {
            $this->postChangeTracker->changeParent($id);
        }
    }

    private function refreshAttachments(mixed $postId): void
    {
        $id = HookArguments::id($postId);

        if ($id !== null) {
            $this->postChangeTracker->refreshAttachments($id);
        }
    }
}
