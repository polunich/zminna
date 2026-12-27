<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\Names;

/**
 * what a name names, with the word that the errors of the checks use for it
 */
enum NameKind: string
{
    /** a class, an interface, a trait or an enumeration */
    case ClassLike = 'class';

    case Function = 'function';

    case Constant = 'constant';
}
