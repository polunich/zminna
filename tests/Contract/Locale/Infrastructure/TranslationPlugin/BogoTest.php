<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Contract\Locale\Infrastructure\TranslationPlugin;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Tests\Contract\SiteTestCase;

final class BogoTest extends SiteTestCase
{
    protected static function plugin(): string
    {
        return 'bogo';
    }

    /**
     * Bogo shows a site in each locale that WordPress has installed
     */
    protected static function localeSetup(): string
    {
        return '';
    }

    #[Test]
    public function showsThePublicTranslationsOfTheNamedObjects(): void
    {
        self::$site->run(<<<'PHP'
            $mug = storePost('Blue mug', '', ['price' => '1234.5']);
            $cup = bogo_duplicate_post($mug, 'de_DE');
            wp_update_post([
                'ID' => $cup,
                'post_title' => 'Blaue Tasse',
                'post_status' => 'publish',
            ]);
            $glass = storePost('Glass');
            $draft = bogo_duplicate_post($glass, 'de_DE');
            wp_update_post(['ID' => $draft, 'post_title' => 'Entwurf']);
            $mugs = storeCategory('Mugs');
            Bogo_POMO::export('de_DE', [[
                'singular' => "category:{$mugs}",
                'context' => 'category',
                'translations' => ['Tassen'],
            ]]);
            $page = storePost('Page', name: 'page');
            $germanPage = bogo_duplicate_post($page, 'de_DE');
            wp_update_post([
                'ID' => $germanPage,
                'post_name' => 'seite',
                'post_title' => tagOf('post', $mug, 'field=post_title'),
                'post_content' => paragraphs(
                    tagOf(
                        'post',
                        $mug,
                        'meta=price format=currency format_currency=EUR',
                    ),
                    tagOf('term', $mugs, 'field=name'),
                    tagOf('post', $glass, 'field=post_title'),
                ),
                'post_status' => 'publish',
            ]);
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
        $values = self::$site->run(<<<'PHP'
            $mug = storePost('Blue mug');
            $cup = bogo_duplicate_post($mug, 'de_DE');
            wp_update_post([
                'ID' => $cup,
                'post_title' => 'Blaue Tasse',
                'post_status' => 'publish',
            ]);
            $mugs = storeCategory('Mugs');
            Bogo_POMO::export('de_DE', [[
                'singular' => "category:{$mugs}",
                'context' => 'category',
                'translations' => ['Tassen'],
            ]]);

            return [
                zminna()->tagPreview(
                    tagOf('post', $mug, 'field=post_title'),
                    'de_DE',
                )?->value(),
                zminna()->tagPreview(
                    tagOf('term', $mugs, 'field=name'),
                    'de_DE',
                )?->value(),
                get_term($mugs)->name,
            ];
            PHP);

        self::assertSame(['Blaue Tasse', 'Tassen', 'Mugs'], $values);
    }

    #[Test]
    public function announcesThePostsOfAGroupAsItIsMadeAndTakenApart(): void
    {
        $announced = self::$site->run(<<<'PHP'
            $mug = storePost('Blue mug');
            $cup = 0;
            $grouped = idsAnnouncedDuring(
                'post',
                static function () use ($mug, &$cup): void {
                    $cup = bogo_duplicate_post($mug, 'de_DE');
                },
            );

            return [
                'posts' => [$mug, $cup],
                'grouped posts' => $grouped,
                'posts of a deleted one' => idsAnnouncedDuring(
                    'post',
                    static fn() => wp_delete_post($cup, true),
                ),
            ];
            PHP);

        self::assertIsArray($announced);
        self::assertSame($announced['posts'], $announced['grouped posts']);
        self::assertSame(
            $announced['posts'],
            $announced['posts of a deleted one'],
        );
    }

    /**
     * the page redirects once it has saved the names and ends the request:
     * an exception leaves it before that end
     */
    #[Test]
    public function announcesTheTermsAsThePageOfTheirNamesSavesThem(): void
    {
        $values = self::$site->run(<<<'PHP'
            $mugs = storeCategory('Mugs');
            $name = static fn(): ?string => zminna()->tagPreview(
                tagOf('term', $mugs, 'field=name'),
                'de_DE',
            )?->value();
            $values = [$name()];
            add_action(
                'zminna_values_changed',
                static function (mixed ...$change) use (&$values): void {
                    $values[] = $change;
                },
                10,
                2,
            );
            add_filter(
                'wp_redirect',
                static fn() => throw new RuntimeException('leaves the page'),
                PHP_INT_MAX,
            );
            wp_set_current_user(1);
            do_action('admin_menu');
            $_POST = [
                'action' => 'save',
                'locale' => 'de_DE',
                "category:{$mugs}" => 'Tassen',
            ];
            $_REQUEST['_wpnonce']
                = wp_create_nonce('bogo-edit-text-translation');

            try {
                bogo_load_texts_page();
            } catch (RuntimeException $exception) {
                $values[] = $exception->getMessage();
            }

            return [...$values, $name()];
            PHP);

        self::assertSame(
            ['Mugs', ['term', null], 'leaves the page', 'Tassen'],
            $values,
        );
    }
}
