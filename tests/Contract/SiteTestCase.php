<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Contract;

use PHPUnit\Framework\TestCase;

/**
 * a test of the integration with a real translation plugin:
 * it fails where a new version of the plugin
 * no longer does what the integration expects
 */
abstract class SiteTestCase extends TestCase
{
    protected static Site $site;

    /**
     * the name of the plugin in the plugin directory of WordPress.org
     */
    abstract protected static function plugin(): string;

    /**
     * the body of a function that sets the plugin up
     * for a site in english, translated into german
     */
    abstract protected static function localeSetup(): string;

    public static function setUpBeforeClass(): void
    {
        self::$site = Site::create(static::plugin());
        self::$site->run(static::localeSetup());
    }

    public static function tearDownAfterClass(): void
    {
        self::$site->remove();
    }

    protected function assertPostConditions(): void
    {
        self::assertSame([], self::$site->messages());
    }
}
