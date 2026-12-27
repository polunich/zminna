<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application;

use Polunich\Zminna\Replacement\Domain\DisplayFilter;
use Polunich\Zminna\Source\Domain\Lookup\Reason;
use Polunich\Zminna\Tag\Domain\Tag;

/**
 * the hooks of the replacement of tags,
 * through which plugins and themes change it and learn of it
 *
 * @internal
 */
interface Hooks
{
    /**
     * what the filter `zminna_keeps_tags` returns
     * for whether a text keeps its tags by default
     */
    public function keepsTags(bool $byDefault): mixed;

    /**
     * what the filter `zminna_text_attributes` returns
     * for the names of the attributes that show a value by default
     *
     * @param list<string> $defaultTextAttributes
     */
    public function textAttributes(array $defaultTextAttributes): mixed;

    /**
     * what the filter `zminna_interactivity_texts` returns
     * for the queries that select the strings
     * that scripts show as text by default
     *
     * @param array<string, list<string>> $defaultInteractivityTexts
     *        by the store
     */
    public function interactivityTexts(array $defaultInteractivityTexts): mixed;

    /**
     * what the filter `zminna_display_filters` returns
     * for the display filters whose tags are replaced by default
     *
     * @param list<DisplayFilter> $defaultDisplayFilters
     */
    public function displayFilters(array $defaultDisplayFilters): mixed;

    /**
     * what the filter `zminna_rest_texts` returns for no texts,
     * since none of the responses of the REST API is named by default
     */
    public function restTexts(): mixed;

    /**
     * fires the action `zminna_tag_unresolved` for a tag without a value
     */
    public function announceUnresolved(Tag $tag, Reason $reason): void;

    /**
     * what the filter `zminna_isolated_hooks` returns
     * for the hooks whose callbacks use the texts that they render
     * apart from the page
     *
     * @param list<string> $defaultIsolatedHooks
     */
    public function isolatedHooks(array $defaultIsolatedHooks): mixed;
}
