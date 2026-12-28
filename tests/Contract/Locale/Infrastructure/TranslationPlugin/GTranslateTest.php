<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Contract\Locale\Infrastructure\TranslationPlugin;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Tests\Contract\SiteTestCase;

final class GTranslateTest extends SiteTestCase
{
    protected static function plugin(): string
    {
        return 'gtranslate';
    }

    /**
     * the locales lie with the server of GTranslate,
     * which names the one of the request in a header
     */
    protected static function localeSetup(): string
    {
        return '';
    }

    /**
     * the server of GTranslate translates the words afterwards
     */
    #[Test]
    public function showsTheNumbersInTheLocaleThatTheServerAsksFor(): void
    {
        self::$site->run(<<<'PHP'
            $mug = storePost('Blue mug', '', ['price' => '1234.5']);
            storePost(
                tagOf('post', $mug, 'field=post_title'),
                paragraphs(
                    tagOf(
                        'post',
                        $mug,
                        'meta=price format=currency format_currency=EUR',
                    ),
                ),
                name: 'page',
            );
            PHP);

        $texts = self::$site->texts('/page/', ['X-GT-Lang' => 'de']);

        self::assertSame(['Blue mug', "1.234,50\u{A0}\u{20AC}"], $texts);
    }
}
