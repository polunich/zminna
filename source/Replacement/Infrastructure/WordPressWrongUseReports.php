<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Infrastructure;

use Polunich\Zminna\Replacement\Application\Report\WrongUse;
use Polunich\Zminna\Replacement\Application\Report\WrongUseReports;
use Polunich\Zminna\Replacement\Domain\DisplayFilter;
use Polunich\Zminna\Replacement\Domain\RouteTexts;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Shared\Application\Report\WrongUse as SharedWrongUse;
use Polunich\Zminna\Shared\Infrastructure\Report\WordPressWrongUseReports as SharedWordPressWrongUseReports;

/**
 * words the wrong uses of the replacement of tags
 *
 * @internal
 *
 * @extends SharedWordPressWrongUseReports<WrongUse>
 */
final readonly class WordPressWrongUseReports extends SharedWordPressWrongUseReports implements WrongUseReports
{
    protected function message(
        SharedWrongUse $wrongUse,
        array $arguments,
        \Closure $code,
    ): string {
        return match ($wrongUse) {
            WrongUse::EarlyRead => vsprintf(
                /* translators: %s: the init action */
                __(
                    'the values of tags and the attributes that show them cannot be read before the end of the %s action, as plugins and the theme narrow the attributes until then and register sources after it.',
                    'zminna',
                ),
                [$code('init')],
            ),
            WrongUse::NonBooleanKeepsTags => vsprintf(
                /*
                 * translators: 1: the filter that keeps tags, 2: a type of PHP
                 */
                __(
                    'the %1$s filter must return a boolean, %2$s returned. tags are kept as written only in requests for the admin.',
                    'zminna',
                ),
                [$code('zminna_keeps_tags'), ...$arguments],
            ),
            WrongUse::NonArrayTextAttributes => vsprintf(
                /*
                 * translators: 1: the filter of the attributes
                 * that show a value, 2: a type of PHP
                 */
                __(
                    'the %1$s filter must return an array of names of attributes, %2$s returned. the default attributes show a value.',
                    'zminna',
                ),
                [$code('zminna_text_attributes'), ...$arguments],
            ),
            WrongUse::InvalidTextAttributesEntry => vsprintf(
                /*
                 * translators: 1: the filter of the attributes
                 * that show a value, 2: an entry that the filter returned
                 */
                __(
                    'the %1$s filter returned %2$s, which is no attribute that can show a value. a site may leave attributes out, never add one: nearly every other attribute holds an address, CSS, HTML or script. the entry is left out.',
                    'zminna',
                ),
                [$code('zminna_text_attributes'), ...$arguments],
            ),
            WrongUse::NonArrayInteractivityTexts => vsprintf(
                /*
                 * translators: 1: the filter of the texts of scripts,
                 * 2: a type of PHP
                 */
                __(
                    'the %1$s filter must return an array of JSONPaths by the store, %2$s returned. the default texts show a value.',
                    'zminna',
                ),
                [$code('zminna_interactivity_texts'), ...$arguments],
            ),
            WrongUse::InvalidInteractivityTextsEntry => vsprintf(
                /*
                 * translators: 1: the filter of the texts of scripts,
                 * 2: a key, 3: an entry under it, 4: a JSONPath
                 */
                __(
                    'the %1$s filter returned %3$s under %2$s. each entry must be a list of JSONPaths under the namespace of a store, each starting at $.state, $.config or $.context, such as %4$s. the entry is left out.',
                    'zminna',
                ),
                [
                    $code('zminna_interactivity_texts'),
                    ...$arguments,
                    $code('$.state.items[*].title'),
                ],
            ),
            WrongUse::UnnamedInteractivityText => vsprintf(
                /*
                 * translators: 1: a JSONPath, 2: a store
                 * of the Interactivity API, 3: the filter of the texts
                 */
                __(
                    'the string at %1$s of the store %2$s holds a placeholder of a tag, whose value the script does not get. if the script shows the string as text, add a JSONPath that selects it through the %3$s filter.',
                    'zminna',
                ),
                [
                    $arguments[1],
                    $arguments[0],
                    $code('zminna_interactivity_texts'),
                ],
            ),
            WrongUse::NonArrayIsolatedHooks => vsprintf(
                /*
                 * translators: 1: the filter of the isolated hooks,
                 * 2: a type of PHP
                 */
                __(
                    'the %1$s filter must return an array of names of hooks, %2$s returned. the default hooks are isolated.',
                    'zminna',
                ),
                [$code('zminna_isolated_hooks'), ...$arguments],
            ),
            WrongUse::InvalidIsolatedHooksEntry => vsprintf(
                /*
                 * translators: 1: the filter of the isolated hooks,
                 * 2: the entry, or a type of PHP
                 */
                __(
                    'the %1$s filter returned %2$s. each entry must be the name of a hook, and not that of a filter that gives a text of the page. the entry is left out.',
                    'zminna',
                ),
                [$code('zminna_isolated_hooks'), ...$arguments],
            ),
            WrongUse::NonArrayDisplayFilters => vsprintf(
                /*
                 * translators: 1: the filter of the display filters,
                 * 2: a type of PHP
                 */
                __(
                    'the %1$s filter must return an array of display filters, %2$s returned. the default display filters stay.',
                    'zminna',
                ),
                [$code('zminna_display_filters'), ...$arguments],
            ),
            WrongUse::InvalidDisplayFiltersEntry => vsprintf(
                /*
                 * translators: 1: the filter of the display filters,
                 * 2: a type of PHP, 3: the class of a display filter
                 */
                __(
                    'the %1$s filter returned %2$s. each entry must be a %3$s. the entry is left out.',
                    'zminna',
                ),
                [
                    $code('zminna_display_filters'),
                    ...$arguments,
                    $code(DisplayFilter::class),
                ],
            ),
            WrongUse::ConflictingDisplayFilters => vsprintf(
                /*
                 * translators: 1: the filter of the display filters,
                 * 2: the name of a display filter
                 */
                __(
                    'the %1$s filter returned the display filter %2$s with different priorities or text kinds, so its tags stay as written. return each display filter once.',
                    'zminna',
                ),
                [$code('zminna_display_filters'), ...$arguments],
            ),
            WrongUse::NonArrayRestTexts => vsprintf(
                /*
                 * translators: 1: the filter of the texts of the REST API,
                 * 2: a type of PHP
                 */
                __(
                    'the %1$s filter must return an array of the texts of routes, %2$s returned. the tags of the responses stay as written.',
                    'zminna',
                ),
                [$code('zminna_rest_texts'), ...$arguments],
            ),
            WrongUse::InvalidRestTextsEntry => vsprintf(
                /*
                 * translators: 1: the filter of the texts of the REST API,
                 * 2: a type of PHP, 3: the class of the texts of a route
                 */
                __(
                    'the %1$s filter returned %2$s. each entry must be a %3$s. the entry is left out.',
                    'zminna',
                ),
                [
                    $code('zminna_rest_texts'),
                    ...$arguments,
                    $code(RouteTexts::class),
                ],
            ),
            WrongUse::InvalidTextKindsEntry => vsprintf(
                /*
                 * translators: 1: a key of the text kinds of data,
                 * or a type of PHP, 2: a type of PHP,
                 * 3: the enumeration of the text kinds, 4: a JSONPath
                 */
                __(
                    'the text kinds of the data hold %2$s under %1$s. each entry must be a case of %3$s under a JSONPath, such as %4$s. nothing of the data is replaced.',
                    'zminna',
                ),
                [
                    ...$arguments,
                    $code(TextKind::class),
                    $code('$.title'),
                ],
            ),
            WrongUse::UnsupportedQuery => vsprintf(
                /*
                 * translators: 1: a key of the text kinds of data,
                 * 2: a JSONPath
                 */
                __(
                    'the text kinds of the data hold a kind under %1$s, which is no JSONPath of RFC 9535 that selects by names, indices and wildcards alone; %2$s is one. nothing of the data is replaced.',
                    'zminna',
                ),
                [...$arguments, $code('$.items[*][\'title\']')],
            ),
            WrongUse::ConflictingTextKinds => vsprintf(
                /*
                 * translators: 1: the normalized path of a value of data
                 */
                __(
                    'the text kinds of the data give the value at %1$s both the kind HTML and the kind plain text, so its strings that take a kind from it stay as they are. give it one kind.',
                    'zminna',
                ),
                $arguments,
            ),
            WrongUse::OpaqueValue => vsprintf(
                /*
                 * translators: 1: the normalized path of a value
                 * of data, 2: a type of PHP
                 */
                __(
                    'the data holds a value of type %2$s at %1$s. only the strings inside an array or a stdClass are replaced, so those inside this value stay as written. pass the value as an array, or give it the kind verbatim to keep it as it is.',
                    'zminna',
                ),
                $arguments,
            ),
            WrongUse::RecursiveValue => vsprintf(
                /*
                 * translators: 1: the normalized path of a value of data
                 */
                __(
                    'the data holds an array or an object inside itself at %1$s, so the strings from there on stay as written. pass data that does not hold itself, or give the value the kind verbatim to keep it as it is.',
                    'zminna',
                ),
                $arguments,
            ),
        };
    }
}
