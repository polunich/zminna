<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\Names;

use PhpParser\Node\Name\FullyQualified;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ConstantReflection;
use PHPStan\Reflection\FunctionReflection;
use PHPStan\Reflection\ReflectionProvider;

/**
 * the declarations that PHPStan resolves names to
 */
final readonly class Declarations
{
    public function __construct(
        private ReflectionProvider $reflectionProvider,
    ) {}

    /**
     * whether PHPStan resolves the name
     */
    public function hold(NameKind $kind, string $name): bool
    {
        return $this->declaration($kind, $name) !== null;
    }

    /**
     * whether PHP declares the name
     */
    public function isDeclaredByPhp(NameKind $kind, string $name): bool
    {
        $declaration = $this->declaration($kind, $name);

        return $declaration !== null && self::isOfPhp($declaration);
    }

    /**
     * the file that declares the name, or null when no file does,
     * as for a name that PHPStan knows only from the process that runs it
     * and for one that it does not resolve (`hold()`)
     */
    public function file(NameKind $kind, string $name): ?string
    {
        return $this->declaration($kind, $name)?->getFileName();
    }

    private function declaration(
        NameKind $kind,
        string $name,
    ): ClassReflection|FunctionReflection|ConstantReflection|null {
        $provider = $this->reflectionProvider;
        $node = new FullyQualified($name);

        return match ($kind) {
            NameKind::ClassLike => $provider->hasClass($name)
                ? $provider->getClass($name)
                : null,
            NameKind::Function => $provider->hasFunction($node, null)
                ? $provider->getFunction($node, null)
                : null,
            NameKind::Constant => $provider->hasConstant($node, null)
                ? $provider->getConstant($node, null)
                : null,
        };
    }

    private static function isOfPhp(
        ClassReflection|FunctionReflection|ConstantReflection $declaration,
    ): bool {
        return $declaration instanceof ConstantReflection
            ? $declaration->isBuiltin()->yes()
            : $declaration->isBuiltin();
    }
}
