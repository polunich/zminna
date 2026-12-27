<?php

declare(strict_types=1);

namespace Polunich\Zminna\Shared\Domain;

/**
 * how a value stands in the message of an exception
 * and in a report of a wrong use:
 * as JSON, with `<`, `>`, `&`, `'` and `"` as escapes,
 * so that no value adds markup to a page that prints the message,
 * and with invalid UTF-8 as U+FFFD.
 * the values are strings and integers, which JSON always encodes.
 *
 * each message calls `json_encode()` where it builds the exception:
 * the check of escaping that the plugin directory runs on a submission
 * reads the arguments of the exception in the `throw` statement,
 * and takes `json_encode()` as escaping
 *
 * @internal
 */
final class MessageValue
{
    /** the flags of `json_encode()` for a value in a message */
    public const FLAGS = JSON_HEX_TAG
        | JSON_HEX_AMP
        | JSON_HEX_APOS
        | JSON_HEX_QUOT
        | JSON_INVALID_UTF8_SUBSTITUTE
        | JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
        | JSON_THROW_ON_ERROR;
}
