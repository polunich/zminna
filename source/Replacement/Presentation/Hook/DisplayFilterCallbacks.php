<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Presentation\Hook;

use Polunich\Zminna\Replacement\Application\DisplayFilters;
use Polunich\Zminna\Replacement\Application\HookCall\FilterCallback;
use Polunich\Zminna\Replacement\Application\PostTitles;
use Polunich\Zminna\Replacement\Application\Replacer\Replacer;
use Polunich\Zminna\Replacement\Application\Report\Notification;
use Polunich\Zminna\Replacement\Application\Report\WrongUseReports;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Shared\Presentation\Hook\GuardedCallback;
use Polunich\Zminna\Shared\Presentation\Hook\HookArguments;
use Polunich\Zminna\Source\Application\Reading\Reader;
use Polunich\Zminna\Tag\Domain\Scanner\Scanner;
use Polunich\Zminna\Tag\Domain\Tag;

/**
 * replaces the tags of the text of the display filters:
 * each sets the tags aside at its priority
 * and puts the values back at its end.
 * the filters of `DisplayFilters::SHORTCODE_FILTERS` hold every value back
 * from their start to their end, whether the site lists them or not.
 * the tags of the posts of a query, in the fields that display filters show,
 * are read together with the first value that the request shows
 *
 * @internal
 */
final class DisplayFilterCallbacks
{
    /**
     * the field of a post that each filter renders, by the name of the filter
     */
    private const POST_FIELDS = [
        'the_content' => 'post_content',
        'get_the_excerpt' => 'post_excerpt',
        'the_title' => 'post_title',
        'single_post_title' => 'post_title',
    ];

    private readonly Scanner $scanner;

    public function __construct(
        private readonly DisplayFilters $displayFilters,
        private readonly Replacer $replacer,
        private readonly Reader $reader,
        private readonly PostTitles $postTitles,
        private readonly WrongUseReports $wrongUseReports,
    ) {
        $this->scanner = new Scanner();
    }

    public function addHooks(): void
    {
        $displayFilters = $this->displayFilters->all();
        $textKinds = array_fill_keys(
            DisplayFilters::SHORTCODE_FILTERS,
            TextKind::Html,
        );
        $postFields = [];

        foreach ($displayFilters as $displayFilter) {
            $hookName = $displayFilter->hookName();
            $textKinds[$hookName] = $displayFilter->textKind();

            if (isset(self::POST_FIELDS[$hookName])) {
                $postFields[self::POST_FIELDS[$hookName]] = true;
            }
        }

        foreach ($textKinds as $hookName => $textKind) {
            GuardedCallback::add(
                $hookName,
                new FilterCallback($hookName, $textKind, $this->start(...)),
                PHP_INT_MIN,
            );
        }

        foreach ($displayFilters as $displayFilter) {
            GuardedCallback::add(
                $displayFilter->hookName(),
                new FilterCallback(
                    $displayFilter->hookName(),
                    $displayFilter->textKind(),
                    $this->setAside(...),
                ),
                $displayFilter->priority(),
                2,
            );
        }

        foreach ($textKinds as $hookName => $textKind) {
            $end = new FilterCallback(
                $hookName,
                $textKind,
                $this->end(...),
            );
            $this->replacer->endBy($end);
            GuardedCallback::add($hookName, $end, PHP_INT_MAX);
        }

        if ($postFields !== []) {
            GuardedCallback::add(
                'the_posts',
                fn(mixed $posts): mixed
                    => $this->queueTagsOf($posts, array_keys($postFields)),
                PHP_INT_MAX,
            );
        }
    }

    private function start(FilterCallback $callback, mixed $text): mixed
    {
        $this->replacer->start($callback);

        return $text;
    }

    /**
     * the text of the filter with its tags set aside,
     * or as it is where it holds none
     * or belongs to no post (`isOfNoPost()`)
     *
     * @param mixed $object the second argument of the filter
     */
    private function setAside(
        FilterCallback $callback,
        mixed $text,
        mixed $object,
    ): mixed {
        if (
            !is_string($text)
            || !Scanner::mayFindTags($text)
            || $this->isOfNoPost($callback->hookName, $object)
        ) {
            return $text;
        }

        return $this->replacer->setAside($callback, $text);
    }

    private function end(FilterCallback $end, mixed $text): mixed
    {
        $notification = new Notification();
        $finished = $this->replacer->end($end, $text, $notification);
        $notification->reportThrough($this->wrongUseReports, __METHOD__);

        return $finished;
    }

    /**
     * whether the filter renders a title of no known post.
     * a title of `the_title` is no post's when no post has the ID,
     * or when the post has no title of its own:
     * a menu item without a title shows the name of a term.
     * a title of `single_post_title` is no post's
     * when the filter gives no post
     *
     * @param mixed $object the second argument of the filter
     */
    private function isOfNoPost(string $hookName, mixed $object): bool
    {
        if ($hookName === 'single_post_title') {
            return !$object instanceof \WP_Post;
        }

        if ($hookName !== 'the_title') {
            return false;
        }

        $id = HookArguments::id($object);
        $title = $id === null ? null : $this->postTitles->titleOf($id);

        return $title === null || $title === '';
    }

    /**
     * queues the tags of the fields of the posts of a query,
     * also those that open a fallback and those inside one,
     * as the values decide which fallbacks show.
     * the next read for the request takes them along,
     * so that each source is read once for all of them, shown or not.
     * where the texts keep their tags, no value is shown
     *
     * @param list<value-of<self::POST_FIELDS>> $fields the fields
     *        that display filters show
     */
    private function queueTagsOf(mixed $posts, array $fields): mixed
    {
        if (
            !is_array($posts)
            || !$this->replacer->showsValues(TextKind::Html)
        ) {
            return $posts;
        }

        $this->reader->queue(
            array_values(array_filter($posts, is_object(...))),
            fn(object $post): array => $post instanceof \WP_Post
                ? $this->tagsOf($post, $fields)
                : [],
        );

        return $posts;
    }

    /**
     * @param list<value-of<self::POST_FIELDS>> $fields
     *
     * @return list<Tag>
     */
    private function tagsOf(\WP_Post $post, array $fields): array
    {
        $texts = [
            'post_content' => $post->post_content,
            'post_excerpt' => $post->post_excerpt,
            'post_title' => $post->post_title,
        ];
        $tags = [];

        foreach ($fields as $field) {
            $tags = [...$tags, ...$this->scanner->tags($texts[$field])];
        }

        return $tags;
    }
}
