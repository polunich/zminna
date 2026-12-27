<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application;

use Polunich\Zminna\Source\Domain\Description\Description;
use Polunich\Zminna\Source\Domain\Formatting\Formatting;
use Polunich\Zminna\Source\Domain\Lookup\Result;

/**
 * turns a value of a source into text for the locale of the context,
 * such as a number with the separators of that locale.
 * a tag names it with the argument `format`,
 * and gives it arguments through those that start with `format_`;
 * a typed value without `format`
 * takes the formatter of its most specific type.
 * the interface keeps these four methods in every 1.x release.
 * the methods are called with positional arguments only,
 * so a formatter names its parameters as it likes
 *
 * @api
 */
interface Formatter
{
    /**
     * the name that tags give the formatter:
     * `namespace/name` of lowercase letters, digits and `-`
     * for a formatter that a plugin or a theme registers;
     * a name without a namespace is that of a built-in one
     */
    public function name(): string;

    /**
     * the classes and interfaces of the typed values that the formatter
     * takes, as `instanceof` matches them.
     * of the formatters that take a value, the one whose matching type
     * is the most specific formats it; between equal or unrelated types,
     * the first in the order of the filter `zminna_formatters` does.
     * a formatter that a tag names takes text as well
     *
     * @return list<class-string>
     */
    public function types(): array;

    /**
     * the label of the formatter and its parameters,
     * by their names without the prefix `format_`.
     * a tag is refused with `Reason::ArgumentsInvalid`
     * when it gives an argument that the description holds no parameter for,
     * or a value that the parameter does not take
     */
    public function description(): Description;

    /**
     * the text of the value, or no value and the reason,
     * such as `Reason::ValueNotFormatted`
     * for a text that the formatter cannot read.
     * a formatter that throws, or returns a typed value,
     * a text that is no UTF-8 or a reason that a formatter may not give,
     * gives `Reason::FormatterFailed`
     */
    public function format(Formatting $formatting): Result;
}
