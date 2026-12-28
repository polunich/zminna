<?php

declare(strict_types=1);

use Polunich\Zminna\Source\Domain\Lookup\ArgumentSet;

/**
 * stores a published post with its texts exactly as given:
 * the title and the content, and each meta value by its key,
 * where a translation plugin would change what `wp_insert_post()` saves
 *
 * @param array<string, string> $meta
 */
function storePost(
    string $title,
    string $content = '',
    array $meta = [],
    string $name = '',
): int {
    /** @var \wpdb $wpdb */
    global $wpdb;
    $id = wp_insert_post([
        'post_title' => 'a title',
        'post_name' => $name,
        'post_status' => 'publish',
    ], true);

    if (!is_int($id)) {
        throw new RuntimeException($id->get_error_message());
    }

    $wpdb->update(
        $wpdb->posts,
        ['post_title' => $title, 'post_content' => $content],
        ['ID' => $id],
    );

    foreach ($meta as $key => $value) {
        $wpdb->insert($wpdb->postmeta, [
            'post_id' => $id,
            'meta_key' => $key,
            'meta_value' => $value,
        ]);
    }

    clean_post_cache($id);

    return $id;
}

/**
 * stores a category with its name exactly as given
 */
function storeCategory(string $name): int
{
    /** @var \wpdb $wpdb */
    global $wpdb;
    $term = wp_insert_term(uniqid('category '), 'category');

    if (!is_array($term)) {
        throw new RuntimeException($term->get_error_message());
    }

    $id = (int) $term['term_id'];
    $wpdb->update($wpdb->terms, ['name' => $name], ['term_id' => $id]);
    clean_term_cache($id, 'category');

    return $id;
}

/**
 * the IDs of the objects of the source, `post` or `term`,
 * whose every value is announced as changed while the code runs,
 * from the lowest one
 *
 * @param \Closure(): mixed $code
 *
 * @return list<int>
 */
function idsAnnouncedDuring(string $source, \Closure $code): array
{
    $ids = [];
    $note = static function (string $changed, mixed $argumentSets) use (
        $source,
        &$ids,
    ): void {
        if ($changed !== $source || !is_array($argumentSets)) {
            return;
        }

        foreach ($argumentSets as $arguments) {
            if (
                $arguments instanceof ArgumentSet
                && array_keys($arguments->toArray()) === ['id']
            ) {
                $ids[] = (int) $arguments->get('id');
            }
        }
    };
    add_action('zminna_values_changed', $note, 10, 2);
    $code();
    remove_action('zminna_values_changed', $note);
    sort($ids);

    return array_values(array_unique($ids));
}

/**
 * the text of a tag for a value of the object
 */
function tagOf(string $source, int $id, string $arguments): string
{
    return "((zminna source={$source} id={$id} {$arguments} /))";
}

/**
 * the content of a page with each text in a paragraph
 */
function paragraphs(string ...$texts): string
{
    return '<p>' . implode('</p><p>', $texts) . '</p>';
}
