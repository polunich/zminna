<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Shared\Infrastructure;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Shared\Infrastructure\WordPressRuntimeCache;
use Polunich\Zminna\Tests\FileTree;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;
use Polunich\Zminna\Tests\Process;

final class WordPressRuntimeCacheTest extends WordPressTestCase
{
    /**
     * an object cache that keeps what it holds in a store outside the process,
     * which a flush of the memory leaves,
     * but for the groups declared not persistent
     */
    private const OBJECT_CACHE = <<<'PHP'
        <?php

        $GLOBALS['memory'] = [];
        $GLOBALS['store'] = [];
        $GLOBALS['groupsOfProcess'] = [];

        function wp_cache_init(): void {}

        function wp_cache_get(string $key, string $group): mixed
        {
            return $GLOBALS['memory'][$group][$key]
                ?? $GLOBALS['store'][$group][$key]
                ?? false;
        }

        function wp_cache_set(string $key, mixed $value, string $group): bool
        {
            $GLOBALS['memory'][$group][$key] = $value;

            if (!in_array($group, $GLOBALS['groupsOfProcess'], true)) {
                $GLOBALS['store'][$group][$key] = $value;
            }

            return true;
        }

        function wp_cache_flush_runtime(): bool
        {
            $GLOBALS['memory'] = [];

            return true;
        }
        PHP;

    /**
     * the functions that an object cache may lack
     */
    private const FUNCTIONS_OF_GROUPS = <<<'PHP'

        function wp_cache_add_global_groups(string|array $groups): void {}

        function wp_cache_add_non_persistent_groups(string|array $groups): void
        {
            $GLOBALS['groupsOfProcess'] = [
                ...$GLOBALS['groupsOfProcess'],
                ...(array) $groups,
            ];
        }
        PHP;

    /**
     * what the process runs: as much of WordPress
     * as starts the object cache of its content folder
     */
    private const SCRIPT = <<<'PHP'
        <?php

        [, $autoloader, $wordPress, $content] = $argv;
        define('ABSPATH', $wordPress);
        define('WPINC', 'wp-includes');
        define('WP_CONTENT_DIR', $content);
        require $autoloader;

        foreach (['load', 'plugin', 'functions'] as $name) {
            require_once ABSPATH . WPINC . "/{$name}.php";
        }

        wp_start_object_cache();
        $cache = new
            Polunich\Zminna\Shared\Infrastructure\WordPressRuntimeCache();
        $time = $cache->lastFlushTime();
        $isKept = $cache->lastFlushTime() === $time;
        usleep(1);
        wp_cache_flush_runtime();
        echo json_encode([$isKept, $cache->lastFlushTime() === $time]);
        PHP;

    #[Test]
    public function givesOneTimeUntilTheCacheIsFlushed(): void
    {
        $runtimeCache = new WordPressRuntimeCache();
        $time = $runtimeCache->lastFlushTime();
        wp_cache_set('key', 'value', 'zminna-test');
        wp_cache_delete('key', 'zminna-test');

        self::assertSame($time, $runtimeCache->lastFlushTime());
    }

    /**
     * the clock of the time counts microseconds
     *
     * @param \Closure(): mixed $flush
     */
    #[Test]
    #[DataProvider('flushes')]
    public function givesAnotherTimeAfterAFlush(\Closure $flush): void
    {
        $runtimeCache = new WordPressRuntimeCache();
        $time = $runtimeCache->lastFlushTime();
        usleep(1);

        $flush();

        self::assertNotSame($time, $runtimeCache->lastFlushTime());
    }

    /**
     * @return iterable<string, array{\Closure(): mixed}>
     */
    public static function flushes(): iterable
    {
        yield 'of the memory alone' => [wp_cache_flush_runtime(...)];
        yield 'of the whole cache' => [wp_cache_flush(...)];
    }

    #[Test]
    public function givesOneTimeOnEverySiteOfANetwork(): void
    {
        self::skipWithoutNetwork();
        $id = self::factory()->blog->create();
        $runtimeCache = new WordPressRuntimeCache();
        $time = $runtimeCache->lastFlushTime();

        switch_to_blog($id);
        $timeOnTheOtherSite = $runtimeCache->lastFlushTime();
        restore_current_blog();

        self::assertSame($time, $timeOnTheOtherSite);
    }

    /**
     * @return iterable<string, array{string, list<bool>}>
     */
    public static function objectCaches(): iterable
    {
        yield 'with groups of the process' => [
            self::OBJECT_CACHE . self::FUNCTIONS_OF_GROUPS,
            [true, false],
        ];
        yield 'without groups' => [self::OBJECT_CACHE, [true, true]];
    }

    /**
     * @param list<bool> $isKept whether the time stays without a flush,
     *        and whether it stays after a flush of the memory
     */
    #[Test]
    #[DataProvider('objectCaches')]
    public function keepsTheTimeOutOfTheStoreOfAnObjectCache(
        string $objectCache,
        array $isKept,
    ): void {
        $directory = sys_get_temp_dir() . '/zminna-object-cache-'
            . bin2hex(random_bytes(8));
        mkdir($directory);

        try {
            file_put_contents("{$directory}/object-cache.php", $objectCache);
            file_put_contents("{$directory}/script.php", self::SCRIPT);
            $process = Process::run([
                PHP_BINARY,
                "{$directory}/script.php",
                dirname(__DIR__, 4) . '/vendor/autoload.php',
                ABSPATH,
                $directory,
            ]);
        } finally {
            FileTree::remove($directory);
        }

        self::assertSame('', $process->errorOutput);
        self::assertSame(json_encode($isKept), $process->output);
    }
}
