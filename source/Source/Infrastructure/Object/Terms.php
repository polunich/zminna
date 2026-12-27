<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Infrastructure\Object;

use Polunich\Zminna\Source\Domain\Object\ObjectType;

/**
 * the terms of every taxonomy
 *
 * @internal
 *
 * @extends WordPressObjects<\WP_Term>
 */
final readonly class Terms extends WordPressObjects
{
    /**
     * the fields that the REST API shows, but `parent`,
     * which it shows only for a hierarchical taxonomy
     */
    private const FIELDS = [
        'term_id',
        'name',
        'slug',
        'taxonomy',
        'description',
        'count',
    ];

    public function type(): ObjectType
    {
        return ObjectType::Term;
    }

    public function label(): string
    {
        return __('term', 'zminna');
    }

    public function sensitiveNames(): array
    {
        return [];
    }

    public function prime(array $ids): void
    {
        _prime_term_caches($ids, true);
    }

    /**
     * no term of a taxonomy that is not registered:
     * `get_term()` checks the taxonomy only when it reads the term
     * from the database, not when the object cache holds it
     */
    public function object(int $id): ?object
    {
        $term = get_term($id);

        return $term instanceof \WP_Term && taxonomy_exists($term->taxonomy)
            ? $term
            : null;
    }

    /**
     * the terms of the viewable taxonomies
     */
    public function publicIds(array $objects): array
    {
        return array_map(
            static fn(): true => true,
            array_filter(
                $objects,
                static fn(\WP_Term $term): bool
                    => is_taxonomy_viewable($term->taxonomy),
            ),
        );
    }

    protected function publicFields(object $object): array
    {
        return is_taxonomy_hierarchical($object->taxonomy)
            ? [...self::FIELDS, 'parent']
            : self::FIELDS;
    }

    protected function subtype(object $object): string
    {
        return $object->taxonomy;
    }
}
