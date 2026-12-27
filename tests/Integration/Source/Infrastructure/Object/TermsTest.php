<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Infrastructure\Object;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Source\Infrastructure\Object\Terms;

final class TermsTest extends WordPressObjectsTestCase
{
    #[Test]
    public function seesATermOfAViewableTaxonomy(): void
    {
        register_taxonomy('zminna_hidden', 'post', ['public' => false]);
        $tag = self::term(self::factory()->term->create());
        $hidden = self::term(
            self::factory()->term->create(['taxonomy' => 'zminna_hidden']),
        );

        self::assertSame([$tag->term_id], self::publicIds(new Terms(), [$tag, $hidden]));
    }

    #[Test]
    public function showsTheFieldsThatTheRestApiShowsForATerm(): void
    {
        $tag = self::term(self::factory()->term->create());
        $category = self::term(
            self::factory()->term->create(['taxonomy' => 'category']),
        );

        self::assertSame(
            [
                'count',
                'description',
                'name',
                'slug',
                'taxonomy',
                'term_id',
            ],
            self::shownFields(new Terms(), $tag),
        );
        self::assertContains(
            'parent',
            self::shownFields(new Terms(), $category),
        );
    }
}
