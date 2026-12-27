<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Domain;

/**
 * what a text is, which decides how its tags are replaced.
 * a later minor release may add a case,
 * so code that matches a kind has a `default` arm
 *
 * @api
 */
enum TextKind: string
{
    /**
     * the kind of the strings of data whose caller names none:
     * a value escaped as HTML makes no markup where the string is printed,
     * and stays what it is where its code escapes the string again
     */
    public const DEFAULT = self::Html;

    /**
     * HTML: a tag shows its value only where a browser reads it as text,
     * escaped as HTML
     */
    case Html = 'html';

    /**
     * plain text: every tag shows its value as it is,
     * for the code that outputs the text to encode it for where it goes
     */
    case PlainText = 'plain_text';

    /**
     * a text whose tags stay as written, such as an address or a keyword
     */
    case Verbatim = 'verbatim';
}
