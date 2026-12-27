<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\Layout;

use PHPStan\Rules\IdentifierRuleError;
use Polunich\Zminna\Tools\Names\Check\Check;
use Polunich\Zminna\Tools\SourceDirectory;

/**
 * of what the package holds, the code of an area in `source/` names
 * only what lies in its own area and in the areas that its area may name:
 * by its `use` statements, by the names in its code
 * and by the classes and the constants that its docblocks name.
 * with no dependency configured, the check lists every name
 * that crosses an area, which measures the layout
 * before and after a change
 */
final readonly class AreaCheck implements Check
{
    public function __construct(
        private SourceDirectory $sourceDirectory,
        private Areas $areas,
    ) {}

    public function covers(string $file): bool
    {
        return $this->sourceDirectory->holds($file);
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function errorsOf(string $file, array $references): array
    {
        $errors = [];

        foreach ($references as $reference) {
            $area = $this->areas->areaOf($reference->namespace);

            if ($area === null || !$this->areas->holds($reference->name)) {
                continue;
            }

            $other = $this->areas->areaOfName($reference->name);

            if ($other === null) {
                $errors[] = AreaError::atLine(
                    sprintf(
                        '%s names %s, which lies in no area: neither at the root nor in a layer of a module that phpstan.dist.neon lists.',
                        $this->areas->label($area),
                        $reference->name,
                    ),
                    $reference->line,
                );
            } elseif (!$this->areas->allows($area, $other)) {
                $errors[] = AreaError::atLine(
                    sprintf(
                        '%s names %s, which lies %s; %s may name %s.',
                        $this->areas->label($area),
                        $reference->name,
                        $this->areas->place($other),
                        $this->areas->label($area),
                        $this->areas->allowedAreasOf($area),
                    ),
                    $reference->line,
                );
            }
        }

        return array_values(array_unique($errors, SORT_REGULAR));
    }
}
