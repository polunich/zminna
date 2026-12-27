<?php

declare(strict_types=1);

namespace Polunich\Zminna\Shared\Presentation\RestApi;

use Polunich\WpJsonApi\Codec\Codec;
use Polunich\WpJsonApi\Codec\ObjectCodec;

/**
 * makes the codec of an object of the REST API whose every member is required
 *
 * @internal
 */
final class RequiredMembers
{
    /**
     * @param array<string, Codec<mixed>> $codecs by the name of the member
     */
    public static function codec(array $codecs): ObjectCodec
    {
        return new ObjectCodec($codecs, array_keys($codecs));
    }
}
