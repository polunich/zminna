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
use Polunich\Zminna\Source\Application\Editor\ListFormatters;
use Polunich\Zminna\Source\Application\Report\Notification;
use Polunich\Zminna\Source\Application\Report\WrongUse;

/**
 * `GET /formatters`, the route of `Zminna::formatters()`
 *
 * @internal
 */
final readonly class ListFormattersHandler implements Handler
{
    /**
     * @param Refusals<WrongUse> $refusals
     */
    public function __construct(
        private ListFormatters $listFormatters,
        private Refusals $refusals,
    ) {}

    public static function addEndpoint(ApiBuilder $builder): Endpoint
    {
        return $builder
            ->get('/formatters', Implementation::service(self::class))
            ->name('formatters')
            ->responds(ResponseShape::meta(RequiredMembers::codec([
                'formatters' => new ListCodec(Members::formatterCodec()),
            ])))
            ->tag('formatters')
            ->description(
                'the built-in formatters, then the custom ones, as the filter `zminna_formatters` leaves them, each with its description.',
            );
    }

    public function handle(Request $request): Response
    {
        $notification = new Notification();
        $formatters = ($this->listFormatters)($notification);
        $this->refusals->refuseWrongQuery($notification, []);

        return Response::meta([
            'formatters' => array_map(Members::formatter(...), $formatters),
        ]);
    }
}
