<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Infrastructure;

use Polunich\Zminna\Replacement\Application\Hooks;
use Polunich\Zminna\Replacement\Domain\DisplayFilter;
use Polunich\Zminna\Replacement\Domain\RouteTexts;
use Polunich\Zminna\Source\Domain\Lookup\Reason;
use Polunich\Zminna\Tag\Domain\Tag;

/**
 * fires the action and applies the filters of the replacement of tags
 *
 * @internal
 */
final readonly class WordPressHooks implements Hooks
{
    public function keepsTags(bool $byDefault): mixed
    {
        /**
         * filters whether a text keeps its tags as its author wrote them,
         * for each text.
         * a plugin that builds text in a request for the admin
         * for readers outside it, such as a mail, returns false for that text;
         * one that reads a post to write it back returns true
         *
         * @param bool $keepsTags true in a request for the admin,
         *        and false in any other.
         *        in the admin it is false as well for a text
         *        that is used apart from the page, as in a log,
         *        and, while its tags are set aside, for a text
         *        that becomes a part of another one, as in a block:
         *        the text around it then decides what both show
         */
        return apply_filters('zminna_keeps_tags', $byDefault);
    }

    public function textAttributes(array $defaultTextAttributes): mixed
    {
        /**
         * filters the attributes of an element
         * whose quoted value shows the value of a tag.
         * a site may leave names out;
         * a name that the default does not hold is left out and reported,
         * since nearly every other attribute
         * holds an address, CSS, HTML or script
         *
         * @param list<string> $textAttributes the names in lower case
         */
        return apply_filters('zminna_text_attributes', $defaultTextAttributes);
    }

    public function interactivityTexts(array $defaultInteractivityTexts): mixed
    {
        /**
         * filters the strings of the stores of the Interactivity API
         * that a script shows as text, as `data-wp-text` does:
         * a value of a tag shows there as it is.
         * a string that a script puts into a page as HTML,
         * or reads as an address or as code, is none
         *
         * @param array<string, list<string>> $interactivityTexts
         *        by the namespace of the store, JSONPaths that start
         *        at `$.state`, `$.config` or `$.context`;
         *        one that selects an array or an object
         *        names every string inside it
         */
        return apply_filters(
            'zminna_interactivity_texts',
            $defaultInteractivityTexts,
        );
    }

    public function displayFilters(array $defaultDisplayFilters): mixed
    {
        /**
         * filters the display filters whose tags are replaced,
         * once at the end of `init`.
         * a site adds one that shows text that an author of the site writes,
         * never a field that a visitor fills in,
         * and may leave a default one out
         *
         * @param list<DisplayFilter> $displayFilters those that render
         *        the title, the content and the excerpt of posts by default
         */
        return apply_filters('zminna_display_filters', $defaultDisplayFilters);
    }

    public function restTexts(): mixed
    {
        /**
         * filters the texts of the responses of the REST API
         * whose tags are replaced, once at the end of `init`.
         * a site adds those that an author of the site writes,
         * never a field that a visitor fills in
         *
         * @param list<RouteTexts> $restTexts by route, several of one route
         *        add up; none by default
         */
        return apply_filters('zminna_rest_texts', []);
    }

    public function announceUnresolved(Tag $tag, Reason $reason): void
    {
        /**
         * fires for a tag that has no value, for a site that logs them:
         * when nothing is put back in its place,
         * or, for a tag with a fallback,
         * when it is decided that the fallback shows
         *
         * @param string $tagText the tag as written
         * @param Reason $reason why the tag has no value
         */
        do_action('zminna_tag_unresolved', $tag->text(), $reason);
    }

    public function isolatedHooks(array $defaultIsolatedHooks): mixed
    {
        /**
         * filters the hooks whose callbacks use the texts that they render
         * apart from the page, such as in a log or a mail,
         * read once at the end of `init`:
         * such a text has the values of its tags at once,
         * also while a filter of a text runs.
         *
         * name a hook whose callbacks neither print a text of the page
         * nor return one
         *
         * @param list<string> $isolatedHooks the names, by default
         *        those by which WordPress reports a mistake in code,
         *        determines and switches its locale, and `all`
         */
        return apply_filters('zminna_isolated_hooks', $defaultIsolatedHooks);
    }
}
