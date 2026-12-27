<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\Report;

use Polunich\Zminna\Shared\Application\Report\WrongUse as SharedWrongUse;

/**
 * a wrong use of the replacement of tags by a plugin or a theme.
 * each case names the arguments that come with it, in their order
 *
 * @internal
 */
enum WrongUse: string implements SharedWrongUse
{
    /**
     * the value of a tag or the attributes that show one were asked for
     * before the end of the action `init`; no arguments
     */
    case EarlyRead = 'early_read';

    /** the filter `zminna_keeps_tags` returned no boolean; its type */
    case NonBooleanKeepsTags = 'non_boolean_keeps_tags';

    /** the filter `zminna_text_attributes` returned no array; its type */
    case NonArrayTextAttributes = 'non_array_text_attributes';

    /**
     * the filter `zminna_text_attributes` returned an entry
     * that the default does not hold;
     * the entry, or its type where it is no string
     */
    case InvalidTextAttributesEntry = 'invalid_text_attributes_entry';

    /** the filter `zminna_interactivity_texts` returned no array; its type */
    case NonArrayInteractivityTexts = 'non_array_interactivity_texts';

    /**
     * the filter `zminna_interactivity_texts` returned an entry
     * that selects no string of a store;
     * the key, and the query or its type where it is no string
     */
    case InvalidInteractivityTextsEntry = 'invalid_interactivity_texts_entry';

    /**
     * a string of a store of the Interactivity API holds a placeholder,
     * and no query selects it as a text that a script shows;
     * the store and the normalized path of the string
     */
    case UnnamedInteractivityText = 'unnamed_interactivity_text';

    /** the filter `zminna_isolated_hooks` returned no array; its type */
    case NonArrayIsolatedHooks = 'non_array_isolated_hooks';

    /**
     * the filter `zminna_isolated_hooks` returned an entry
     * that is no name of a hook, or that names a filter
     * whose text goes into the page;
     * the entry, or its type where it is no string
     */
    case InvalidIsolatedHooksEntry = 'invalid_isolated_hooks_entry';

    /** the filter `zminna_display_filters` returned no array; its type */
    case NonArrayDisplayFilters = 'non_array_display_filters';

    /**
     * the filter `zminna_display_filters` returned an entry
     * that is no `DisplayFilter`; its type
     */
    case InvalidDisplayFiltersEntry = 'invalid_display_filters_entry';

    /**
     * the filter `zminna_display_filters` returned entries of one name
     * that differ in their priority or their text kind; the name
     */
    case ConflictingDisplayFilters = 'conflicting_display_filters';

    /** the filter `zminna_rest_texts` returned no array; its type */
    case NonArrayRestTexts = 'non_array_rest_texts';

    /**
     * the filter `zminna_rest_texts` returned an entry
     * that is no `RouteTexts`; its type
     */
    case InvalidRestTextsEntry = 'invalid_rest_texts_entry';

    /**
     * the text kinds of data hold an entry
     * that is no `TextKind` under a query;
     * the key, or its type where it is no string,
     * and the type of the entry
     */
    case InvalidTextKindsEntry = 'invalid_text_kinds_entry';

    /**
     * the text kinds of data hold a kind under a query
     * that is no JSONPath by names, indices and wildcards alone; the query
     */
    case UnsupportedQuery = 'unsupported_query';

    /**
     * two queries of the text kinds of data select one value as HTML
     * and as plain text; the normalized path of the value
     */
    case ConflictingTextKinds = 'conflicting_text_kinds';

    /**
     * a text kind names strings inside a value of the data
     * that is no array, no `stdClass`, no string, no number, no boolean
     * and not null; the normalized path of the value and its type
     */
    case OpaqueValue = 'opaque_value';

    /**
     * an array or a `stdClass` of the data stands inside itself;
     * the normalized path of where it does
     */
    case RecursiveValue = 'recursive_value';

    public function code(): string
    {
        return $this->value;
    }
}
