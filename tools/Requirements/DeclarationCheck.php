<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\Requirements;

use PHPStan\Php\PhpVersion;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\RuleErrorBuilder;
use Polunich\Zminna\Tools\Names\Check\Check;
use Polunich\Zminna\Tools\Names\Declarations;
use Polunich\Zminna\Tools\Names\Reference;

/**
 * the code of the package names no function, class or constant
 * that a site lacks, in its code or in its docblocks:
 * a name that PHPStan resolves and that PHP does not declare
 * is one of the stubs of WordPress, of the code of the package
 * or of a package that it ships.
 * the stubs are those of the lowest version of WordPress
 * that the plugin supports.
 *
 * PHPStan resolves names from the packages of development
 * and from the files that it scans for the tests as well,
 * which no site holds.
 * a name without a file is one that PHPStan knows only
 * from the process that runs it:
 * a name of code that the process evaluates,
 * or a constant of a version of PHP after the one of `phpVersion`,
 * which PHPStan takes from the PHP of the process
 * once its stubs leave it out.
 * the stubs of WordPress hold its functions, classes and interfaces,
 * and no global constant of WordPress, which is refused as well.
 * a name of PHP is left to `ExtensionCheck`,
 * and a name that PHPStan does not resolve to PHPStan itself
 */
final readonly class DeclarationCheck implements Check
{
    /**
     * @param list<string> $wordPressFiles the absolute paths
     *        of the stubs of WordPress
     * @param string $wordPressVersion the version of WordPress of the stubs
     */
    public function __construct(
        private PackageCode $packageCode,
        private RuntimePackages $runtimePackages,
        private Declarations $declarations,
        private PhpVersion $phpVersion,
        private array $wordPressFiles,
        private string $wordPressVersion,
    ) {}

    public function covers(string $file): bool
    {
        return $this->packageCode->holds($file);
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function errorsOf(string $file, array $references): array
    {
        $errors = [];

        foreach ($references as $reference) {
            $kind = $reference->kind;
            $name = $reference->name;

            if (
                !$this->declarations->hold($kind, $name)
                || $this->declarations->isDeclaredByPhp($kind, $name)
            ) {
                continue;
            }

            $declaringFile = $this->declarations->file($kind, $name);

            if ($declaringFile !== null && $this->isOnASite($declaringFile)) {
                continue;
            }

            $errors[] = RuleErrorBuilder::message(
                $this->message($reference, $declaringFile),
            )
                ->identifier('zminna.requirements.declaration')
                ->line($reference->line)
                ->build();
        }

        return array_values(array_unique($errors, SORT_REGULAR));
    }

    /**
     * whether a site of the plugin holds what the file declares
     */
    private function isOnASite(string $file): bool
    {
        return in_array($file, $this->wordPressFiles, true)
            || $this->packageCode->holds($file)
            || $this->runtimePackages->holds($file);
    }

    /**
     * the error for a name that the file declares, or no file, for null
     */
    private function message(Reference $reference, ?string $file): string
    {
        if ($file === null) {
            return sprintf(
                'the code names the %s %s, which PHPStan knows only from the process that runs it, not from PHP %s, WordPress %s, zminna or a package that it ships.',
                $reference->kind->value,
                $reference->name,
                $this->phpVersion->getVersionString(),
                $this->wordPressVersion,
            );
        }

        return sprintf(
            'the code names the %s %s, which neither PHP, the stubs of WordPress %s, zminna nor a package that it ships declares.',
            $reference->kind->value,
            $reference->name,
            $this->wordPressVersion,
        );
    }
}
