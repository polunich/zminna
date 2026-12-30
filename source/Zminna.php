<?php

declare(strict_types=1);

namespace Polunich\Zminna;

use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\SiteLocale;
use Polunich\Zminna\Replacement\Domain\Finding\Finding;
use Polunich\Zminna\Replacement\Domain\Finding\PositionEncoding;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Source\Domain\Description\Choice;
use Polunich\Zminna\Source\Domain\Description\RegisteredFormatter;
use Polunich\Zminna\Source\Domain\Description\RegisteredSource;
use Polunich\Zminna\Source\Domain\Description\Search;
use Polunich\Zminna\Source\Domain\Lookup\ArgumentSet;
use Polunich\Zminna\Source\Domain\Lookup\Result;

/**
 * the operations for the code of plugins and themes,
 * which the function `zminna()` returns.
 * a wrong use of an operation is reported through `_doing_it_wrong()`
 * for its method.
 *
 * no other code implements the interface:
 * a later release may add methods to it,
 * so a test double of it comes from a mocking library,
 * such as `createStub()` of PHPUnit, which implements every method
 *
 * @api
 */
interface Zminna
{
    /**
     * the data with the tags of its strings replaced, each as its kind asks:
     * a string, and every string of an array or a `stdClass` at any depth,
     * as JSON holds them; a number, a boolean and null come back as they are.
     * HTML shows each value escaped, and only where a browser reads it
     * as text; a plain text shows each value as it is;
     * a verbatim text keeps its tags.
     * the data that it is given stays as it is.
     * inside a display filter whose tags are replaced
     * (`zminna_display_filters`),
     * the values of HTML wait for the end of the filter,
     * so that its callbacks never see them.
     * a request for the admin shows the tags as written:
     * there a call inside such a filter, a block or a shortcode
     * gives placeholders in place of the tags, also in a plain text,
     * and the tags come back
     * where the outermost filter, block or shortcode ends.
     * before the end of `init` the data keeps its tags, which is reported.
     * an entry that is no `TextKind` under a JSONPath
     * and an unsupported JSONPath are reported, and nothing is replaced.
     * a value that JSONPaths select as HTML and as plain text is reported,
     * and the strings that take their kind from it stay as written.
     * so do an object that is no `stdClass`
     * and an array or a `stdClass` inside itself,
     * unless a JSONPath or `$textKind` makes them verbatim.
     * the rest is replaced
     *
     * @template T
     *
     * @param T $data
     * @param TextKind $textKind the kind of every string
     *        that no JSONPath gives a kind
     * @param array<string, TextKind> $textKinds the kind of the value
     *        that a JSONPath selects and of every string inside it,
     *        by the JSONPath: one of RFC 9535 that selects
     *        by names, indices and wildcards alone,
     *        such as `$[*].title`, or `$..url` for a name at any depth.
     *        of several such values around a string the nearest gives its kind,
     *        but a value that one selects as verbatim stays as written
     *        with every string inside it, whatever others select there
     *
     * @return T
     */
    public function replace(
        mixed $data,
        TextKind $textKind = TextKind::DEFAULT,
        array $textKinds = [],
    ): mixed;

    /**
     * the data with the placeholders of its strings replaced
     * by the values of their tags, each as its kind asks, at once,
     * also inside a display filter whose tags are replaced
     * (`zminna_display_filters`);
     * the tags of the strings stay as written.
     * for texts that WordPress rendered inside such a filter
     * and that do not come back to it: those that go into a file
     * or to another site, or that a block or a shortcode prints
     * instead of returning them.
     * it takes the data and the kinds as `replace()` does,
     * and reports the same wrong uses of them.
     * in a request for the admin the strings take their tags back.
     * before the end of `init` they take them back as well, which is reported,
     * and keep their placeholders while WordPress includes the plugins
     *
     * @template T
     *
     * @param T $data
     * @param TextKind $textKind the kind of every string
     *        that no JSONPath gives a kind
     * @param array<string, TextKind> $textKinds the kind of the value
     *        that a JSONPath selects and of every string inside it,
     *        by the JSONPath
     *
     * @return T
     */
    public function replacePlaceholders(
        mixed $data,
        TextKind $textKind = TextKind::DEFAULT,
        array $textKinds = [],
    ): mixed;

    /**
     * announces that values of the source changed:
     * invalidates the results remembered for them,
     * then fires `zminna_values_changed`.
     * a source of a plugin calls it whenever its values change.
     * a name that no source may have,
     * and an argument set that is no `ArgumentSet`, are reported,
     * and the change is not announced
     *
     * @param string $source the name of the source, as a tag names it
     * @param list<ArgumentSet>|null $argumentSets
     *        the arguments that the changed values share:
     *        a value changed when the arguments of its tag
     *        hold every argument of one set,
     *        as `new ArgumentSet(['id' => '10'])` stands,
     *        in a source of pets, for every value of the pet 10;
     *        null for every value of the source,
     *        when it cannot tell which changed;
     *        an empty list announces nothing
     */
    public function announceChange(
        string $source,
        ?array $argumentSets = null,
    ): void;

    /**
     * the text of a tag made of the parts that a `Tag` gives,
     * for an editor that puts it into a text.
     * a character that means more than text in a value
     * is written as a character reference of HTML,
     * so that the text goes as it is into the HTML of a post
     * and into the text that an editor shows.
     * no source is read: `tagPreview()` tells whether the tag has a value.
     * each name that no source, formatter or argument may have,
     * and each value outside the grammar of a tag, is reported,
     * and the call gives null
     *
     * @param string $source the name of the source
     * @param array<string, string> $arguments the arguments
     *        that the source gets, by name
     * @param string|null $format the name of the formatter of the value,
     *        or null for a tag that names none
     * @param array<string, string> $formatArguments the arguments
     *        that the formatter gets,
     *        by their names without the prefix `format_`
     * @param bool $opensFallback true for an opening tag,
     *        whose fallback the closing tag `((/zminna))` ends,
     *        and false for a self-closing one
     */
    public function tagText(
        string $source,
        array $arguments = [],
        ?string $format = null,
        array $formatArguments = [],
        bool $opensFallback = false,
    ): ?string;

    /**
     * the value of a tag as a visitor in the locale sees it,
     * or the reason it has none: read by the rules of the sources,
     * formatted in the locale,
     * and given as text that is not escaped,
     * whether or not the request keeps the tags.
     * a plugin that translates the finished page has no part in it:
     * the words that it would translate show untranslated.
     * a text that is not exactly one self-closing or opening tag,
     * request data that are no scalars under string keys,
     * a call before the end of `init`
     * and a locale that is none of the locales of the site (`locales()`)
     * are reported, and give null
     *
     * @param string $tagText a self-closing or an opening tag as written
     * @param SiteLocale|Locale|string $locale the locale of the visitor,
     *        one of `locales()`: an entry of that list, its `locale()`,
     *        or a text that names it.
     *        a text is read as a Unicode locale identifier first,
     *        such as `de-DE` or `de_DE`; where the site has no such locale,
     *        it names the first one whose name in WordPress it is,
     *        letter for letter: `de_DE` names `de-DE-u-nu-latn`
     * @param array<mixed> $requestData the request data of the visitor
     *        that the source needs (`RegisteredSource::requestDataKeys()`),
     *        scalars under their keys
     */
    public function tagPreview(
        string $tagText,
        SiteLocale|Locale|string $locale,
        array $requestData = [],
    ): ?Result;

    /**
     * the tags of a text, self-closing, opening and closing,
     * and the texts that start as a tag and are none, in their order,
     * each with what the page does with it.
     * the bounds count in the encoding: a JavaScript editor passes `Utf16`.
     * a text of HTML is the raw string. an editor that holds parsed text
     * passes as a plain text the text of each node
     * and the value of each attribute of `textAttributes()`,
     * and as verbatim the value of any other attribute.
     * a text of HTML before the end of `init` is reported and gives none,
     * since a plugin or the theme may narrow the attributes up to it
     *
     * @return list<Finding>
     */
    public function findTags(
        string $text,
        TextKind $textKind,
        PositionEncoding $positionEncoding,
    ): array;

    /**
     * the values of a parameter of the source that match the search text,
     * with their labels, for a source that searches
     * (`RegisteredSource::isSearchable()`); none for another source.
     * a source that is not registered, and a call before the end of `init`,
     * are reported and give none
     *
     * @param string $source the name of the source, as a tag names it
     *
     * @return list<Choice>
     */
    public function suggestions(string $source, Search $search): array;

    /**
     * the built-in and the custom sources with their descriptions.
     * one whose request data keys fail is left out, as its tags have no value.
     * none before the end of `init`, which is reported
     *
     * @return list<RegisteredSource>
     */
    public function sources(): array;

    /**
     * the built-in and the custom formatters with their descriptions,
     * as the filter `zminna_formatters` leaves them.
     * one that fails to declare its types or its description is left out,
     * as the tags that it formats have no value.
     * none before the end of `init`, which is reported
     *
     * @return list<RegisteredFormatter>
     */
    public function formatters(): array;

    /**
     * the attributes of an element
     * whose quoted value shows the value of a tag in HTML,
     * as the site narrowed them (`zminna_text_attributes`), in lower case;
     * none before the end of `init`, which is reported
     *
     * @return list<string>
     */
    public function textAttributes(): array;

    /**
     * the locales that the current site shows its pages in,
     * each with whether WordPress translates its pages itself:
     * those that the active translation plugin gives,
     * otherwise the locale of the site, `en-US`
     * and those of the installed core translations,
     * as the filter `zminna_locales` leaves them.
     * `tagPreview()` takes one of them.
     * none before the end of `init`, which is reported
     *
     * @return list<SiteLocale>
     */
    public function locales(): array;
}
