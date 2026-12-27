<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\Interactivity;

/**
 * a part of a store of the Interactivity API that holds data,
 * by the name that WordPress and a query of `InteractivityTexts` give it
 *
 * @internal
 */
enum StorePart: string
{
    case State = 'state';

    case Config = 'config';

    /** the data that the markup gives an element and those inside it */
    case Context = 'context';
}
