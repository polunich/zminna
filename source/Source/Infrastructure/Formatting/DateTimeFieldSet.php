<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Infrastructure\Formatting;

/**
 * the part of a date that a formatter shows:
 * the day, the time of the day, or both.
 * the value of a case is the name of the formatter in a tag
 *
 * @internal
 */
enum DateTimeFieldSet: string
{
    case Date = 'date';

    case Time = 'time';

    case DateAndTime = 'datetime';
}
