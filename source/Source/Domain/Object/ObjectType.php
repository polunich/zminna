<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Domain\Object;

/**
 * a type of the objects of WordPress that a built-in source reads,
 * named as WordPress names the type of an object that metadata is for;
 * the source has the name of its type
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
