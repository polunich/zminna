<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Application;

use Polunich\Zminna\Source\Application\Source;
use Polunich\Zminna\Source\Domain\Lookup\ArgumentSet;
use Polunich\Zminna\Source\Domain\Lookup\Lookup;
use Polunich\Zminna\Source\Domain\Lookup\Reason;
use Polunich\Zminna\Source\Domain\Lookup\Result;

/**
 * gives the values of a map by the argument `key`,
 * and records the keys of each lookup it gets
 */
final class InMemorySource implements Source
{
    public const NAME = 'zminna-test/values';

    /**
     * @var list<list<string>>
     */
    public array $lookups = [];

    /**
     * @param array<string, string> $values
     */
    public function __construct(private readonly array $values) {}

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
        $keys = array_map(
            static fn(ArgumentSet $argumentSet): string
                => $argumentSet->get('key') ?? '',
            $lookup->argumentSets(),
        );
        $this->lookups[] = $keys;

        return array_map(
            fn(string $key): Result => isset($this->values[$key])
                ? Result::withValue($this->values[$key])
                : Result::withoutValue(Reason::ValueNotFound),
            $keys,
        );
    }

    /**
     * the self-closing tag of the key
     */
    public static function tag(string $key): string
    {
        return '((zminna source=' . self::NAME . ' key=' . $key . ' /))';
    }

    /**
     * the tag of the key that opens a fallback
     */
    public static function openingTag(string $key): string
    {
        return '((zminna source=' . self::NAME . ' key=' . $key . '))';
    }

    /**
     * the tag of the key with the fallback
     */
    public static function withFallback(string $key, string $fallback): string
    {
        return self::openingTag($key) . $fallback . '((/zminna))';
    }
}
