<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\Requirements;

/**
 * the PHP of the plugin itself, which runs on a site:
 * `source/`, `functions.php` and `zminna.php`.
 * the analysis reads the tests and the tools as well, which no site runs
 */
final readonly class PackageCode
{
    /**
     * @var list<string>
     */
    private array $directories;

    /**
     * @param list<string> $directories the absolute paths of the directories
     * @param list<string> $files the absolute paths of the files
     */
    public function __construct(array $directories, private array $files)
    {
        $this->directories = array_map(
            static fn(string $path): string => rtrim($path, '/') . '/',
            $directories,
        );
    }

    public function holds(?string $file): bool
    {
        if ($file === null) {
            return false;
        }

        if (in_array($file, $this->files, true)) {
            return true;
        }

        foreach ($this->directories as $directory) {
            if (str_starts_with($file, $directory)) {
                return true;
            }
        }

        return false;
    }
}
