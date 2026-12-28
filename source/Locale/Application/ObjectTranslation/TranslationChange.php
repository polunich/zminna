<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Application\ObjectTranslation;

use Polunich\Zminna\Shared\Application\ObjectReadException;
use Polunich\Zminna\Shared\Domain\ObjectType;

/**
 * a change of the translations of objects of one type:
 * of the group that an object is in, or of the texts of the objects
 *
 * @internal
 */
final readonly class TranslationChange
{
    /**
     * @param string $key by which a listener knows the change again:
     *        the same while it is about to come and once it has come,
     *        and another one for the change of another object or group
     * @param \Closure(): (list<int>|null) $objectIds as `objectIds()`
     *        gives them, read each time that they are asked for
     */
    public function __construct(
        public ObjectType $type,
        public string $key,
        private \Closure $objectIds,
    ) {}

    /**
     * a change that any object of the type may have a part in
     */
    public static function ofAnyObject(ObjectType $type): self
    {
        return new self($type, 'any', static fn(): null => null);
    }

    /**
     * the IDs of the objects whose translations change:
     * all those that translate each other at the time of the call,
     * or null where any object of the type may be among them
     *
     * @return list<int>|null
     *
     * @throws ObjectReadException
     */
    public function objectIds(): ?array
    {
        return ($this->objectIds)();
    }
}
