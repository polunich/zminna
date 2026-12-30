<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Domain\Lookup;

use Polunich\Zminna\Locale\Domain\PageLocale;
use Polunich\Zminna\Shared\Domain\MessageValue;

/**
 * what the value of a tag depends on beyond its arguments:
 * the locale that the page is shown in, and the request data,
 * such as the query parameters of the request that the visitor made
 *
 * @api
 */
final readonly class Context
{
    /**
     * @api
     *
     * @param PageLocale $pageLocale the locale that the page is shown in,
     *        with whether WordPress loaded it for the request
     * @param array<string, scalar> $requestData the request data
     *        under their keys
     *
     * @throws \InvalidArgumentException when the request data
     *         are not scalars under string keys
     */
    public function __construct(
        private PageLocale $pageLocale,
        private array $requestData = [],
    ) {
        foreach ($requestData as $key => $value) {
            if (!is_string($key) || !is_scalar($value)) {
                throw new \InvalidArgumentException(sprintf(
                    'the request data hold a value of type %s under the %s key %s. each value must be a scalar under a string key.',
                    json_encode(get_debug_type($value), MessageValue::FLAGS),
                    json_encode(get_debug_type($key), MessageValue::FLAGS),
                    json_encode($key, MessageValue::FLAGS),
                ));
            }
        }
    }

    /**
     * the locale that the page is shown in,
     * with whether WordPress loaded it for the request
     */
    public function pageLocale(): PageLocale
    {
        return $this->pageLocale;
    }

    /**
     * the request data under their keys
     *
     * @return array<string, scalar>
     */
    public function requestData(): array
    {
        return $this->requestData;
    }
}
