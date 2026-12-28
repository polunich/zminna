<?php

declare(strict_types=1);

namespace Polunich\Zminna\Shared\Domain;

/**
 * a type of the objects of WordPress,
 * named as WordPress names the type of an object that metadata is for
 *
 * @internal
 */
enum ObjectType: string
{
    case Post = 'post';
    case Term = 'term';
    case Comment = 'comment';
    case User = 'user';
}
