<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Domain\Finding;

/**
 * what a search found in a text.
 * a later minor release may add a case,
 * so code that matches a kind of a finding has a `default` arm
 *
 * @api
 */
enum FindingKind: string
{
    /** a self-closing tag, `/))` at its end */
    case SelfClosingTag = 'self_closing_tag';

    /** an opening tag, `))` at its end, which opens a fallback */
    case OpeningTag = 'opening_tag';

    /** a closing tag, `((/zminna))`, which closes a fallback */
    case ClosingTag = 'closing_tag';

    /** a text that starts as a tag and is none */
    case Defect = 'defect';
}
