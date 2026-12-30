<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\Report;

use Polunich\Zminna\Shared\Application\Report\Failure as SharedFailure;

/**
 * a failure of a listener, a source or a formatter, of the database,
 * or of the data of locales that the built-in formatters take.
 * each case names the arguments that come with it, in their order
 *
 * @internal
 */
enum Failure implements SharedFailure
{
    /**
     * a listener of `zminna_register` threw;
     * the type of what it threw, and its message
     */
    case ListenerThrew;

    /** a source threw; the type of what it threw, and its message */
    case SourceThrew;

    /** a source gave a key of request data that is no string; none */
    case SourceGaveWrongKeys;

    /**
     * a source returned no list of one result for each argument set;
     * the number of argument sets
     */
    case SourceGaveWrongResults;

    /** a source gave a reason that a source may not give; its value */
    case SourceGaveReservedReason;

    /** a source gave a value that is no well-formed UTF-8; none */
    case SourceGaveNonUtf8Value;

    /**
     * a read of tags led to a read of the same tags,
     * as a source or a filter showed a text that holds them; the tags
     */
    case ReadLedToItself;

    /** a formatter threw; the type of what it threw, and its message */
    case FormatterThrew;

    /** a formatter declared a type that is no class and no interface; none */
    case FormatterGaveWrongTypes;

    /** a formatter returned a typed value, which a source alone gives; none */
    case FormatterGaveTypedValue;

    /** a formatter gave a reason that a formatter may not give; its value */
    case FormatterGaveReservedReason;

    /** a formatter gave a text that is no well-formed UTF-8; none */
    case FormatterGaveNonUtf8Text;

    /**
     * a source threw when it described itself;
     * the type of what it threw, and its message
     */
    case SourceThrewInDescription;

    /**
     * a source described a parameter whose name the grammar reserves,
     * so that no tag gives the source an argument of it; the name
     */
    case SourceDescribedReservedParameter;

    /**
     * a source threw when it searched the values of a parameter;
     * the type of what it threw, and its message
     */
    case SourceThrewInSearch;

    /**
     * a source returned a suggestion that is no choice,
     * or more of them than the search asks for; the number that it asks for
     */
    case SourceGaveWrongSuggestions;

    /**
     * the database failed at a read of the objects that a change reaches;
     * its message
     */
    case DatabaseFailed;

    /**
     * values show without their translations:
     * the database failed at a read of the objects that translate others;
     * the name of the source, and the message of the database
     */
    case TranslationsUnread;

    /**
     * numbers and dates show as in the locale of WordPress:
     * WordPress did not load their locale for the request,
     * and ICU gives no data for it;
     * their locale and the locale of WordPress
     */
    case NumbersAndDatesFellBack;

    /**
     * the numbering system that a locale names does not serve:
     * it has no digits, and numbers show in the default one of the locale,
     * or ICU does not know it, and dates do as well;
     * the locale, and the locale without the system that it names
     */
    case NumberingSystemFellBack;

    /**
     * money shows as the number and the code of its currency,
     * for want of the data of ICU; its locale
     */
    case MoneyFellBack;

    public function allowsValues(): bool
    {
        return match ($this) {
            self::TranslationsUnread,
            self::NumbersAndDatesFellBack,
            self::NumberingSystemFellBack,
            self::MoneyFellBack => true,
            default => false,
        };
    }
}
