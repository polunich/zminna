<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Presentation\RestApi;

use Polunich\WpJsonApi\Codec\Codec;
use Polunich\WpJsonApi\Codec\Pointer;
use Polunich\WpJsonApi\Codec\Schema\Schema;
use Polunich\WpJsonApi\Codec\VisibilityFilter;
use Polunich\Zminna\Replacement\Domain\JsonPath\QueryArgument\QueryArgument;
use Polunich\Zminna\Shared\Domain\MessageValue;

/**
 * data as JSON holds it: any value, with an object as a `stdClass`.
 * it declares no part of its own, so the visibility filter hides none
 *
 * @implements Codec<mixed>
 *
 * @internal
 */
final readonly class DataCodec implements Codec
{
    public function decode(
        mixed $input,
        Pointer $pointer,
        ?VisibilityFilter $visibilityFilter = null,
    ): mixed {
        return $input;
    }

    /**
     * @throws \InvalidArgumentException for data that holds a value
     *         that JSON does not hold: an object that is no `stdClass`,
     *         a resource, or an array or a `stdClass` inside itself
     */
    public function encode(mixed $value): mixed
    {
        $leaves = (new QueryArgument($value))->stringsAndUnreadValues();

        foreach ($leaves as [$location, $leaf]) {
            if (is_string($leaf)) {
                continue;
            }

            throw new \InvalidArgumentException(sprintf(
                'data must hold only values as JSON holds them, but holds a value of type %s at %s.',
                json_encode(get_debug_type($leaf), MessageValue::FLAGS),
                json_encode($location->normalizedPath(), MessageValue::FLAGS),
            ));
        }

        return $value;
    }

    public function schema(?VisibilityFilter $visibilityFilter = null): Schema
    {
        return new Schema();
    }
}
