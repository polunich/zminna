<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\Reading;

use Polunich\Zminna\Shared\Application\RecursionGuard;
use Polunich\Zminna\Shared\Domain\MessageValue;
use Polunich\Zminna\Source\Application\Hooks;
use Polunich\Zminna\Source\Application\Report\WrongUse;
use Polunich\Zminna\Source\Application\Report\WrongUseReports;

/**
 * the request data:
 * the query parameters of the request that the visitor made,
 * as the filter `zminna_request_data` gives them,
 * read once, when a source first needs them
 *
 * @internal
 */
final class RequestData
{
    /**
     * the request data as the filter gives them,
     * or null before the first read ends
     *
     * @var array<string, scalar>|null
     */
    private ?array $values = null;

    private readonly RecursionGuard $recursionGuard;

    public function __construct(
        private readonly ServedRequest $servedRequest,
        private readonly Hooks $hooks,
        private readonly WrongUseReports $wrongUseReports,
    ) {
        $this->recursionGuard = new RecursionGuard();
    }

    /**
     * the request data, without the entries of a wrong type.
     * a callback of the filter that shows a tag whose source needs them
     * gets the query parameters, so that the filter runs once
     *
     * @return array<string, scalar>
     */
    public function values(): array
    {
        return $this->values ?? $this->recursionGuard->call(
            'filter',
            $this->read(...),
            $this->servedRequest->queryParameters(...),
        );
    }

    /**
     * the request data, kept once the filter ends without an exception
     *
     * @return array<string, scalar>
     */
    private function read(): array
    {
        $this->values = $this->filtered();

        return $this->values;
    }

    /**
     * what the filter gives for the query parameters
     *
     * @return array<string, scalar>
     */
    private function filtered(): array
    {
        $given = $this->hooks->requestData(
            $this->servedRequest->queryParameters(),
        );

        if (!is_array($given)) {
            $this->wrongUseReports->report(
                __METHOD__,
                WrongUse::NonArrayRequestData,
                get_debug_type($given),
            );

            return [];
        }

        $values = [];

        foreach ($given as $key => $value) {
            if (!is_string($key) || !is_scalar($value)) {
                $this->wrongUseReports->report(
                    __METHOD__,
                    WrongUse::InvalidRequestDataEntry,
                    get_debug_type($value),
                    get_debug_type($key),
                    json_encode($key, MessageValue::FLAGS),
                );

                continue;
            }

            $values[$key] = $value;
        }

        return $values;
    }
}
