<?php

declare(strict_types=1);

/**
 * the network of the local site: its two sites, one for cats
 * and one for dogs, and the posts of each that show the tags.
 * it finds what an earlier run wrote: a site by its path, a term by its name,
 * a post by its slug and the comment as the latest of its post.
 * it writes the posts anew and keeps the rest,
 * so that a restart leaves one of each
 */
final readonly class LocalNetwork
{
    public function __construct(
        private WP_Network $network,
        private WP_User $admin,
    ) {}

    public function fill(): void
    {
        update_network_option($this->network->id, 'site_name', 'zminna');

        // each site shows one pet of the Petstore, Cat 1 and Dog 1,
        // and is named after its category
        $this->fillSite(get_main_site_id($this->network->id), 'cats', '1');
        $this->fillSite($this->siteId('/dogs/', 'dogs'), 'dogs', '4');
    }

    private function fillSite(
        int $siteId,
        string $category,
        string $petId,
    ): void {
        switch_to_blog($siteId);

        try {
            update_option('blogname', $category);
            $termId = self::categoryId($category);
            $petPostId = $this->savedPostId(
                'pet-of-the-week',
                'pet of the week',
                '<p>the tags of the post "built-in sources" read this post.</p>',
                [$termId],
                ['status' => 'available'],
            );
            $commentId = self::commentId($petPostId);
            $this->savedPostId(
                'built-in-sources',
                'built-in sources',
                $this->builtInSources($petPostId, $termId, $commentId),
            );
            $this->savedPostId(
                'registered-source',
                "((zminna source=petstore/pet id={$petId} field=name /)) from the Petstore",
                self::registeredSource($petId),
            );
        } finally {
            restore_current_blog();
        }
    }

    /**
     * the ID of the site of the path, which it adds on the first run
     */
    private function siteId(string $path, string $title): int
    {
        $site = get_site_by_path($this->network->domain, $path);

        // WordPress gives the main site for a path that no site has
        if ($site instanceof WP_Site && $site->path === $path) {
            return (int) $site->blog_id;
        }

        return self::withoutError(wp_insert_site([
            'domain' => $this->network->domain,
            'path' => $path,
            'title' => $title,
            'user_id' => $this->admin->ID,
        ]));
    }

    /**
     * the ID of the category of the name, which it adds on the first run
     */
    private static function categoryId(string $name): int
    {
        $term = get_term_by('name', $name, 'category');

        if ($term instanceof WP_Term) {
            return $term->term_id;
        }

        $inserted = self::withoutError(wp_insert_term($name, 'category'));

        return (int) $inserted['term_id'];
    }

    /**
     * the ID of the comment of the post, which it adds on the first run
     */
    private static function commentId(int $postId): int
    {
        $comments = get_comments(['post_id' => $postId, 'number' => 1]);
        $comment = is_array($comments) ? reset($comments) : false;

        if ($comment instanceof WP_Comment) {
            return (int) $comment->comment_ID;
        }

        $commentId = wp_insert_comment([
            'comment_post_ID' => $postId,
            'comment_author' => 'John',
            'comment_content' => 'adorable.',
            'comment_approved' => 1,
        ]);

        if ($commentId === false) {
            throw new RuntimeException('the comment was not saved.');
        }

        return $commentId;
    }

    /**
     * writes the post, that of an earlier run anew:
     * the tags of its text name the IDs of other objects,
     * which may have changed since
     *
     * @param list<int> $categoryIds
     * @param array<string, string> $meta
     */
    private function savedPostId(
        string $slug,
        string $title,
        string $content,
        array $categoryIds = [],
        array $meta = [],
    ): int {
        $found = get_page_by_path($slug, 'OBJECT', 'post');

        // WordPress unslashes the text of a post and the values of its meta
        return self::withoutError(wp_insert_post([
            'ID' => $found instanceof WP_Post ? $found->ID : 0,
            'post_name' => $slug,
            'post_title' => wp_slash($title),
            'post_content' => wp_slash($content),
            'post_status' => 'publish',
            'post_author' => $this->admin->ID,
            'post_category' => $categoryIds,
            'meta_input' => wp_slash($meta),
        ], true));
    }

    private function builtInSources(
        int $postId,
        int $termId,
        int $commentId,
    ): string {
        $userId = $this->admin->ID;

        return self::listOfTags(
            'each line shows a tag as an author types it, and what the page shows in its place.',
            [
                self::line("source=post id={$postId} field=post_title"),
                self::line("source=post id={$postId} meta=status"),
                self::line("source=term id={$termId} field=name"),
                self::line(
                    "source=comment id={$commentId} field=comment_author",
                ),
                self::line("source=user id={$userId} field=display_name"),
                self::line(
                    "source=user id={$userId} field=user_email",
                    'a sensitive field: nothing',
                ),
                self::line(
                    "source=post id={$postId} meta=missing",
                    'a meta key that is not registered: nothing',
                ),
                self::lineWithFallback(
                    "source=post id={$postId} meta=missing",
                    'no status',
                    'a meta key that is not registered: the fallback',
                ),
            ],
        );
    }

    private static function registeredSource(string $petId): string
    {
        return self::listOfTags(
            'the title reads the source <code>petstore/pet</code> of <code>environment/mu-plugins/petstore.php</code>, which asks the Petstore of <code>environment/compose.yaml</code> once for each pet.',
            [
                self::line("source=petstore/pet id={$petId} field=name"),
                self::line("source=petstore/pet id={$petId} field=status"),
                self::line("source=petstore/pet id={$petId} field=category"),
                self::line(
                    'source=petstore/pet id=11 field=name',
                    'no such pet: nothing',
                ),
                self::lineWithFallback(
                    'source=petstore/pet id=11 field=name',
                    'unknown pet',
                    'no such pet: the fallback',
                ),
                self::line(
                    "source=petstore/pet id={$petId} field=photo",
                    'invalid arguments: nothing',
                ),
            ],
        );
    }

    /**
     * @param list<string> $lines
     */
    private static function listOfTags(string $lead, array $lines): string
    {
        return sprintf('<p>%s</p><ul>%s</ul>', $lead, implode('', $lines));
    }

    /**
     * a tag as the author types it, which `&#40;` shows without making it one,
     * and the same tag, which the page shows replaced
     */
    private static function line(string $arguments, string $note = ''): string
    {
        return sprintf(
            '<li><code>&#40;(zminna %1$s /))</code>: ((zminna %1$s /))%2$s</li>',
            $arguments,
            self::parenthesized($note),
        );
    }

    private static function lineWithFallback(
        string $arguments,
        string $fallback,
        string $note,
    ): string {
        return sprintf(
            '<li><code>&#40;(zminna %1$s))%2$s&#40;(/zminna))</code>: ((zminna %1$s))%2$s((/zminna))%3$s</li>',
            $arguments,
            $fallback,
            self::parenthesized($note),
        );
    }

    private static function parenthesized(string $note): string
    {
        return $note === '' ? '' : " ({$note})";
    }

    /**
     * @template T
     *
     * @param T|WP_Error $result
     *
     * @return T
     */
    private static function withoutError(mixed $result): mixed
    {
        if ($result instanceof WP_Error) {
            throw new RuntimeException($result->get_error_message());
        }

        return $result;
    }
}
