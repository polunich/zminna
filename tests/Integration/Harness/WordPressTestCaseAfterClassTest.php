<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Harness;

use PHPUnit\Framework\Attributes\DependsExternal;
use PHPUnit\Framework\Attributes\Test;

/**
 * what the base class restores after a class of tests
 * and clears before the next one:
 * the options, the super admins and the meta keys
 * that `WordPressTestCaseTest` changed and committed,
 * and the post that it commits after its cleanup
 */
final class WordPressTestCaseAfterClassTest extends WordPressTestCase
{
    private static bool $seesTheLeftPostBeforeItsObjects = true;

    protected static function createSharedObjects(
        \WP_UnitTest_Factory $factory,
    ): void {
        self::$seesTheLeftPostBeforeItsObjects
            = get_post(WordPressTestCaseTest::LEFT_POST_ID) !== null;
    }

    #[Test]
    #[DependsExternal(
        WordPressTestCaseTest::class,
        'keepsTheOptionsOfTheClassForEveryTest',
    )]
    public function startsWithTheOptionsOfTheInstall(): void
    {
        self::assertNotSame('changed by a class', get_option('blogname'));
        self::assertFalse(get_option('zminna_class_option'));
        self::assertSame(['admin'], get_super_admins());
    }

    #[Test]
    #[DependsExternal(
        WordPressTestCaseTest::class,
        'keepsTheMetaKeysOfTheClass',
    )]
    public function startsWithoutTheMetaKeysOfTheClassBefore(): void
    {
        self::assertFalse(registered_meta_key_exists('post', 'zminna_shared'));
    }

    #[Test]
    #[DependsExternal(
        WordPressTestCaseTest::class,
        'keepsTheSharedObjectsForEveryTest',
    )]
    public function startsWithoutTheDataThatTheClassBeforeLeft(): void
    {
        self::assertFalse(self::$seesTheLeftPostBeforeItsObjects);
        self::assertNull(get_post(WordPressTestCaseTest::LEFT_POST_ID));
    }
}
