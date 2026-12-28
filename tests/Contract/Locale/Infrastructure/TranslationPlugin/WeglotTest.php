<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Contract\Locale\Infrastructure\TranslationPlugin;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Tests\Contract\Server;
use Polunich\Zminna\Tests\Contract\SiteTestCase;

final class WeglotTest extends SiteTestCase
{
    private static Server $service;

    public static function setUpBeforeClass(): void
    {
        self::$service = Server::start(
            dirname(__DIR__, 3) . '/Harness/weglot-service.php',
        );
        parent::setUpBeforeClass();
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        self::$service->stop();
    }

    protected static function plugin(): string
    {
        return 'weglot';
    }

    /**
     * the locales come with the settings of the project,
     * which the key names to the service
     */
    protected static function localeSetup(): string
    {
        $port = self::$service->port;

        return <<<PHP
            update_option('weglot_service_port', '{$port}');
            update_option('weglot-translate-api_key_private', 'a-key');
            update_option(
                'weglot-translate-api_base_url',
                'http://weglot-service.com',
            );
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
