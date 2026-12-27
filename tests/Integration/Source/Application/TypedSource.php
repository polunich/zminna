<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Application;

use Polunich\Zminna\Source\Application\Source;
use Polunich\Zminna\Source\Domain\Formatting\Decimal;
use Polunich\Zminna\Source\Domain\Formatting\Money;
use Polunich\Zminna\Source\Domain\Lookup\ArgumentSet;
use Polunich\Zminna\Source\Domain\Lookup\Lookup;
use Polunich\Zminna\Source\Domain\Lookup\Reason;
use Polunich\Zminna\Source\Domain\Lookup\Result;

/**
 * gives a typed value by the argument `kind`:
 * `number` 1234.5, `money` 1234.5 US dollars,
 * and `date` the noon of 2026-03-01 in UTC
 */
final class TypedSource implements Source
{
    public const NAME = 'zminna-test/typed';

    public function name(): string
    {
        return self::NAME;
    }

    /**
     * @return list<string>
     */
    public function requestDataKeys(): array
    {
        return [];
    }

    /**
     * @return list<Result>
     */
    public function results(Lookup $lookup): array
    {
        return array_map(
            static fn(ArgumentSet $argumentSet): Result => match (
                $argumentSet->get('kind')
            ) {
                'number' => Result::withTypedValue(new Decimal('1234.5')),
                'money' => Result::withTypedValue(
                    new Money(new Decimal('1234.5'), 'USD'),
                ),
                'date' => Result::withTypedValue(new \DateTimeImmutable(
                    '2026-03-01 12:00:00',
                    new \DateTimeZone('UTC'),
                )),
                default => Result::withoutValue(Reason::ValueNotFound),
            },
            $lookup->argumentSets(),
        );
    }

    /**
     * the self-closing tag of the kind, with the words after it in the tag,
     * such as a formatter and its arguments
     */
    public static function tag(string $kind, string $words = ''): string
    {
        return '((zminna source=' . self::NAME . ' kind=' . $kind
            . ($words === '' ? '' : ' ' . $words) . ' /))';
    }
}
