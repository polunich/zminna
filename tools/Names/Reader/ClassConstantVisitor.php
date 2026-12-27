<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\Names\Reader;

use PHPStan\PhpDocParser\Ast\AbstractNodeVisitor;
use PHPStan\PhpDocParser\Ast\ConstExpr\ConstFetchNode;
use PHPStan\PhpDocParser\Ast\Node;

/**
 * collects the classes of the class constants that a docblock names,
 * as it writes them
 */
final class ClassConstantVisitor extends AbstractNodeVisitor
{
    /**
     * @var list<string>
     */
    private array $classNames = [];

    public function enterNode(Node $node): null
    {
        if ($node instanceof ConstFetchNode && $node->className !== '') {
            $this->classNames[] = $node->className;
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public function classNames(): array
    {
        return array_values(array_unique($this->classNames));
    }
}
