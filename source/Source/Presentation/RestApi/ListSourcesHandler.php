<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Presentation\RestApi;

use Polunich\WpJsonApi\ApiBuilder;
use Polunich\WpJsonApi\Codec\ListCodec;
use Polunich\WpJsonApi\Declaration\Endpoint;
use Polunich\WpJsonApi\Declaration\Implementation;
use Polunich\WpJsonApi\Declaration\ResponseShape;
use Polunich\WpJsonApi\Endpoint\Handler;
use Polunich\WpJsonApi\Endpoint\Request;
use Polunich\WpJsonApi\Endpoint\Response;
use Polunich\Zminna\Shared\Presentation\RestApi\Refusals;
use Polunich\Zminna\Shared\Presentation\RestApi\RequiredMembers;
use Polunich\Zminna\Source\Application\Editor\ListSources;
use Polunich\Zminna\Source\Application\Report\Notification;
use Polunich\Zminna\Source\Application\Report\WrongUse;

/**
 * `GET /sources`, the route of `Zminna::sources()`
 *
 * @internal
 */
final readonly class ListSourcesHandler implements Handler
{
    /**
     * @param Refusals<WrongUse> $refusals
     */
    public function __construct(
        private ListSources $listSources,
        private Refusals $refusals,
    ) {}

    public static function addEndpoint(ApiBuilder $builder): Endpoint
    {
        return $builder
            ->get('/sources', Implementation::service(self::class))
            ->name('sources')
            ->responds(ResponseShape::meta(RequiredMembers::codec([
                'sources' => new ListCodec(Members::sourceCodec()),
            ])))
            ->tag('sources')
            ->description(
                'the built-in sources, then the custom ones in the order of their registration: the description of each, or null where it gives no valid one, the keys of its request data, which a preview of its tags needs, and whether it finds the values of its parameters that match a search text.',
            );
    }

    public function handle(Request $request): Response
    {
        $notification = new Notification();
        $sources = ($this->listSources)($notification);
        $this->refusals->refuseWrongQuery($notification, []);

        return Response::meta([
            'sources' => array_map(Members::source(...), $sources),
        ]);
    }
}
