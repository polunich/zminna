<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application;

use Polunich\Zminna\Shared\Domain\MessageValue;
use Polunich\Zminna\Source\Application\Report\Notification;
use Polunich\Zminna\Source\Application\Report\WrongUse;
use Polunich\Zminna\Tag\Domain\Grammar;

/**
 * checks the entries that a caller gives under names
 * before an object of the domain is built of them,
 * whose constructor refuses the first wrong entry alone:
 * each wrong one goes to the notification
 *
 * @internal
 */
final readonly class InputCheck
{
    private Grammar $grammar;

    public function __construct()
    {
        $this->grammar = new Grammar();
    }

    /**
     * checks the name of an argument of a source
     */
    public function checkArgumentName(
        string $name,
        Notification $notification,
    ): void {
        if (!$this->grammar->acceptsSourceArgumentName($name)) {
            $notification->add(WrongUse::InvalidArgumentName, $name);
        }
    }

    /**
     * the arguments that a source may get, by name
     *
     * @param array<mixed> $arguments
     *
     * @return array<string, string>
     */
    public function arguments(
        array $arguments,
        Notification $notification,
    ): array {
        return $this->accepted(
            $arguments,
            $this->grammar->acceptsSourceArgumentName(...),
            WrongUse::InvalidArgumentName,
            WrongUse::NonStringArgument,
            WrongUse::InvalidArgumentValue,
            $notification,
        );
    }

    /**
     * the arguments that a formatter may get,
     * by their names without the prefix `format_`
     *
     * @param array<mixed> $arguments
     *
     * @return array<string, string>
     */
    public function formatArguments(
        array $arguments,
        Notification $notification,
    ): array {
        return $this->accepted(
            $arguments,
            $this->grammar->acceptsArgumentName(...),
            WrongUse::InvalidFormatArgumentName,
            WrongUse::NonStringFormatArgument,
            WrongUse::InvalidFormatArgumentValue,
            $notification,
        );
    }

    /**
     * the request data that a source may get, scalars under string keys:
     * PHP turns a string key such as `7` into an integer
     *
     * @param array<mixed> $requestData
     *
     * @return array<string, scalar>
     */
    public function requestData(
        array $requestData,
        Notification $notification,
    ): array {
        $accepted = [];

        foreach ($requestData as $key => $value) {
            if (!is_string($key)) {
                $notification->add(
                    WrongUse::NonStringRequestDataKey,
                    json_encode($key, MessageValue::FLAGS),
                );
            } elseif (!is_scalar($value)) {
                $notification->add(
                    WrongUse::NonScalarRequestDataValue,
                    json_encode($key, MessageValue::FLAGS),
                    get_debug_type($value),
                );
            } else {
                $accepted[$key] = $value;
            }
        }

        return $accepted;
    }

    /**
     * the entries that a tag can hold;
     * each other one goes to the notification,
     * as the first of the three cases that it meets
     *
     * @param array<mixed> $entries
     * @param \Closure(string): bool $acceptsName
     *
     * @return array<string, string>
     */
    private function accepted(
        array $entries,
        \Closure $acceptsName,
        WrongUse $wrongName,
        WrongUse $nonString,
        WrongUse $wrongValue,
        Notification $notification,
    ): array {
        $accepted = [];

        foreach ($entries as $key => $value) {
            $name = (string) $key;

            if (!$acceptsName($name)) {
                $notification->add($wrongName, $name);
            } elseif (!is_string($value)) {
                $notification->add($nonString, $name, get_debug_type($value));
            } elseif (!$this->grammar->acceptsValue($value)) {
                $notification->add($wrongValue, $name, $value);
            } else {
                $accepted[$name] = $value;
            }
        }

        return $accepted;
    }
}
