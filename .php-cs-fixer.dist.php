<?php

declare(strict_types=1);

use PhpCsFixer\Config;
use PhpCsFixer\Finder;

/*
 * PER Coding Style 3.1: the rule set of PHP CS Fixer for PER 3.0,
 * which also shortens the empty body of a closure as 3.1 asks,
 * and its rules against the braces of a case
 * and the protected constants of an enumeration, which 3.1 forbids.
 * the rules of PHPStan in tools/Style/ check the other additions of 3.1
 * but two: the pipe operator, which PHP 8.3 cannot parse,
 * and the advice to write a closure with an empty body as an arrow function.
 * PER sets no order for the `use` statements of one kind,
 * so the rules put them in alphabetical order and take the unused ones out.
 * the fixtures of the rules of PHPStan break PER on purpose
 */
return (new Config())
    ->setRules([
        '@PER-CS3x0' => true,
        'no_unneeded_braces' => true,
        'no_unused_imports' => true,
        'ordered_imports' => [
            'imports_order' => ['class', 'function', 'const'],
            'sort_algorithm' => 'alpha',
        ],
        'protected_to_private' => true,
    ])
    ->setFinder(
        Finder::create()
            ->in([
                __DIR__ . '/environment',
                __DIR__ . '/source',
                __DIR__ . '/tests',
                __DIR__ . '/tools',
            ])
            ->notPath('#^Tools/[^/]+/data/#')
            ->append([
                __FILE__,
                __DIR__ . '/functions.php',
                __DIR__ . '/zminna.php',
            ]),
    );
