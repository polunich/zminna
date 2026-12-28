<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Locale\Application\ObjectTranslation;

use Polunich\Zminna\Locale\Application\ObjectTranslation\ObjectTranslationPlugin;
use Polunich\Zminna\Locale\Application\ObjectTranslation\TranslationChangeListener;
use Polunich\Zminna\Locale\Domain\Code;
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
     * @param list<array<string, int>> $groups the IDs of the objects
     *        that translate each other, by the code of their locale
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

    public function pageLocaleCode(): ?Code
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
            foreach (array_intersect($ids, $group) as $id) {
                $translations[$id] = $group;
            }
        }

        return $translations;
    }

    public function addChangeListener(TranslationChangeListener $listener): void
    {
        $this->listener = $listener;
    }
}
