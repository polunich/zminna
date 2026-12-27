<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Presentation\RestApi;

use Polunich\WpJsonApi\ApiBuilder;
use Polunich\WpJsonApi\Codec\ListCodec;
use Polunich\WpJsonApi\Codec\StringCodec;
use Polunich\WpJsonApi\Declaration\Endpoint;
use Polunich\WpJsonApi\Declaration\Implementation;
use Polunich\WpJsonApi\Declaration\ResponseShape;
use Polunich\WpJsonApi\Endpoint\Handler;
use Polunich\WpJsonApi\Endpoint\Request;
use Polunich\WpJsonApi\Endpoint\Response;
use Polunich\Zminna\Replacement\Application\Report\Notification;
use Polunich\Zminna\Replacement\Application\Report\WrongUse;
use Polunich\Zminna\Replacement\Application\TextSink\ListTextAttributes;
use Polunich\Zminna\Shared\Presentation\RestApi\Refusals;
use Polunich\Zminna\Shared\Presentation\RestApi\RequiredMembers;

/**
 * `GET /text-attributes`, the route of `Zminna::textAttributes()`
 *
 * @internal
 */
final readonly class ListTextAttributesHandler implements Handler
{
    /**
     * @param Refusals<WrongUse> $refusals
     */
    public function __construct(
        private ListTextAttributes $listTextAttributes,
        private Refusals $refusals,
    ) {}

    public static function addEndpoint(ApiBuilder $builder): Endpoint
    {
        return $builder
            ->get('/text-attributes', Implementation::service(self::class))
            ->name('textAttributes')
            ->responds(ResponseShape::meta(RequiredMembers::codec([
                'textAttributes' => new ListCodec(new StringCodec()),
            ])))
            ->tag('replacements')
            ->description(
                'the attributes of an element whose quoted value shows the value of a tag, in lower case, as the site narrowed them.',
            );
    }

    public function handle(Request $request): Response
    {
        $notification = new Notification();
        $names = ($this->listTextAttributes)($notification);
        $this->refusals->refuseWrongQuery($notification, []);

        return Response::meta(['textAttributes' => $names]);
    }
}
