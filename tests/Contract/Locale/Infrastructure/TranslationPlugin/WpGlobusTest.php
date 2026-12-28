<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Contract\Locale\Infrastructure\TranslationPlugin;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Tests\Contract\SiteTestCase;

final class WpGlobusTest extends SiteTestCase
{
    protected static function plugin(): string
    {
        return 'wpglobus';
    }

    protected static function localeSetup(): string
    {
        return <<<'PHP'
            update_option('wpglobus_option', [
                'enabled_languages' => ['en' => 1, 'de' => 1],
            ]);
            PHP;
    }

    #[Test]
    public function showsTheTextsOfTheLocaleOfThePage(): void
    {
        self::$site->run(<<<'PHP'
            $mug = storePost('{:en}Blue mug{:}{:de}Blaue Tasse{:}', '', [
                'price' => '1234.5',
                'status' => '{:en}in stock{:}{:de}auf Lager{:}',
            ]);
            $glass = storePost('{:en}Glass{:}');
            $mugs = storeCategory('{:en}Mugs{:}{:de}Tassen{:}');
            storePost(
                tagOf('post', $mug, 'field=post_title'),
                paragraphs(
                    tagOf(
                        'post',
                        $mug,
                        'meta=price format=currency format_currency=EUR',
                    ),
                    tagOf('post', $mug, 'meta=status'),
                    tagOf('term', $mugs, 'field=name'),
                    tagOf('post', $glass, 'field=post_title'),
                ),
                name: 'page',
            );
            PHP);

        $texts = self::$site->texts('/de/page/');

        self::assertSame([
            'Blaue Tasse',
            "1.234,50\u{A0}\u{20AC}",
            'auf Lager',
            'Tassen',
            'Glass',
        ], $texts);
    }

    #[Test]
    public function previewsATagInAnotherLocaleThanThatOfTheRequest(): void
    {
        $values = self::$site->run(<<<'PHP'
            $mug = storePost('{:en}Blue mug{:}{:de}Blaue Tasse{:}');
            $mugs = storeCategory('{:en}Mugs{:}{:de}Tassen{:}');

            return [
                zminna()->tagPreview(
                    tagOf('post', $mug, 'field=post_title'),
                    'de_DE',
                )?->value(),
                zminna()->tagPreview(
                    tagOf('term', $mugs, 'field=name'),
                    'de_DE',
                )?->value(),
            ];
            PHP);

        self::assertSame(['Blaue Tasse', 'Tassen'], $values);
    }
}
