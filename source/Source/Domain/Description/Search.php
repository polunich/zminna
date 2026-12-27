<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Domain\Description;

use Polunich\Zminna\Shared\Domain\MessageValue;
use Polunich\Zminna\Source\Domain\GrammarGuard;

/**
 * what an editor asks a source for:
 * the values of one of its parameters that match a search text.
 * a plugin builds one to ask for suggestions or to test its source
 *
 * @api
 */
final readonly class Search
{
    /**
     * the most values that a search asks for,
     * as the REST API of WordPress pages a collection
     * by at most 100 items (`per_page`)
     */
    public const MAX_COUNT = 100;

    /**
     * the values that a search asks for when it names no count,
     * as the REST API of WordPress pages a collection
     * by 10 items by default
     */
    public const DEFAULT_COUNT = 10;

    /**
     * @api
     *
     * @param string $parameter the name of the parameter
     *        whose values are searched
     * @param string $text the search text that the values match,
     *        as the author typed it
     * @param int $count the most values to give, from 1 to `MAX_COUNT`;
     *        `DEFAULT_COUNT` by default
     *
     * @throws \InvalidArgumentException when a source can get no argument
     *         of the name (`ArgumentSet`), or the count is out of its range
     */
    public function __construct(
        private string $parameter,
        private string $text,
        private int $count = self::DEFAULT_COUNT,
    ) {
        (new GrammarGuard())->requireArgumentName($parameter);

        if ($count < 1 || $count > self::MAX_COUNT) {
            throw new \InvalidArgumentException(sprintf(
                'a search asks for 1 to %s values, not %s.',
                json_encode(self::MAX_COUNT, MessageValue::FLAGS),
                json_encode($count, MessageValue::FLAGS),
            ));
        }
    }

    /**
     * the name of the parameter whose values are searched
     */
    public function parameter(): string
    {
        return $this->parameter;
    }

    /**
     * the search text that the values match, as the author typed it
     */
    public function text(): string
    {
        return $this->text;
    }

    /**
     * the most values to give
     */
    public function count(): int
    {
        return $this->count;
    }
}
