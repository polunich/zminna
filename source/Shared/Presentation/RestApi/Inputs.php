<?php

declare(strict_types=1);

namespace Polunich\Zminna\Shared\Presentation\RestApi;

use Polunich\WpJsonApi\Endpoint\MetaBody;
use Polunich\WpJsonApi\Endpoint\Request;
use Polunich\Zminna\Shared\Domain\MessageValue;

/**
 * the inputs of a request of the REST API, of the types
 * that the codecs of its route give them
 *
 * @internal
 */
final class Inputs
{
    /**
     * the query parameter that holds the input of a `GET` route,
     * as `meta` of the body holds that of a `POST` route,
     * each member under the name that the service gives it.
     * JSON:API keeps a name of a-z alone, such as `source`,
     * for the query parameters that it may define itself,
     * but not for the members inside one
     */
    public const QUERY_PARAMETER = 'operationInput';

    /**
     * @throws \LogicException when the codec gave no string
     */
    public static function string(mixed $value): string
    {
        if (!is_string($value)) {
            self::refuse('string', $value);
        }

        return $value;
    }

    /**
     * @throws \LogicException when the codec gave no integer
     */
    public static function integer(mixed $value): int
    {
        if (!is_int($value)) {
            self::refuse('int', $value);
        }

        return $value;
    }

    /**
     * @throws \LogicException when the codec gave no boolean
     */
    public static function boolean(mixed $value): bool
    {
        if (!is_bool($value)) {
            self::refuse('bool', $value);
        }

        return $value;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     * @return T
     *
     * @throws \LogicException when the codec gave no object of the class
     */
    public static function instance(mixed $value, string $class): object
    {
        if (!$value instanceof $class) {
            self::refuse($class, $value);
        }

        return $value;
    }

    /**
     * @return array<mixed>
     *
     * @throws \LogicException when the codec gave no array
     */
    public static function array(mixed $value): array
    {
        if (!is_array($value)) {
            self::refuse('array', $value);
        }

        return $value;
    }

    /**
     * the members of the input in the query
     *
     * @return array<mixed>
     *
     * @throws \LogicException when the route reads no such parameter
     */
    public static function query(Request $request): array
    {
        return self::array(
            $request->queryParameters->get(self::QUERY_PARAMETER),
        );
    }

    /**
     * the members of the top-level `meta` of the body
     *
     * @return array<mixed>
     *
     * @throws \LogicException when the route reads no such body
     */
    public static function meta(Request $request): array
    {
        if (!$request->body instanceof MetaBody) {
            self::refuse(MetaBody::class, $request->body);
        }

        return self::array($request->body->value);
    }

    /**
     * @param string $type the type that the value must have,
     *        as `get_debug_type()` names it
     */
    private static function refuse(string $type, mixed $value): never
    {
        throw new \LogicException(sprintf(
            'the codec of the route must give a value of type %s, not %s.',
            json_encode($type, MessageValue::FLAGS),
            json_encode(get_debug_type($value), MessageValue::FLAGS),
        ));
    }
}
