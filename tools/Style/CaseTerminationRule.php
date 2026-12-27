<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\Style;

use PhpParser\Node;
use PhpParser\Node\Expr\Exit_;
use PhpParser\Node\Expr\Throw_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Switch_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\NeverType;

/**
 * the last case of a `switch` that holds statements
 * ends with a terminating statement,
 * as every other case that holds statements does
 * (PER Coding Style 3.1, section 5.2).
 * the other cases are left to `no_break_comment` of PHP CS Fixer,
 * which marks a case that falls through.
 *
 * a case terminates as `no_break_comment` reads it:
 * a statement of the case itself
 * is `break`, `continue`, `return`, `goto`, `exit` or `throw`.
 * so that no `break` is asked where PHPStan reports it unreachable,
 * the case also terminates when its last statement is
 * a block that terminates,
 * an `if` with an `else` or a `try` whose branches all terminate,
 * a `try` whose `finally` terminates,
 * or an expression of the type `never`
 *
 * @implements Rule<Switch_>
 */
final readonly class CaseTerminationRule implements Rule
{
    public function getNodeType(): string
    {
        return Switch_::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $cases = $node->cases;
        $last = end($cases);

        if ($last === false || self::terminates($last->stmts, $scope, true)) {
            return [];
        }

        return [
            RuleErrorBuilder::message(
                'the last case of a switch must end with break, return or another statement that leaves it (PER Coding Style 5.2).',
            )
                ->line($last->getStartLine())
                ->identifier('zminna.style.caseTermination')
                ->build(),
        ];
    }

    /**
     * @param array<Stmt> $statements
     */
    private static function terminates(
        array $statements,
        Scope $scope,
        bool $isEmptyTerminating,
    ): bool {
        $statements = array_values(array_filter(
            $statements,
            static fn(Stmt $statement): bool => !$statement instanceof Stmt\Nop,
        ));

        if ($statements === []) {
            return $isEmptyTerminating;
        }

        foreach ($statements as $statement) {
            if (self::leavesCase($statement)) {
                return true;
            }
        }

        return self::endsEveryBranch(end($statements), $scope);
    }

    private static function leavesCase(Stmt $statement): bool
    {
        return $statement instanceof Stmt\Break_
            || $statement instanceof Stmt\Continue_
            || $statement instanceof Stmt\Return_
            || $statement instanceof Stmt\Goto_
            || (
                $statement instanceof Stmt\Expression
                && (
                    $statement->expr instanceof Exit_
                    || $statement->expr instanceof Throw_
                )
            );
    }

    private static function endsEveryBranch(Stmt $statement, Scope $scope): bool
    {
        if ($statement instanceof Stmt\Block) {
            return self::terminates($statement->stmts, $scope, false);
        }

        if ($statement instanceof Stmt\If_) {
            return $statement->else !== null && self::terminatesAll([
                $statement->stmts,
                ...array_map(
                    static fn(Stmt\ElseIf_ $branch): array => $branch->stmts,
                    $statement->elseifs,
                ),
                $statement->else->stmts,
            ], $scope);
        }

        if ($statement instanceof Stmt\TryCatch) {
            if (
                $statement->finally !== null
                && self::terminates($statement->finally->stmts, $scope, false)
            ) {
                return true;
            }

            return self::terminatesAll([
                $statement->stmts,
                ...array_map(
                    static fn(Stmt\Catch_ $branch): array => $branch->stmts,
                    $statement->catches,
                ),
            ], $scope);
        }

        if ($statement instanceof Stmt\Expression) {
            $type = $scope->getType($statement->expr);

            return $type instanceof NeverType && $type->isExplicit();
        }

        return false;
    }

    /**
     * @param array<array<Stmt>> $branches
     */
    private static function terminatesAll(array $branches, Scope $scope): bool
    {
        foreach ($branches as $statements) {
            if (!self::terminates($statements, $scope, false)) {
                return false;
            }
        }

        return true;
    }
}
