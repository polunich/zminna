<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tag\Domain\Scanner;

/**
 * why a text that starts as a tag, with `((zminna`, `(( zminna`,
 * `((/zminna` or `(( /zminna`, is none and stays on the page as written.
 * a later minor release may add a case,
 * so code that matches a defect has a `default` arm
 *
 * @api
 */
enum Defect: string
{
    /** no space follows `zminna`; a tab or a line break does not count */
    case MissingWhitespace = 'missing_whitespace';

    /** a name of an argument is not followed by `=` */
    case MissingEqualsSign = 'missing_equals_sign';

    /**
     * a name before `=` is outside the grammar:
     * it does not start with a lowercase letter,
     * holds another character than a lowercase letter, a digit or `_`,
     * or has no name of the grammar after the prefix `format_`
     */
    case InvalidName = 'invalid_name';

    /**
     * a value is outside the grammar: it is empty or not in UTF-8,
     * holds `Wordpress`,
     * holds a character that it may hold only as a reference of HTML
     * (`<` before a letter, `!` or `?`, a square bracket,
     * a backslash before another one, a quote or `/`),
     * holds a reference to punctuation outside ASCII,
     * a multiplication sign or a trademark sign, which WordPress writes
     * in place of a quote, a hyphen, dots, `x` or `(tm)`,
     * holds a reference to a tab, a line feed or a form feed,
     * holds an escape of JSON for a control character
     * or for half of a character,
     * or, for `source` and `format`, is no name
     * that a source or a formatter may have
     */
    case InvalidValue = 'invalid_value';

    /** an argument repeats a name */
    case DuplicateArgument = 'duplicate_argument';

    /** the tag gives no `source` */
    case MissingSource = 'missing_source';

    /**
     * neither `/))` nor `))` stands where the tag has to end:
     * other text follows its arguments or the name of a closing tag,
     * or its last value runs up to another `((`, a line break
     * or another control character, or the end of the element or the text
     */
    case MissingEnd = 'missing_end';
}
