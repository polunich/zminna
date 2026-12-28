<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Infrastructure\SuspendedInvalidation;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Source\Infrastructure\SuspendedInvalidation\WordPressTermIds;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

final class WordPressTermIdsTest extends WordPressTestCase
{
    /**
     * a term shared by two taxonomies has an ID in each,
     * so that the two kinds of IDs differ
     */
    #[Test]
    public function givesATermOfTwoTaxonomiesOnce(): void
    {
        $id = self::factory()->category->create();
        $categoryTaxonomyId = self::termTaxonomyId($id, 'category');
        self::database()->insert(self::database()->term_taxonomy, [
            'term_id' => $id,
            'taxonomy' => 'post_tag',
            'description' => '',
        ]);
        $tagTaxonomyId = self::database()->insert_id;
        self::assertNotSame($id, $tagTaxonomyId);

        self::assertSame(
            [$id],
            (new WordPressTermIds())
                ->ofTermTaxonomies([$categoryTaxonomyId, $tagTaxonomyId]),
        );
    }

    #[Test]
    public function leavesOutTheIdThatNoTermHasInItsTaxonomy(): void
    {
        $id = self::factory()->category->create();

        $ids = (new WordPressTermIds())->ofTermTaxonomies(
            [PHP_INT_MAX, self::termTaxonomyId($id, 'category')],
        );

        self::assertSame([$id], $ids);
    }

    #[Test]
    public function readsManyTermsThroughOneQuery(): void
    {
        $ids = array_values(self::factory()->category->create_many(3));
        $termTaxonomyIds = array_map(
            static fn(int $id): int => self::termTaxonomyId($id, 'category'),
            $ids,
        );
        $queryCount = self::database()->num_queries;

        $found = (new WordPressTermIds())->ofTermTaxonomies($termTaxonomyIds);

        self::assertSame($queryCount + 1, self::database()->num_queries);
        self::assertEqualsCanonicalizing($ids, $found);
    }

    #[Test]
    public function readsNothingForNoIds(): void
    {
        $queryCount = self::database()->num_queries;

        $ids = (new WordPressTermIds())->ofTermTaxonomies([]);

        self::assertSame([], $ids);
        self::assertSame($queryCount, self::database()->num_queries);
    }

    private static function termTaxonomyId(int $id, string $taxonomy): int
    {
        $term = get_term($id, $taxonomy);
        self::assertInstanceOf(\WP_Term::class, $term);

        return $term->term_taxonomy_id;
    }
}
