<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\Requirements;

use JetBrains\PHPStormStub\PhpStormStubsMap;

/**
 * the stubs of PhpStorm, from which PHPStan reads the declarations of PHP,
 * as the package `jetbrains/phpstorm-stubs` installs them:
 * the PHAR of PHPStan carries the same stubs under a prefixed namespace,
 * which code outside PHPStan cannot name.
 * the extension of a declaration is the directory of its file,
 * as `dom` of `dom/dom_c.php` for `DOMDocument`
 */
final readonly class Stubs
{
    /**
     * the file that declares each class, by its name in lower case:
     * PHP compares the names of classes without case
     *
     * @var array<string, string>
     */
    private array $classFiles;

    /**
     * the file that declares each function,
     * by its name in lower case, as for classes
     *
     * @var array<string, string>
     */
    private array $functionFiles;

    public function __construct()
    {
        $this->classFiles = array_change_key_case(PhpStormStubsMap::CLASSES);
        $this->functionFiles = array_change_key_case(
            PhpStormStubsMap::FUNCTIONS,
        );
    }

    /**
     * the extension that declares the class,
     * or null when the stubs do not declare it
     */
    public function classExtension(string $name): ?string
    {
        return self::extensionOf($this->classFiles[strtolower($name)] ?? null);
    }

    /**
     * the extension that declares the function,
     * or null when the stubs do not declare it
     */
    public function functionExtension(string $name): ?string
    {
        return self::extensionOf(
            $this->functionFiles[strtolower($name)] ?? null,
        );
    }

    /**
     * the extension that declares the constant,
     * or null when the stubs do not declare it.
     * PHP compares the names of constants with their case
     */
    public function constantExtension(string $name): ?string
    {
        return self::extensionOf(PhpStormStubsMap::CONSTANTS[$name] ?? null);
    }

    /**
     * the extension of a file of the stubs,
     * the directory that holds it, or null for no file
     */
    private static function extensionOf(?string $file): ?string
    {
        return $file === null ? null : explode('/', $file)[0];
    }
}
