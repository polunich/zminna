<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Names\Check;

use PHPStan\Rules\RuleErrorBuilder;
use Polunich\Zminna\Tools\Names\Check\Check;

/**
 * a check that shows a test the names that it is given:
 * it covers the files of a directory and reports each name as an error,
 * with the label of the spy, the kind of the name,
 * the namespace of the code that uses it, and its line
 */
final readonly class CheckSpy implements Check
{
    private string $directory;

    /**
     * @param string $directory the absolute path of the directory
     */
    public function __construct(private string $label, string $directory)
    {
        $this->directory = rtrim($directory, '/') . '/';
    }

    public function covers(string $file): bool
    {
        return str_starts_with($file, $this->directory);
    }

    public function errorsOf(string $file, array $references): array
    {
        $errors = [];

        foreach ($references as $reference) {
            $errors[] = RuleErrorBuilder::message(sprintf(
                '%s: %s %s in %s',
                $this->label,
                $reference->kind->value,
                $reference->name,
                $reference->namespace === ''
                    ? 'the global namespace'
                    : $reference->namespace,
            ))
                ->identifier('checkSpy.name')
                ->line($reference->line)
                ->build();
        }

        return $errors;
    }
}
