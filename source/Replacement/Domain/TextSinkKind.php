<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Domain;

/**
 * what a text sink is: in HTML, a run of text inside an element, a comment,
 * other markup that a browser shows as little as a comment,
 * up to the first `>`: a bogus comment or a processing instruction,
 * the delimiter of a block (a comment that holds its attributes as JSON),
 * the quoted value of an attribute that holds text for a reader,
 * or a text of a context of the Interactivity API,
 * a string of the JSON of an attribute that a script shows;
 * or a plain text as a whole
 *
 * @internal
 */
enum TextSinkKind
{
    case Text;
    case Comment;
    case BogusComment;
    case BlockDelimiter;
    case Attribute;
    case InteractivityContext;
    case PlainText;
}
