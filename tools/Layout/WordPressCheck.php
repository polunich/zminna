<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\Layout;

use PHPStan\Rules\RuleErrorBuilder;
use Polunich\Zminna\Tools\Names\Check\Check;
use Polunich\Zminna\Tools\Names\Declarations;
use Polunich\Zminna\Tools\SourceDirectory;

/**
 * the code of the layers of `source/` that work with no data of WordPress
 * names only what PHP declares, what the package holds
 * and what the layer is given:
 * no other function, class or constant of WordPress, nor of a plugin.
 * a name that the analysis does not know is no name of PHP
 */
final readonly class WordPressCheck implements Check
{
    /**
     * @param array<string, list<string>> $foreignNames by layer,
     *        what its code may name
     *        of what neither PHP nor the package declares:
     *        a name, or a namespace with the `\` at its end;
     *        a layer that is missing here may name everything
     */
    public function __construct(
        private SourceDirectory $sourceDirectory,
        private Areas $areas,
        private Declarations $declarations,
        private array $foreignNames,
    ) {}

    public function covers(string $file): bool
    {
        return $this->sourceDirectory->holds($file);
    }

    public function errorsOf(string $file, array $references): array
    {
        $errors = [];

        foreach ($references as $reference) {
            $area = $this->areas->areaOf($reference->namespace);

            if ($area === null) {
                continue;
            }

            $layer = $this->areas->layerOf($area) ?? '';
            $foreignNames = $this->foreignNames[$layer] ?? null;

            if (
                $foreignNames === null
                || self::includes($foreignNames, $reference->name)
                || $this->areas->holds($reference->name)
                || $this->declarations
                    ->isDeclaredByPhp($reference->kind, $reference->name)
            ) {
                continue;
            }

            $errors[] = RuleErrorBuilder::message(sprintf(
                '%s names the %s %s, which PHP does not declare. of such names, the code of %s may hold %s.',
                $this->areas->label($area),
                $reference->kind->value,
                $reference->name,
                $this->areas->label($area),
                $foreignNames === []
                    ? 'none'
                    : 'only ' . implode(', ', $foreignNames),
            ))
                ->identifier('zminna.layout.wordPress')
                ->line($reference->line)
                ->build();
        }

        return array_values(array_unique($errors, SORT_REGULAR));
    }

    /**
     * whether the name is one of the foreign names
     * or in a namespace of them
     *
     * @param list<string> $foreignNames
     */
    private static function includes(
        array $foreignNames,
        string $name,
    ): bool {
        foreach ($foreignNames as $foreignName) {
            if (
                $name === $foreignName
                || (str_ends_with($foreignName, '\\')
                    && str_starts_with($name, $foreignName))
            ) {
                return true;
            }
        }

        return false;
    }
}
