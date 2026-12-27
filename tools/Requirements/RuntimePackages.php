<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\Requirements;

/**
 * the packages that a site holds beside the code of the plugin:
 * those that Composer installs without the packages of development,
 * which the package of the plugin ships
 */
final readonly class RuntimePackages
{
    /**
     * @var list<string>
     */
    private array $directories;

    public function __construct(InstalledPackages $installedPackages)
    {
        $this->directories = array_map(
            self::normalized(...),
            $installedPackages->runtimeDirectories(),
        );
    }

    /**
     * whether the file lies inside a package that a site holds.
     * the analysis names a file of a package by the path
     * that the autoloader of Composer loads it from,
     * through `vendor/composer/..`
     */
    public function holds(?string $file): bool
    {
        if ($file === null) {
            return false;
        }

        foreach ($this->directories as $directory) {
            if (str_starts_with(self::normalized($file), $directory)) {
                return true;
            }
        }

        return false;
    }

    /**
     * the path without the segments `.` and `..`
     * that Composer writes into the paths of the packages,
     * relative to `vendor/composer`
     */
    private static function normalized(string $path): string
    {
        $segments = [];

        foreach (explode('/', $path) as $segment) {
            if ($segment === '..') {
                array_pop($segments);
            } elseif ($segment !== '.') {
                $segments[] = $segment;
            }
        }

        return implode('/', $segments);
    }
}
