<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Presentation\RestApi;

use Polunich\WpJsonApi\Codec\EnumCodec;
use Polunich\WpJsonApi\Codec\MapCodec;
use Polunich\WpJsonApi\Codec\ObjectCodec;
use Polunich\WpJsonApi\Declaration\BodyShape;
use Polunich\WpJsonApi\Declaration\ResponseShape;
use Polunich\WpJsonApi\Endpoint\Request;
use Polunich\WpJsonApi\Endpoint\Response;
use Polunich\Zminna\Replacement\Application\Report\Notification;
use Polunich\Zminna\Replacement\Application\Report\WrongUse;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Shared\Presentation\RestApi\Inputs;
use Polunich\Zminna\Shared\Presentation\RestApi\Refusals;
use Polunich\Zminna\Shared\Presentation\RestApi\RequiredMembers;

/**
 * what the routes that replace in data share:
 * the body, the response, the way from one to the other,
 * and the member of the body that each wrong use points at
 *
 * @internal
 */
final class DataEndpoint
{
    /**
     * the data of a request is JSON, which holds no opaque value
     * and nothing inside itself, so only the text kinds can be wrong
     */
    private const POINTERS = [
        WrongUse::InvalidTextKindsEntry->name => '/meta/textKinds',
        WrongUse::UnsupportedQuery->name => '/meta/textKinds',
        WrongUse::ConflictingTextKinds->name => '/meta/textKinds',
    ];

    public static function bodyShape(): BodyShape
    {
        return BodyShape::meta(new ObjectCodec(
            [
                'data' => new DataCodec(),
                'textKind' => new EnumCodec(TextKind::class),
                'textKinds' => new MapCodec(new EnumCodec(TextKind::class)),
            ],
            ['data'],
        ));
    }

    public static function responseShape(): ResponseShape
    {
        return ResponseShape::meta(RequiredMembers::codec([
            'data' => new DataCodec(),
        ]));
    }

    /**
     * the response with the data of the request as the use case gives it
     *
     * @param \Closure(mixed, Notification, TextKind, array<mixed>): mixed $replace
     * @param Refusals<WrongUse> $refusals
     */
    public static function respond(
        Request $request,
        \Closure $replace,
        Refusals $refusals,
    ): Response {
        $meta = Inputs::meta($request);
        $notification = new Notification();
        $replaced = $replace(
            $meta['data'] ?? null,
            $notification,
            Inputs::instance(
                $meta['textKind'] ?? TextKind::DEFAULT,
                TextKind::class,
            ),
            Inputs::array($meta['textKinds'] ?? []),
        );
        $refusals->refuseWrongBody($notification, self::POINTERS);

        return Response::meta(['data' => $replaced]);
    }
}
