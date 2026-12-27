<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\Report;

use Polunich\Zminna\Shared\Application\Report\WrongUse as SharedWrongUse;

/**
 * a wrong use of the hooks or the operations of the sources.
 * each case names the arguments that come with it, in their order
 *
 * @internal
 */
enum WrongUse: string implements SharedWrongUse
{
    /**
     * a source or a formatter is needed before the end of the action `init`;
     * no arguments
     */
    case EarlyRead = 'early_read';

    /**
     * a source is registered outside the action `zminna_register`;
     * the type of the source
     */
    case LateSourceRegistration = 'late_source_registration';

    /**
     * a source is registered under a name that no custom one may have;
     * the type of the source and the name
     */
    case InvalidCustomSourceName = 'invalid_custom_source_name';

    /**
     * a source has a name already registered;
     * its type, the name and the type of the source that has it
     */
    case TakenSourceName = 'taken_source_name';

    /**
     * a formatter is registered outside the action `zminna_register`;
     * the type of the formatter
     */
    case LateFormatterRegistration = 'late_formatter_registration';

    /**
     * a formatter is registered under a name that no custom one may have;
     * the type of the formatter and the name
     */
    case InvalidCustomFormatterName = 'invalid_custom_formatter_name';

    /**
     * a formatter has a name already registered;
     * its type, the name and the type of the formatter that has it
     */
    case TakenFormatterName = 'taken_formatter_name';

    /** the filter `zminna_formatters` returned no array; its type */
    case NonArrayFormatters = 'non_array_formatters';

    /**
     * the filter `zminna_formatters` returned an entry that is no formatter;
     * its type
     */
    case InvalidFormattersEntry = 'invalid_formatters_entry';

    /**
     * the filter `zminna_formatters` returned a formatter
     * with a name that no formatter may have; its type and its name
     */
    case InvalidFormattersEntryName = 'invalid_formatters_entry_name';

    /**
     * the filter `zminna_formatters` returned a formatter
     * with the name of one before it; its type and its name
     */
    case RepeatedFormattersEntry = 'repeated_formatters_entry';

    /** the filter `zminna_value_text` returned no string; its type */
    case NonStringValueText = 'non_string_value_text';

    /**
     * the filter `zminna_value_text` returned a string
     * that is no well-formed UTF-8; no arguments
     */
    case NonUtf8ValueText = 'non_utf8_value_text';

    /** the filter `zminna_request_data` returned no array; its type */
    case NonArrayRequestData = 'non_array_request_data';

    /**
     * an entry of the request data is not a scalar under a string key;
     * the type of the value, the type of the key,
     * and the key as JSON writes it
     */
    case InvalidRequestDataEntry = 'invalid_request_data_entry';

    /**
     * the request data of a preview have a key that is no string;
     * the key as JSON writes it
     */
    case NonStringRequestDataKey = 'non_string_request_data_key';

    /**
     * the request data of a preview have a value that is no scalar;
     * its key as JSON writes it, and its type
     */
    case NonScalarRequestDataValue = 'non_scalar_request_data_value';

    /** no source may have the name that an operation gives; the name */
    case InvalidSourceName = 'invalid_source_name';

    /**
     * the argument sets of a change hold an entry that is no argument set;
     * its type and its key as JSON writes it
     */
    case InvalidArgumentSetsEntry = 'invalid_argument_sets_entry';

    /**
     * the filter `zminna_is_object_value_readable` returned no boolean;
     * its type
     */
    case NonBooleanIsObjectValueReadable
        = 'non_boolean_is_object_value_readable';

    /**
     * a search of suggestions names a source that is not registered;
     * the name
     */
    case SourceNotRegistered = 'source_not_registered';

    /** no formatter may have the name that an operation gives; the name */
    case InvalidFormatterName = 'invalid_formatter_name';

    /**
     * an operation is given an argument of a name outside the grammar,
     * or of a reserved one; the name
     */
    case InvalidArgumentName = 'invalid_argument_name';

    /**
     * an operation is given an argument that is no string;
     * its name and its type
     */
    case NonStringArgument = 'non_string_argument';

    /**
     * an operation is given an argument whose value is outside the grammar;
     * its name and its value
     */
    case InvalidArgumentValue = 'invalid_argument_value';

    /**
     * a tag to write has an argument of its formatter
     * of a name outside the grammar; the name without the prefix `format_`
     */
    case InvalidFormatArgumentName = 'invalid_format_argument_name';

    /**
     * a tag to write has an argument of its formatter that is no string;
     * its name and its type
     */
    case NonStringFormatArgument = 'non_string_format_argument';

    /**
     * a tag to write has an argument of its formatter
     * whose value is outside the grammar; its name and its value
     */
    case InvalidFormatArgumentValue = 'invalid_format_argument_value';

    /**
     * a preview is given a text that is not exactly one self-closing
     * or opening tag, and is no `DefectiveTag`; the text
     */
    case NoTag = 'no_tag';

    /**
     * a preview is given a text that starts as a tag and is none;
     * the text and its defect
     */
    case DefectiveTag = 'defective_tag';

    /**
     * a preview names a locale that is none of the locales of the site,
     * by a code of another locale or a text that is no locale code;
     * the text and the codes of the locales of the site
     */
    case UnknownLocale = 'unknown_locale';

    public function code(): string
    {
        return $this->value;
    }
}
