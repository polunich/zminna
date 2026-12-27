<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\Layout;

use PHPStan\Rules\RuleErrorBuilder;
use Polunich\Zminna\Tools\Names\Check\Check;
use Polunich\Zminna\Tools\Requirements\PackageCode;

/**
 * a name that the package reserves for one class
 * stands in the file of that class alone,
 * so that no other code reaches what it names past the class
 */
final readonly class ReservedNameCheck implements Check
{
    /**
     * the absolute paths of the files that hold the names,
     * by each name in lower case:
     * PHP compares the names of functions and classes without case
     *
     * @var array<string, string>
     */
    private array $filesByName;

    /**
     * @param array<string, list<string>> $reservedNames
     *        by the absolute path of the file that holds the class,
     *        the names that it alone may name
     */
    public function __construct(
        private PackageCode $packageCode,
        array $reservedNames,
    ) {
        $filesByName = [];

        foreach ($reservedNames as $file => $names) {
            foreach ($names as $name) {
                $filesByName[strtolower($name)] = $file;
            }
        }

        $this->filesByName = $filesByName;
    }

    public function covers(string $file): bool
    {
        return $this->packageCode->holds($file);
    }

    public function errorsOf(string $file, array $references): array
    {
        $errors = [];

        foreach ($references as $reference) {
            $holder = $this->filesByName[strtolower($reference->name)] ?? $file;

            if ($holder === $file) {
                continue;
            }

            $errors[] = RuleErrorBuilder::message(sprintf(
                'the code names the %s %s, which %s alone may name.',
                $reference->kind->value,
                $reference->name,
                basename($holder, '.php'),
            ))
                ->identifier('zminna.layout.reservedName')
                ->line($reference->line)
                ->build();
        }

        return array_values(array_unique($errors, SORT_REGULAR));
    }
}
