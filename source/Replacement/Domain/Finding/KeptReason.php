<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Domain\Finding;

/**
 * why the page shows a tag as written.
 * a later minor release may add a case,
 * so code that matches a reason has a `default` arm
 *
 * @api
 */
enum KeptReason: string
{
    /** the text is verbatim, whose tags stay as written */
    case Verbatim = 'verbatim';

    /**
     * the tag stands where a browser reads no text,
     * as in the attribute `href` or in a script,
     * or the text that it starts in ends inside it,
     * as at a quote in a value that ends the attribute
     */
    case NoTextSink = 'no_text_sink';

    /** an opening tag has no closing one, or a closing tag no opening one */
    case NoMatchingTag = 'no_matching_tag';
}
