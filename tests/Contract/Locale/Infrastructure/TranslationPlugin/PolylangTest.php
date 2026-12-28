<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Contract\Locale\Infrastructure\TranslationPlugin;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Tests\Contract\SiteTestCase;

final class PolylangTest extends SiteTestCase
{
    protected static function plugin(): string
    {
        return 'polylang';
    }

    protected static function localeSetup(): string
    {
        return <<<'PHP'
            foreach (['en_US' => 'en', 'de_DE' => 'de'] as $locale => $slug) {
                PLL()->model->languages->add([
                    'locale' => $locale,
                    'slug' => $slug,
                    'name' => $slug,
                    'rtl' => false,
                    'term_group' => 0,
                ]);
            }
            PHP;
    }

    #[Test]
    public function showsThePublicTranslationsOfTheNamedObjects(): void
    {
        self::$site->run(<<<'PHP'
            $mug = storePost('Blue mug', '', ['price' => '1234.5']);
            $cup = storePost('Blaue Tasse', '', ['price' => '1234.5']);
            $draft = storePost('Entwurf');
            wp_update_post(['ID' => $draft, 'post_status' => 'draft']);
            $glass = storePost('Glass');
            $mugs = storeCategory('Mugs');
            $cups = storeCategory('Tassen');
            $page = storePost(
                tagOf('post', $mug, 'field=post_title'),
                paragraphs(
                    tagOf(
                        'post',
                        $mug,
                        'meta=price format=currency format_currency=EUR',
                    ),
                    tagOf('term', $mugs, 'field=name'),
                    tagOf('post', $glass, 'field=post_title'),
                ),
                name: 'seite',
            );

            foreach ([$mug, $glass] as $id) {
                pll_set_post_language($id, 'en');
            }

            foreach ([$cup, $draft, $page] as $id) {
                pll_set_post_language($id, 'de');
            }

            pll_save_post_translations(['en' => $mug, 'de' => $cup]);
            pll_save_post_translations(['en' => $glass, 'de' => $draft]);
            pll_set_term_language($mugs, 'en');
            pll_set_term_language($cups, 'de');
            pll_save_term_translations(['en' => $mugs, 'de' => $cups]);
            PHP);

        $texts = self::$site->texts('/de/seite/');

        self::assertSame(
            ['Blaue Tasse', "1.234,50\u{A0}\u{20AC}", 'Tassen', 'Glass'],
            $texts,
        );
    }

    #[Test]
    public function previewsATagInAnotherLocaleThanThatOfTheRequest(): void
    {
        $value = self::$site->run(<<<'PHP'
            $mug = storePost('Blue mug');
            $cup = storePost('Blaue Tasse');
            pll_set_post_language($mug, 'en');
            pll_set_post_language($cup, 'de');
            pll_save_post_translations(['en' => $mug, 'de' => $cup]);

            return zminna()->tagPreview(
                tagOf('post', $mug, 'field=post_title'),
                'de_DE',
            )?->value();
            PHP);

        self::assertSame('Blaue Tasse', $value);
    }

    #[Test]
    public function announcesTheObjectsOfAGroupAsItIsMadeAndTakenApart(): void
    {
        $announced = self::$site->run(<<<'PHP'
            $mug = storePost('Blue mug');
            $cup = storePost('Blaue Tasse');
            $mugs = storeCategory('Mugs');
            $cups = storeCategory('Tassen');
            pll_set_post_language($mug, 'en');
            pll_set_post_language($cup, 'de');
            pll_set_term_language($mugs, 'en');
            pll_set_term_language($cups, 'de');

            return [
                'posts' => [$mug, $cup],
                'grouped posts' => idsAnnouncedDuring(
                    'post',
                    static fn() => pll_save_post_translations(
                        ['en' => $mug, 'de' => $cup],
                    ),
                ),
                'posts of a deleted one' => idsAnnouncedDuring(
                    'post',
                    static fn() => wp_delete_post($cup, true),
                ),
                'terms' => [$mugs, $cups],
                // the group is a term as well
                'grouped terms' => array_values(array_intersect(
                    idsAnnouncedDuring(
                        'term',
                        static fn() => pll_save_term_translations(
                            ['en' => $mugs, 'de' => $cups],
                        ),
                    ),
                    [$mugs, $cups],
                )),
            ];
            PHP);

        self::assertIsArray($announced);
        self::assertSame($announced['posts'], $announced['grouped posts']);
        self::assertSame(
            $announced['posts'],
            $announced['posts of a deleted one'],
        );
        self::assertSame($announced['terms'], $announced['grouped terms']);
    }
}
