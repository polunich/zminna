<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\Names\Check;

use PhpParser\Comment\Doc;
use PHPStan\Analyser\Scope;
use PHPStan\Node\FileNode;
use PHPStan\Rules\IdentifierRuleError;
use Polunich\Zminna\Tools\Names\Reader\Reader;
use Polunich\Zminna\Tools\Names\Reference;

/**
 * the checks of names,
 * each run over the code and the docblocks of the files that it covers
 */
final readonly class Checks
{
    /**
     * @param list<Check> $checks
     */
    public function __construct(
        private Reader $reader,
        private array $checks,
    ) {}

    public function covers(string $file): bool
    {
        return $this->checksOf($file) !== [];
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function errorsInCode(FileNode $file, Scope $scope): array
    {
        return $this->errorsOf(
            $scope->getFile(),
            $this->reader->referencesInCode($file),
        );
    }

    /**
     * the errors of a docblock,
     * read in the scope of the node that it stands on;
     * none for a node without one
     *
     * @return list<IdentifierRuleError>
     */
    public function errorsInDocblock(?Doc $docComment, Scope $scope): array
    {
        if ($docComment === null) {
            return [];
        }

        return $this->errorsOf(
            $scope->getFile(),
            $this->reader->referencesInDocblock($docComment, $scope),
        );
    }

    /**
     * @return list<Check>
     */
    private function checksOf(string $file): array
    {
        return array_values(array_filter(
            $this->checks,
            static fn(Check $check): bool => $check->covers($file),
        ));
    }

    /**
     * @param list<Reference> $references
     *
     * @return list<IdentifierRuleError>
     */
    private function errorsOf(string $file, array $references): array
    {
        $errors = [];

        foreach ($this->checksOf($file) as $check) {
            array_push($errors, ...$check->errorsOf($file, $references));
        }

        return $errors;
    }
}
