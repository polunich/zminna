<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Domain\Formatting;

/**
 * how a number is rounded to fewer decimals
 * when it lies halfway between the two numbers it can round to,
 * as the modes of `round()` of PHP do.
 * a number that lies nearer to one of them rounds to it in every mode
 *
 * @api
 */
enum RoundingMode: string
{
    /** away from zero: 2.345 to 2.35, -2.345 to -2.35 */
    case HalfAwayFromZero = 'half_away_from_zero';

    /** toward zero: 2.345 to 2.34, -2.345 to -2.34 */
    case HalfTowardsZero = 'half_towards_zero';

    /** to an even last digit: 2.345 to 2.34, 2.355 to 2.36 */
    case HalfEven = 'half_even';

    /** to an odd last digit: 2.345 to 2.35, 2.355 to 2.35 */
    case HalfOdd = 'half_odd';
}
