<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application;

use Polunich\Zminna\Source\Domain\Description\Description;

/**
 * a source that describes its parameters to an editor,
 * which offers them to an author who writes a tag.
 * a source implements it beside `Source`
 *
 * @api
 */
interface Describable
{
    /**
     * the label of the source, its parameters,
     * and the sets of parameters that it takes.
     * a source that describes a parameter of a reserved name,
     * `source`, `format` or one that starts with `format_`,
     * is listed without its description.
     * the labels are in the language of the request,
     * which the plugin translates in its own text domain
     */
    public function description(): Description;
}
