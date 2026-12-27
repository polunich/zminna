<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\Names\Check;

use PHPStan\Rules\IdentifierRuleError;
use Polunich\Zminna\Tools\Names\Reference;

/**
 * a check of the names that the files it covers use,
 * in their code and in their docblocks
 */
interface Check
{
    /**
     * whether the check reads the names of the file
     */
    public function covers(string $file): bool;

    /**
     * @param string $file a file that the check covers
     * @param list<Reference> $references the names of the code of the file,
     *        or of a docblock in it
     *
     * @return list<IdentifierRuleError>
     */
    public function errorsOf(string $file, array $references): array;
}
