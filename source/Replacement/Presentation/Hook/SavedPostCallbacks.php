<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Presentation\Hook;

use Polunich\Zminna\Replacement\Application\Edit\EditedPostTypes;
use Polunich\Zminna\Replacement\Application\Edit\EditedTexts;
use Polunich\Zminna\Replacement\Application\Report\Notification;
use Polunich\Zminna\Replacement\Application\Report\WrongUseReports;
use Polunich\Zminna\Shared\Presentation\Hook\GuardedCallback;

/**
 * takes the placeholders out of the texts of a post before it is saved,
 * where authors edit the posts of its type
 *
 * @internal
 */
final readonly class SavedPostCallbacks
{
    private const TEXT_FIELDS = ['post_title', 'post_content', 'post_excerpt'];

    public function __construct(
        private EditedTexts $editedTexts,
        private EditedPostTypes $editedPostTypes,
        private WrongUseReports $wrongUseReports,
    ) {}

    /**
     * before the callbacks of other code, which read what is saved,
     * and after them, for a text that one of them renders
     */
    public function addHooks(): void
    {
        GuardedCallback::add(
            'wp_insert_post_data',
            $this->finish(...),
            PHP_INT_MIN,
        );
        GuardedCallback::add(
            'wp_insert_post_data',
            $this->finish(...),
            PHP_INT_MAX,
        );
        GuardedCallback::add(
            'wp_insert_attachment_data',
            $this->finish(...),
            PHP_INT_MIN,
        );
        GuardedCallback::add(
            'wp_insert_attachment_data',
            $this->finish(...),
            PHP_INT_MAX,
        );
    }

    /**
     * @param mixed $post the fields of the post by their names,
     *        with slashes, which WordPress takes away right after the filter
     */
    private function finish(mixed $post): mixed
    {
        $postType = is_array($post) ? $post['post_type'] ?? null : null;

        if (
            !is_array($post)
            || !is_string($postType)
            || !$this->editedPostTypes->contain($postType)
        ) {
            return $post;
        }

        $notification = new Notification();

        foreach (self::TEXT_FIELDS as $field) {
            $slashedText = $post[$field] ?? null;

            if (!is_string($slashedText)) {
                continue;
            }

            $text = stripslashes($slashedText);
            $savedText = $this->editedTexts->saved($text, $notification);

            if ($savedText !== $text) {
                $post[$field] = addslashes($savedText);
            }
        }

        $notification->reportThrough($this->wrongUseReports, __METHOD__);

        return $post;
    }
}
