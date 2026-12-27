<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\Registry;

use Polunich\Zminna\Source\Application\Report\Failure;
use Polunich\Zminna\Source\Application\Report\FailureReports;
use Polunich\Zminna\Source\Domain\Description\Description;
use Polunich\Zminna\Source\Domain\Formatting\Formatting;
use Polunich\Zminna\Source\Domain\Lookup\Reason;

/**
 * what the formatters declare, the types and the description of each,
 * asked once per request, and what follows from it:
 * which formatter takes a typed value, and what a formatter does not take
 *
 * @internal
 */
final class FormatterDeclarations
{
    /**
     * the types and the description of each formatter,
     * or false for one that failed to declare them
     *
     * @var \WeakMap<IsolatedFormatter, array{
     *     list<class-string>,
     *     Description,
     * }|false>
     */
    private readonly \WeakMap $declarations;

    public function __construct(
        private readonly FailureReports $failureReports,
    ) {
        $this->declarations = new \WeakMap();
    }

    /**
     * the description of the formatter,
     * or null when it failed to declare its types or its description,
     * which is reported
     */
    public function description(IsolatedFormatter $formatter): ?Description
    {
        return $this->declaration($formatter)[1] ?? null;
    }

    /**
     * the formatter that takes the value by the most specific type,
     * the first in their order between equal or unrelated types,
     * or null when none takes it
     *
     * @param array<array-key, IsolatedFormatter> $formatters
     */
    public function mostSpecific(
        array $formatters,
        object $value,
    ): ?IsolatedFormatter {
        $chosen = null;
        $chosenType = null;

        foreach ($formatters as $formatter) {
            $types = $this->declaration($formatter)[0] ?? [];
            $type = self::matchingType($types, $value);
            $isChosen = $type !== null && (
                $chosenType === null || self::isNarrower($type, $chosenType)
            );

            if ($isChosen) {
                $chosen = $formatter;
                $chosenType = $type;
            }
        }

        return $chosen;
    }

    /**
     * the reason why the formatter does not take the formatting,
     * or null when it does:
     * `FormatterFailed` when it failed to declare itself,
     * `ValueNotFormatted` for a typed value that matches none of its types,
     * and `ArgumentsInvalid` for an argument
     * that its description does not take
     */
    public function refusal(
        IsolatedFormatter $formatter,
        Formatting $formatting,
    ): ?Reason {
        $declaration = $this->declaration($formatter);
        $value = $formatting->value();

        if ($declaration === null) {
            return Reason::FormatterFailed;
        }

        [$types, $description] = $declaration;

        if (is_object($value) && self::matchingType($types, $value) === null) {
            return Reason::ValueNotFormatted;
        }

        foreach ($formatting->arguments() as $name => $argument) {
            $parameter = $description->parameter($name);

            if ($parameter === null || !$parameter->accepts($argument)) {
                return Reason::ArgumentsInvalid;
            }
        }

        return null;
    }

    /**
     * the most specific of the types that the value matches,
     * the first of those of equal or unrelated types,
     * or null when it matches none
     *
     * @param list<class-string> $types
     *
     * @return class-string|null
     */
    private static function matchingType(array $types, object $value): ?string
    {
        $matching = null;

        foreach ($types as $type) {
            if (
                $value instanceof $type
                && ($matching === null || self::isNarrower($type, $matching))
            ) {
                $matching = $type;
            }
        }

        return $matching;
    }

    /**
     * whether the type is a subtype of the other, and not the same
     *
     * @param class-string $type
     * @param class-string $other
     */
    private static function isNarrower(string $type, string $other): bool
    {
        return strcasecmp($type, $other) !== 0
            && is_a($type, $other, true);
    }

    /**
     * the types and the description of the formatter,
     * or null when it failed to declare them, asked once per request
     *
     * @return array{list<class-string>, Description}|null
     */
    private function declaration(IsolatedFormatter $formatter): ?array
    {
        $declaration = $this->declarations[$formatter] ?? null;

        if ($declaration === null) {
            $declaration = $this->declared($formatter);
            $this->declarations[$formatter] = $declaration;
        }

        return $declaration === false ? null : $declaration;
    }

    /**
     * the types and the description that the formatter declares,
     * or false when one of them throws
     * or a type is no class and no interface, which is reported
     *
     * @return array{list<class-string>, Description}|false
     */
    private function declared(IsolatedFormatter $formatter): array|false
    {
        $type = $formatter->type();

        try {
            $types = $formatter->types();
        } catch (\Throwable $error) {
            $this->failureReports->reportThrown(
                $type . '::types',
                Failure::FormatterThrew,
                $error,
            );

            return false;
        }

        try {
            $description = $formatter->description();
        } catch (\Throwable $error) {
            $this->failureReports->reportThrown(
                $type . '::description',
                Failure::FormatterThrew,
                $error,
            );

            return false;
        }

        if (!self::areTypes($types)) {
            $this->failureReports->report(
                $type . '::types',
                Failure::FormatterGaveWrongTypes,
            );

            return false;
        }

        return [array_values($types), $description];
    }

    /**
     * whether each value names a class or an interface
     *
     * @param array<mixed> $values
     *
     * @phpstan-assert-if-true array<class-string> $values
     */
    private static function areTypes(array $values): bool
    {
        foreach ($values as $value) {
            if (
                !is_string($value)
                || (!class_exists($value) && !interface_exists($value))
            ) {
                return false;
            }
        }

        return true;
    }
}
