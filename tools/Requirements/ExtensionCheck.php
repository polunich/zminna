<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\Requirements;

use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\RuleErrorBuilder;
use Polunich\Zminna\Tools\Names\Check\Check;
use Polunich\Zminna\Tools\Names\Declarations;
use Polunich\Zminna\Tools\Names\NameKind;
use Polunich\Zminna\Tools\Names\Reference;

/**
 * the code of the package names, in its code and in its docblocks,
 * only the functions, classes and constants of PHP
 * that its core extensions declare:
 * a build of PHP may leave out every other extension.
 * a name is one of PHP when PHPStan knows it as built in,
 * and its extension is the one that the stubs of PhpStorm give it.
 * a name of PHP that the stubs do not declare is refused as well.
 *
 * a file may name another extension where it is given that extension:
 * its code reaches the names only after it finds the extension loaded,
 * which the check does not read
 */
final readonly class ExtensionCheck implements Check
{
    /**
     * the constants of the language, which no extension declares
     */
    private const LANGUAGE_CONSTANTS = ['true', 'false', 'null'];

    /**
     * @param array<string, list<string>> $extensionFiles by an extension
     *        that a build of PHP may leave out,
     *        the absolute paths of the files that may name it
     */
    public function __construct(
        private PackageCode $packageCode,
        private Declarations $declarations,
        private Stubs $stubs,
        private array $extensionFiles,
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
            if (!$this->isOfAnExtension($reference)) {
                continue;
            }

            $extension = $this->extensionOf($reference);

            if ($extension !== null && $this->mayName($file, $extension)) {
                continue;
            }

            $errors[] = RuleErrorBuilder::message(
                self::message($reference, $extension),
            )
                ->identifier('zminna.requirements.extension')
                ->line($reference->line)
                ->build();
        }

        return array_values(array_unique($errors, SORT_REGULAR));
    }

    /**
     * @param string|null $extension null for an unknown one
     */
    private static function message(
        Reference $reference,
        ?string $extension,
    ): string {
        if ($extension === null) {
            return sprintf(
                'the code names the %s %s of PHP, which the stubs of PhpStorm do not declare, so the extension that declares it is unknown; name one that the stubs declare.',
                $reference->kind->value,
                $reference->name,
            );
        }

        return sprintf(
            'the code names the %s %s of the extension %s, which a build of PHP may leave out; only a file that extensionFiles in phpstan.dist.neon lists for it may name it.',
            $reference->kind->value,
            $reference->name,
            $extension,
        );
    }

    /**
     * whether an extension of PHP declares the name:
     * PHP does, and it is no constant of the language
     */
    private function isOfAnExtension(Reference $reference): bool
    {
        $kind = $reference->kind;
        $name = $reference->name;

        if (
            $kind === NameKind::Constant
            && in_array(strtolower($name), self::LANGUAGE_CONSTANTS, true)
        ) {
            return false;
        }

        return $this->declarations->isDeclaredByPhp($kind, $name);
    }

    /**
     * whether the file may name what the extension declares
     */
    private function mayName(string $file, string $extension): bool
    {
        return CoreExtensions::holds($extension)
            || in_array($file, $this->extensionFiles[$extension] ?? [], true);
    }

    /**
     * the extension that declares the name of PHP,
     * or null when the stubs do not declare it
     */
    private function extensionOf(Reference $reference): ?string
    {
        $name = $reference->name;

        return match ($reference->kind) {
            NameKind::ClassLike => $this->stubs->classExtension($name),
            NameKind::Function => $this->stubs->functionExtension($name),
            NameKind::Constant => $this->stubs->constantExtension($name),
        };
    }
}
