<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\Requirements;

/**
 * the packages that Composer installed, those of development included.
 * `vendor/composer/installed.json` lists each with its version
 * and the path that it is installed at,
 * and apart from them the names of the packages of development
 */
final readonly class InstalledPackages
{
    /**
     * @var array<mixed>
     */
    private array $packages;

    /**
     * @var array<mixed>
     */
    private array $developmentNames;

    /**
     * @param string $installedFile the absolute path of `installed.json`
     *
     * @throws \RuntimeException when the file cannot be read
     *         as Composer writes it
     */
    public function __construct(private string $installedFile)
    {
        $installed = is_file($installedFile)
            ? json_decode((string) file_get_contents($installedFile), true)
            : null;

        if (
            !is_array($installed)
            || !is_array($installed['packages'] ?? null)
            || !is_array($installed['dev-package-names'] ?? null)
        ) {
            throw new \RuntimeException(sprintf(
                'the file %s is missing or does not list packages as Composer writes them; run composer install.',
                $installedFile,
            ));
        }

        $this->packages = $installed['packages'];
        $this->developmentNames = $installed['dev-package-names'];
    }

    /**
     * the version of the package, without the `v` that its tag may start with
     *
     * @throws \RuntimeException when no package of the name is installed
     */
    public function version(string $name): string
    {
        foreach ($this->packages as $package) {
            if (
                is_array($package)
                && ($package['name'] ?? null) === $name
                && is_string($package['version'] ?? null)
            ) {
                return ltrim($package['version'], 'v');
            }
        }

        throw new \RuntimeException(sprintf(
            'the file %s lists no version of the package %s, which Composer must install.',
            $this->installedFile,
            $name,
        ));
    }

    /**
     * the directory of each package that is not one of development,
     * with a `/` at its end, by the path that Composer writes,
     * through `vendor/composer`
     *
     * @return list<string>
     */
    public function runtimeDirectories(): array
    {
        $directories = [];

        foreach ($this->packages as $package) {
            if (
                !is_array($package)
                || !is_string($package['install-path'] ?? null)
                || in_array(
                    $package['name'] ?? null,
                    $this->developmentNames,
                    true,
                )
            ) {
                continue;
            }

            $directories[] = dirname($this->installedFile) . '/'
                . $package['install-path'] . '/';
        }

        return $directories;
    }
}
