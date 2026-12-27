<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Application;

use Polunich\Zminna\Replacement\Application\Hooks;
use Polunich\Zminna\Replacement\Domain\DisplayFilter;
use Polunich\Zminna\Source\Domain\Lookup\Reason;
use Polunich\Zminna\Tag\Domain\Tag;

/**
 * answers through the filters as a site would, from its properties,
 * and records what every hook but `zminna_isolated_hooks` is given
 */
final class HooksSpy implements Hooks
{
    /**
     * what the filter of the tags to keep returns,
     * or a closure that makes it of the default
     */
    public mixed $keepsTags = false;

    /**
     * @var list<bool>
     */
    public array $keepsTagsArguments = [];

    /**
     * what the filter of the attributes returns,
     * a closure that makes it of the default,
     * or null for the default
     */
    public mixed $textAttributes = null;

    /**
     * @var list<list<string>>
     */
    public array $textAttributesArguments = [];

    /**
     * what the filter of the display filters returns,
     * or null for the default
     */
    public mixed $displayFilters = null;

    /**
     * @var list<list<DisplayFilter>>
     */
    public array $displayFiltersArguments = [];

    /**
     * what the filter of the texts of the REST API returns
     */
    public mixed $restTexts = [];

    /**
     * what the filter of the texts of the Interactivity API returns,
     * a closure that makes it of the default,
     * or null for the default
     */
    public mixed $interactivityTexts = null;

    /**
     * @var list<array<string, list<string>>>
     */
    public array $interactivityTextsArguments = [];

    /**
     * what the filter of the isolated hooks returns,
     * a closure that makes it of the default,
     * or null for the default
     */
    public mixed $isolatedHooks = null;

    /**
     * @var list<array{Tag, Reason}>
     */
    public array $unresolved = [];

    /**
     * what runs where WordPress would run the listeners
     * of the action of a tag without a value
     *
     * @var (\Closure(): void)|null
     */
    public ?\Closure $unresolvedListener = null;

    public function keepsTags(bool $byDefault): mixed
    {
        $this->keepsTagsArguments[] = $byDefault;

        return $this->keepsTags instanceof \Closure
            ? ($this->keepsTags)($byDefault)
            : $this->keepsTags;
    }

    public function textAttributes(array $defaultTextAttributes): mixed
    {
        $this->textAttributesArguments[] = $defaultTextAttributes;

        return $this->textAttributes instanceof \Closure
            ? ($this->textAttributes)($defaultTextAttributes)
            : $this->textAttributes ?? $defaultTextAttributes;
    }

    public function displayFilters(array $defaultDisplayFilters): mixed
    {
        $this->displayFiltersArguments[] = $defaultDisplayFilters;

        return $this->displayFilters ?? $defaultDisplayFilters;
    }

    public function restTexts(): mixed
    {
        return $this->restTexts;
    }

    public function interactivityTexts(array $defaultInteractivityTexts): mixed
    {
        $this->interactivityTextsArguments[] = $defaultInteractivityTexts;

        return $this->interactivityTexts instanceof \Closure
            ? ($this->interactivityTexts)($defaultInteractivityTexts)
            : $this->interactivityTexts ?? $defaultInteractivityTexts;
    }

    public function announceUnresolved(Tag $tag, Reason $reason): void
    {
        $this->unresolved[] = [$tag, $reason];

        if ($this->unresolvedListener !== null) {
            ($this->unresolvedListener)();
        }
    }

    public function isolatedHooks(array $defaultIsolatedHooks): mixed
    {
        return $this->isolatedHooks instanceof \Closure
            ? ($this->isolatedHooks)($defaultIsolatedHooks)
            : $this->isolatedHooks ?? $defaultIsolatedHooks;
    }
}
