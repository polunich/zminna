<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Requirements\Data;

use PHPUnit\Framework\Assert;

const DECLARED = 1;

final class Declarations
{
    /**
     * @return list<mixed>
     */
    public function names(): array
    {
        return [
            new Declared(),
            declared(),
            DECLARED,
            new \WP_Fixture(),
            \wp_fixture(),
            WP_FIXTURE,
            strlen(''),
            new \ArrayObject(),
            PHP_EOL,
            DATE_ATOM,
            DATE_ISO8601_EXPANDED,
            DAY_IN_SECONDS,
            Assert::class,
            \Polunich\Zminna\Tests\Tools\Requirements\StubsTest::class,
            new \Acme_Plugin(),
            acme_function(),
            ACME_CONSTANT,
            acme_function() + acme_function(),
            acme_unknown(),
            \Acme_Unknown::class,
            ACME_UNKNOWN,
            \Acme_Evaluated::class,
            \zminna_package(),
            new \Acme\Library\Client(),
            new \Acme\Tool\Helper(),
        ];
    }

    /**
     * @param ACME_CONSTANT|DECLARED|PHP_INT_SIZE $limit
     * @return \PHPUnit\Framework\TestCase|\WP_Fixture|Declared
     */
    public function documented(int $limit): object
    {
        return new Declared();
    }
}

final class Declared {}

function declared(): int
{
    return 1;
}
