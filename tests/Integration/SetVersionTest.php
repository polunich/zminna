<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Tests\FileTree;
use Polunich\Zminna\Tests\Process;

/**
 * `environment/set-version.sh`,
 * run on a copy of the two files that it writes
 */
final class SetVersionTest extends TestCase
{
    private const FILES = ['readme.txt', 'zminna.php'];

    private string $directory = '';

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/zminna-version-'
            . bin2hex(random_bytes(8));

        foreach (self::FILES as $file) {
            FileTree::copy(
                self::root() . '/' . $file,
                $this->directory . '/' . $file,
            );
        }
    }

    protected function tearDown(): void
    {
        FileTree::remove($this->directory);
    }

    #[Test]
    #[TestWith(['12.0.34'])]
    #[TestWith(['12.0.34-alpha.1'])]
    #[TestWith(['12.0.34-beta.0'])]
    #[TestWith(['12.0.34-rc.10'])]
    public function writesTheVersionIntoTheHeaderAndTheStableTag(
        string $version,
    ): void {
        $process = $this->setVersion($version);

        self::assertSame(0, $process->exitCode, $process->errorOutput);
        self::assertSame(
            [
                'readme.txt' => ['stable tag: ' . $version],
                'zminna.php' => [' * version: ' . $version],
            ],
            $this->changedLines(),
        );
    }

    /**
     * WordPress compares the versions of a plugin with `version_compare()`,
     * which orders other pre-releases and build metadata
     * in another way than Semantic Versioning
     */
    #[Test]
    #[TestWith([''])]
    #[TestWith(['12.0'])]
    #[TestWith(['v12.0.34'])]
    #[TestWith(['12.0.034'])]
    #[TestWith(['12.0.34.5'])]
    #[TestWith(['12.0.34-rc'])]
    #[TestWith(['12.0.34-rc.01'])]
    #[TestWith(['12.0.34-preview.1'])]
    #[TestWith(['12.0.34+build'])]
    public function refusesWhatIsNoVersionOfThePlugin(string $version): void
    {
        $process = $this->setVersion($version);

        self::assertSame(1, $process->exitCode);
        self::assertStringContainsString(
            '"' . $version . '"',
            $process->errorOutput,
        );
        self::assertSame(
            ['readme.txt' => [], 'zminna.php' => []],
            $this->changedLines(),
        );
    }

    /**
     * the other file stays as it was,
     * so that the two do not name two versions
     */
    #[Test]
    #[TestWith(['readme.txt', 'zminna.php'])]
    #[TestWith(['zminna.php', 'readme.txt'])]
    public function refusesAFileWithoutItsField(
        string $fileWithoutField,
        string $otherFile,
    ): void {
        file_put_contents(
            $this->directory . '/' . $fileWithoutField,
            "no field\n",
        );

        $process = $this->setVersion('12.0.34');

        self::assertSame(1, $process->exitCode);
        self::assertStringContainsString(
            $fileWithoutField,
            $process->errorOutput,
        );
        self::assertSame([], $this->changedLines()[$otherFile]);
    }

    private function setVersion(string $version): Process
    {
        return Process::run([
            'sh',
            self::root() . '/environment/set-version.sh',
            $this->directory,
            $version,
        ]);
    }

    /**
     * by file, the lines of the copy that differ from those of the checkout
     *
     * @return array<string, list<string>>
     */
    private function changedLines(): array
    {
        $changed = [];

        foreach (self::FILES as $file) {
            $changed[$file] = array_values(array_diff_assoc(
                self::lines($this->directory . '/' . $file),
                self::lines(self::root() . '/' . $file),
            ));
        }

        return $changed;
    }

    /**
     * @return list<string>
     */
    private static function lines(string $path): array
    {
        $lines = file($path, FILE_IGNORE_NEW_LINES);
        self::assertIsArray($lines);

        return $lines;
    }

    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }
}
