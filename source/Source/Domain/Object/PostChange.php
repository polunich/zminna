<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Domain\Object;

/**
 * a change of posts that may change what a visitor sees of other objects,
 * such as the comments of the posts
 *
 * @internal
 */
final readonly class PostChange
{
    /**
     * the fields of a post whose change may change
     * what a visitor sees of other objects; the change holds no other
     */
    public const FIELDS = [
        'post_author',
        'post_parent',
        'post_password',
        'post_status',
        'post_type',
    ];

    /**
     * @param list<int> $postIds the posts that changed
     * @param list<int> $publishedAuthorIds the authors of the posts
     *        that are published before the change or after it
     * @param list<value-of<self::FIELDS>> $fields the names of the fields
     *        that changed
     */
    private function __construct(
        public array $postIds,
        public array $publishedAuthorIds,
        private array $fields,
    ) {}

    /**
     * the change of a post from one state to another.
     * a state is the fields of the post as stored, by name,
     * and holds none for a post that is deleted.
     * an attachment takes the status of its parent,
     * so a change of its parent counts as a change of its status
     *
     * @param array<mixed> $before
     * @param array<mixed> $after
     */
    public static function between(
        int $postId,
        array $before,
        array $after,
    ): self {
        $fields = [];

        foreach (self::FIELDS as $name) {
            if (($before[$name] ?? null) !== ($after[$name] ?? null)) {
                $fields[] = $name;
            }
        }

        $isAttachment = in_array(
            'attachment',
            [$before['post_type'] ?? null, $after['post_type'] ?? null],
            true,
        );

        if ($isAttachment && in_array('post_parent', $fields, true)) {
            $fields[] = 'post_status';
        }

        $authorIds = [];

        foreach ([$before, $after] as $state) {
            $authorId = $state['post_author'] ?? null;

            if (
                ($state['post_status'] ?? null) === 'publish'
                && is_numeric($authorId)
            ) {
                $authorIds[] = (int) $authorId;
            }
        }

        return new self(
            [$postId],
            array_values(array_unique($authorIds)),
            $fields,
        );
    }

    /**
     * a change of the status alone of attachments,
     * which take it from their parent and are never published themselves
     *
     * @param list<int> $attachmentIds
     */
    public static function ofInheritedStatus(array $attachmentIds): self
    {
        return new self($attachmentIds, [], ['post_status']);
    }

    /**
     * whether one of the fields changed
     *
     * @param value-of<self::FIELDS> ...$fields
     */
    public function touches(string ...$fields): bool
    {
        return array_intersect($fields, $this->fields) !== [];
    }
}
