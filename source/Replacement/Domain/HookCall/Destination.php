<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Domain\HookCall;

/**
 * where a text goes that is rendered at this moment,
 * which decides who may see its values and when
 *
 * @internal
 */
enum Destination
{
    /** into the text of an open call, which finishes it at its end */
    case OpenCall;

    /** into a block or a shortcode outside every open call */
    case Rendering;

    /** into the tag of an element, where nothing shows a value */
    case HtmlTag;

    /** into what the request itself shows */
    case Page;

    /** apart from the page: a log, a value, the name of a locale */
    case Elsewhere;

    /**
     * whether the text becomes a part of another one,
     * which is finished as a whole
     */
    public function isAnotherText(): bool
    {
        return $this === self::OpenCall || $this === self::Rendering;
    }

    /**
     * whether the request shows the text as it leaves its code
     */
    public function isShownByRequest(): bool
    {
        return $this === self::Page || $this === self::HtmlTag;
    }
}
