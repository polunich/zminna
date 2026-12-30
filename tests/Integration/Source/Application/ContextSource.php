<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Application;

use Polunich\Zminna\Source\Application\Source;
use Polunich\Zminna\Source\Domain\Lookup\Lookup;
use Polunich\Zminna\Source\Domain\Lookup\Result;

/**
 * gives, for every argument set, the request data under `status`
 * and the identifier of the locale of its lookup, joined by a space
 */
final class ContextSource implements Source
{
    public const NAME = 'zminna-test/context';

    public const TAG = '((zminna source=' . self::NAME . ' /))';

    public function name(): string
    {
        return self::NAME;
    }

    /**
     * @return list<string>
     */
    public function requestDataKeys(): array
    {
        return ['status'];
    }

    /**
     * @return list<Result>
     */
    public function results(Lookup $lookup): array
    {
        $value = $lookup->requestData()['status'] . ' '
            . $lookup->pageLocale()->locale()->identifier();

        return array_fill(
            0,
            count($lookup->argumentSets()),
            Result::withValue($value),
        );
    }
}
