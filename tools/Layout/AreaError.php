<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\Layout;

use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * the error of code that breaks the areas of `source/`,
 * under one identifier, whichever rule finds it
 */
final class AreaError
{
    public static function atLine(
        string $message,
        int $line,
    ): IdentifierRuleError {
        return RuleErrorBuilder::message($message)
            ->identifier('zminna.layout.area')
            ->line($line)
            ->build();
    }
}
