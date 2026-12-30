<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Locale\Application\ObjectTranslation;

use Polunich\Zminna\Locale\Application\ObjectTranslation\ObjectTranslationPlugin;
use Polunich\Zminna\Locale\Application\ObjectTranslation\TranslationChangeListener;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Shared\Application\ObjectReadException;
use Polunich\Zminna\Shared\Domain\ObjectType;

/**
 * a plugin whose translation groups a test sets,
 * which records the IDs that it is asked for
 * and tells of a change as the test says
 */
final class ObjectTranslationPluginSpy implements ObjectTranslationPlugin
{
    /**
     * @var list<array{ObjectType, list<int>}>
     */
    public array $calls = [];

    /**
     * what a read of the groups throws, if anything
     */
    public ?ObjectReadException $failure = null;

    /**
     * the one that the test tells of a change
     */
    public ?TranslationChangeListener $listener = null;

    /**
     * @param list<array<int, string>> $groups the identifiers of the locales
     *        of the objects that translate each other, by the ID of the object
     */
    public function __construct(
        public array $groups = [],
        private readonly ObjectType $type = ObjectType::Post,
        private readonly bool $isActive = true,
    ) {}

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function pageLocale(): ?Locale
    {
        return null;
    }

    public function locales(): ?array
    {
        return null;
    }

    public function translations(ObjectType $type, array $ids): array
    {
        $this->calls[] = [$type, $ids];

        if ($this->failure !== null) {
            throw $this->failure;
        }

        $translations = [];

        foreach ($type === $this->type ? $this->groups : [] as $group) {
            $locales = array_map(
                static fn(string $identifier): Locale
                    => Locale::fromIdentifier($identifier),
                $group,
            );

            foreach (array_intersect($ids, array_keys($group)) as $id) {
                $translations[$id] = $locales;
            }
        }

        return $translations;
    }

    public function addChangeListener(TranslationChangeListener $listener): void
    {
        $this->listener = $listener;
    }
}
