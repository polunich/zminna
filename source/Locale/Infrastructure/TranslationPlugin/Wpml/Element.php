<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Infrastructure\TranslationPlugin\Wpml;

use Polunich\Zminna\Shared\Domain\ObjectIds;
use Polunich\Zminna\Shared\Domain\ObjectType;

/**
 * a post or a term as WPML names it.
 * the type of an element is `post_` or `tax_`
 * and the post type or the taxonomy,
 * and its ID is that of the post or the `term_taxonomy_id` of the term.
 * the elements that translate each other share a number, the `trid`,
 * by which WPML may name them alone
 *
 * @internal
 */
final readonly class Element
{
    /**
     * the types of the objects, by what the type of an element starts with
     */
    private const TYPES_BY_CONTEXT = [
        'post' => ObjectType::Post,
        'tax' => ObjectType::Term,
    ];

    /**
     * @param int|null $id null where the `trid` alone is known
     */
    private function __construct(
        public ObjectType $objectType,
        private string $type,
        private ?int $id,
        private ?int $trid,
    ) {}

    /**
     * the element of the object, or null for an object
     * that WPML does not translate by another one
     */
    public static function ofObject(ObjectType $objectType, int $id): ?self
    {
        if ($objectType === ObjectType::Post) {
            return new self($objectType, self::typeOfPost($id), $id, null);
        }

        $term = $objectType === ObjectType::Term ? get_term($id) : null;

        if (!$term instanceof \WP_Term) {
            return null;
        }

        return new self(
            $objectType,
            "tax_{$term->taxonomy}",
            $term->term_taxonomy_id,
            null,
        );
    }

    /**
     * the element or the group that a hook of WPML names by its details,
     * or null where they name neither
     *
     * @param array<mixed> $details
     */
    public static function fromDetails(array $details): ?self
    {
        $objectTypes = self::objectTypes($details);
        $id = ObjectIds::idFrom($details['element_id'] ?? null);
        $trid = ObjectIds::idFrom($details['trid'] ?? null);
        $type = $details['element_type'] ?? null;

        // WPML leaves the type of a post out as it deletes one
        if ($type === null && $id !== null) {
            $type = self::typeOfPost($id);
        }

        if (
            count($objectTypes) !== 1
            || ($id === null && $trid === null)
            || !is_string($type)
        ) {
            return null;
        }

        return new self($objectTypes[0], $type, $id, $trid);
    }

    /**
     * the types of the objects that the details of a hook may be about:
     * both where they name none, and none for an element that is no object
     *
     * @param array<mixed> $details
     *
     * @return list<ObjectType>
     */
    public static function objectTypes(array $details): array
    {
        $type = $details['element_type'] ?? $details['context'] ?? null;

        if (!is_string($type)) {
            return array_values(self::TYPES_BY_CONTEXT);
        }

        $context = explode('_', $type, 2)[0];

        return isset(self::TYPES_BY_CONTEXT[$context])
            ? [self::TYPES_BY_CONTEXT[$context]]
            : [];
    }

    /**
     * what tells the element or the group from the others of its type
     */
    public function key(): string
    {
        return $this->id === null
            ? "group {$this->trid}"
            : "element {$this->id}";
    }

    /**
     * the IDs of the objects that translate the element,
     * itself among them, by the code of their language
     *
     * @return array<array-key, int>
     */
    public function idsByLanguage(): array
    {
        $trid = $this->storedTrid();

        return $trid === null ? [] : $this->idsInGroup($trid);
    }

    /**
     * the IDs of the objects in the group of the element
     * and in the group that the `trid` names, each once:
     * a hook that tells of the element beforehand
     * names the group that it is about to join.
     * a post has its ID also without a group
     *
     * @return list<int>
     */
    public function objectIds(): array
    {
        $ids = $this->objectType === ObjectType::Post && $this->id !== null
            ? [$this->id]
            : [];

        foreach (array_unique([$this->storedTrid(), $this->trid]) as $trid) {
            if ($trid !== null) {
                $ids = [...$ids, ...array_values($this->idsInGroup($trid))];
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * the IDs of the objects in the group, by the code of their language.
     * the last argument of the filter asks for the posts of every status:
     * otherwise WPML leaves out those that the current user may not read,
     * though a group is the same whoever makes the request
     *
     * @return array<array-key, int>
     */
    private function idsInGroup(int $trid): array
    {
        $elements = apply_filters(
            // the filter is the API of WPML
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
            'wpml_get_element_translations',
            null,
            $trid,
            $this->type,
            false,
            true,
        );
        $idKey = $this->objectType === ObjectType::Term
            ? 'term_id'
            : 'element_id';
        $ids = [];

        foreach (is_array($elements) ? $elements : [] as $language => $element) {
            $id = is_object($element)
                ? ObjectIds::idFrom(get_object_vars($element)[$idKey] ?? null)
                : null;

            if ($id !== null) {
                $ids[$language] = $id;
            }
        }

        return $ids;
    }

    /**
     * the `trid` that WPML has for the element,
     * or null for one that it does not translate
     */
    private function storedTrid(): ?int
    {
        return $this->id === null ? null : ObjectIds::idFrom(apply_filters(
            // the filter is the API of WPML
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
            'wpml_element_trid',
            null,
            $this->id,
            $this->type,
        ));
    }

    private static function typeOfPost(int $id): string
    {
        return 'post_' . get_post_type($id);
    }
}
