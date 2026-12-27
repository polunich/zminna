<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Domain\Lookup;

/**
 * why a tag has no value.
 * a later minor release may add a case,
 * so code that matches on a reason handles one it does not know
 *
 * @api
 */
enum Reason: string
{
    /**
     * the source does not read the arguments of the tag,
     * or the formatter does not take its arguments;
     * or a tag has arguments of a formatter for a text and names no formatter
     */
    case ArgumentsInvalid = 'arguments_invalid';

    /** no object has the ID or the name that the arguments give */
    case ObjectNotFound = 'object_not_found';

    /** the object has no value under the name that the arguments give */
    case ValueNotFound = 'value_not_found';

    /** the value exists, and the source refuses to give it */
    case ValueRefused = 'value_refused';

    /** no request data are given under a key the source needs */
    case RequestDataMissing = 'request_data_missing';

    /**
     * the source threw or returned no result of its contract,
     * or the tag stands in a text that is shown while the tag is read
     */
    case SourceFailed = 'source_failed';

    /**
     * no source is registered under the name of the tag.
     * neither a source nor a formatter gives it
     */
    case SourceNotRegistered = 'source_not_registered';

    /**
     * no formatter is registered under the name that the tag gives.
     * neither a source nor a formatter gives it
     */
    case FormatterNotRegistered = 'formatter_not_registered';

    /**
     * no formatter takes the value: none declares the type of a typed value,
     * or the formatter of the tag does not take it or cannot read it.
     * a formatter may give it, a source does not
     */
    case ValueNotFormatted = 'value_not_formatted';

    /**
     * the formatter threw, declared a type that is no class and no interface,
     * or returned no result of the contract.
     * neither a source nor a formatter gives it
     */
    case FormatterFailed = 'formatter_failed';

    /**
     * whether a source may give the reason
     *
     * @internal
     */
    public function canComeFromSource(): bool
    {
        return match ($this) {
            self::ArgumentsInvalid,
            self::ObjectNotFound,
            self::ValueNotFound,
            self::ValueRefused,
            self::RequestDataMissing,
            self::SourceFailed => true,
            self::SourceNotRegistered,
            self::FormatterNotRegistered,
            self::ValueNotFormatted,
            self::FormatterFailed => false,
        };
    }

    /**
     * whether a formatter may give the reason:
     * any that a source may, and that it cannot read the value
     *
     * @internal
     */
    public function canComeFromFormatter(): bool
    {
        return $this === self::ValueNotFormatted
            || $this->canComeFromSource();
    }
}
