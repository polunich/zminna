<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Presentation\RestApi;

use Polunich\WpJsonApi\ApiBuilder;
use Polunich\WpJsonApi\Codec\EnumCodec;
use Polunich\WpJsonApi\Codec\ListCodec;
use Polunich\WpJsonApi\Codec\StringCodec;
use Polunich\WpJsonApi\Declaration\BodyShape;
use Polunich\WpJsonApi\Declaration\Endpoint;
use Polunich\WpJsonApi\Declaration\Implementation;
use Polunich\WpJsonApi\Declaration\ResponseShape;
use Polunich\WpJsonApi\Endpoint\Handler;
use Polunich\WpJsonApi\Endpoint\Request;
use Polunich\WpJsonApi\Endpoint\Response;
use Polunich\Zminna\Replacement\Application\Finding\FindTags;
use Polunich\Zminna\Replacement\Application\Report\Notification;
use Polunich\Zminna\Replacement\Application\Report\WrongUse;
use Polunich\Zminna\Replacement\Domain\Finding\PositionEncoding;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Shared\Presentation\RestApi\Inputs;
use Polunich\Zminna\Shared\Presentation\RestApi\Refusals;
use Polunich\Zminna\Shared\Presentation\RestApi\RequiredMembers;

/**
 * `POST /findings`, the route of `Zminna::findTags()`
 *
 * @internal
 */
final readonly class FindTagsHandler implements Handler
{
    /**
     * @param Refusals<WrongUse> $refusals
     */
    public function __construct(
        private FindTags $findTags,
        private Refusals $refusals,
    ) {}

    public static function addEndpoint(ApiBuilder $builder): Endpoint
    {
        return $builder
            ->post('/findings', Implementation::service(self::class))
            ->name('findTags')
            ->body(BodyShape::meta(RequiredMembers::codec([
                'text' => new StringCodec(),
                'textKind' => new EnumCodec(TextKind::class),
                'positionEncoding' => new EnumCodec(PositionEncoding::class),
            ])))
            ->responds(ResponseShape::meta(RequiredMembers::codec([
                'findings' => new ListCodec(Members::findingCodec()),
            ])))
            ->tag('replacements')
            ->description(
                'the tags of a text in the order of the text, each with its bounds in the units of the position encoding, the end exclusive, and with what the page does with it; and each text that starts as a tag and is none, with its defect, which stands at its end. no source is read.',
            );
    }

    public function handle(Request $request): Response
    {
        $meta = Inputs::meta($request);
        $notification = new Notification();
        $findings = ($this->findTags)(
            Inputs::string($meta['text'] ?? null),
            Inputs::instance($meta['textKind'] ?? null, TextKind::class),
            Inputs::instance(
                $meta['positionEncoding'] ?? null,
                PositionEncoding::class,
            ),
            $notification,
        );
        $this->refusals->refuseWrongBody($notification, []);

        return Response::meta([
            'findings' => array_map(Members::finding(...), $findings),
        ]);
    }
}
