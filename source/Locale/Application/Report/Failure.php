<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Application\Report;

use Polunich\Zminna\Shared\Application\Report\Failure as SharedFailure;

/**
 * a failure of what the locale of a page relies on.
 * each case names the arguments that come with it, in their order
 *
 * @internal
 */
enum Failure implements SharedFailure
{
    /**
     * a plugin that translates the output keeps no more values untranslated,
     * so that it may translate the others, the longest ones;
     * the name of the plugin, and the number of those values
     */
    case ValuesWentToTranslation;

    /**
     * WordPress names a locale by a text that is no locale code,
     * so the values show as in `en_US`; the text
     */
    case WordPressGaveNoLocaleCode;

    public function allowsValues(): bool
    {
        return true;
    }
}
