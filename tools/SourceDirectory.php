<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools;

/**
 * the directory of the code that the rules of the layout
 * and of the public API check: `source/`.
 * the analysis also reads the tests and the tools, which these rules skip
 */
final readonly class SourceDirectory
{
    private string $path;

    /**
     * @param string $path the absolute path of the directory
     */
    public function __construct(string $path)
    {
        $this->path = rtrim($path, '/') . '/';
    }

    /**
     * @phpstan-assert-if-true =string $file
     */
    public function holds(?string $file): bool
    {
        return $file !== null && str_starts_with($file, $this->path);
    }
}
