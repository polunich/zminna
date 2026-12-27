<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Infrastructure\DependentObject;

use Polunich\Zminna\Source\Application\DependentObject\DirectDependents;
use Polunich\Zminna\Source\Domain\Object\PostChange;
use Polunich\Zminna\Source\Infrastructure\Object\WordPressObjects;

/**
 * finds the objects that depend on changed posts
 * through `WordPressObjects::dependentIds()` of each type
 *
 * @internal
 */
final readonly class WordPressDirectDependents implements DirectDependents
{
    /**
     * @param list<WordPressObjects<covariant object>> $objectsOfTypes
     *        those of each type
     */
    public function __construct(private array $objectsOfTypes) {}

    public function ids(PostChange $change): iterable
    {
        foreach ($this->objectsOfTypes as $objects) {
            yield $objects->type() => $objects->dependentIds($change);
        }
    }
}
