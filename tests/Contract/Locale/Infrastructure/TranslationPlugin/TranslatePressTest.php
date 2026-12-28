<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Contract\Locale\Infrastructure\TranslationPlugin;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Tests\Contract\SiteTestCase;

final class TranslatePressTest extends SiteTestCase
{
    protected static function plugin(): string
    {
        return 'translatepress-multilingual';
    }

    /**
     * the settings, and the tables of the translations,
     * which TranslatePress creates as its page of settings saves them
     */
    protected static function localeSetup(): string
    {
        return <<<'PHP'
            update_option('trp_settings', [
                ...get_option('trp_settings', []),
                'default-language' => 'en_US',
                'translation-languages' => ['en_US', 'de_DE'],
                'publish-languages' => ['en_US', 'de_DE'],
                'url-slugs' => ['en_US' => 'en', 'de_DE' => 'de'],
            ]);
            update_option('trp_machine_translation_settings', [
                'machine-translation' => 'yes',
                'translation-engine' => 'google_translate_v2',
                'google-translate-key' => 'a-key',
                'block-crawlers' => 'no',
                'machine_translation_limit' => 1000000,
                'machine_translation_counter' => 0,
                'machine_translation_counter_date' => date('Y-m-d'),
                'machine_translation_limit_reached' => false,
                'machine_translation_log' => 'no',
                'automatically-translate-slug' => 'no',
            ]);
            $query = TRP_Translate_Press::get_trp_instance()
                ->get_component('query');
            $query->check_original_table();
            $query->check_original_meta_table();
            $query->check_table('en_US', 'de_DE');
            $gettext = $query->get_query_component('gettext_table_creation');
            $gettext->check_gettext_original_table();
            $gettext->check_gettext_original_meta_table();
            $gettext->check_gettext_table('en_US');
            $gettext->check_gettext_table('de_DE');
            PHP;
    }

    /**
     * the stand-in for the service puts `#` for each digit that it gets
     */
    #[Test]
    public function translatesTheWordsAndKeepsTheNumbers(): void
    {
        self::$site->run(<<<'PHP'
            $mug = storePost('Blue mug', '', [
                'price' => '1234.5',
                'status' => 'in stock',
            ]);
            $mugs = storeCategory('Mugs');
            storePost(
                tagOf('post', $mug, 'field=post_title'),
                paragraphs(
                    'Price ' . tagOf(
                        'post',
                        $mug,
                        'meta=price format=currency format_currency=EUR',
                    ) . ' now',
                    'Price ' . tagOf('post', $mug, 'meta=price') . ' now',
                    tagOf('post', $mug, 'meta=status'),
                    tagOf('term', $mugs, 'field=name'),
                    'Price 5 now',
                ),
                name: 'page',
            );
            PHP);

        $texts = self::$site->texts('/de/page/');

        self::assertSame([
            'Blaue Tasse',
            "Preis 1.234,50\u{A0}\u{20AC} jetzt",
            'Preis 1234.5 jetzt',
            'auf Lager',
            'Tassen',
            'Preis # jetzt',
        ], $texts);
    }
}
