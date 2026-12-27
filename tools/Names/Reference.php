<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\Names;

/**
 * a name that the code of a file or a docblock in it uses,
 * as PHP resolves it, with what it names,
 * the namespace of the code that uses it and the line it stands on,
 * which for a name in a docblock is the first line of the docblock
 */
final readonly class Reference
{
    public function __construct(
        public NameKind $kind,
        public string $name,
        public string $namespace,
        public int $line,
    ) {}
}
