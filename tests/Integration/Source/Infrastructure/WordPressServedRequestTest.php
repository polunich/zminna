<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Infrastructure;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Source\Infrastructure\WordPressServedRequest;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

final class WordPressServedRequestTest extends WordPressTestCase
{
    /**
     * WordPress adds slashes to the query as it loads,
     * and PHP reads a key such as `5` as an integer
     * and a key with brackets as an array
     */
    #[Test]
    public function givesTheStringsOfTheQueryUnslashed(): void
    {
        $query = $_GET;
        $_GET = [
            'status' => "it\\'s sold",
            'page' => '2',
            5 => 'five',
            'list' => ['a', 'b'],
        ];

        try {
            $parameters = (new WordPressServedRequest())->queryParameters();
        } finally {
            $_GET = $query;
        }

        self::assertSame(
            ['status' => "it's sold", 'page' => '2'],
            $parameters,
        );
    }
}
