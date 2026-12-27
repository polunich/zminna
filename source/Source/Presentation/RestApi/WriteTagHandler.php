<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Presentation\RestApi;

use Polunich\WpJsonApi\ApiBuilder;
use Polunich\WpJsonApi\Codec\BooleanCodec;
use Polunich\WpJsonApi\Codec\MapCodec;
use Polunich\WpJsonApi\Codec\ObjectCodec;
use Polunich\WpJsonApi\Codec\StringCodec;
use Polunich\WpJsonApi\Declaration\Endpoint;
use Polunich\WpJsonApi\Declaration\Implementation;
use Polunich\WpJsonApi\Declaration\ResponseShape;
use Polunich\WpJsonApi\Endpoint\Handler;
use Polunich\WpJsonApi\Endpoint\Request;
use Polunich\WpJsonApi\Endpoint\Response;
use Polunich\Zminna\Shared\Presentation\RestApi\Inputs;
use Polunich\Zminna\Shared\Presentation\RestApi\Refusals;
use Polunich\Zminna\Shared\Presentation\RestApi\RequiredMembers;
use Polunich\Zminna\Source\Application\Editor\WriteTag;
use Polunich\Zminna\Source\Application\Report\Notification;
use Polunich\Zminna\Source\Application\Report\WrongUse;

/**
 * `GET /tag-texts`, the route of `Zminna::tagText()`
 *
 * @internal
 */
final readonly class WriteTagHandler implements Handler
{
    /**
     * @param Refusals<WrongUse> $refusals
     */
    public function __construct(
        private WriteTag $writeTag,
        private Refusals $refusals,
    ) {}

    public static function addEndpoint(ApiBuilder $builder): Endpoint
    {
        return $builder
            ->get('/tag-texts', Implementation::service(self::class))
            ->name('tagText')
            ->queryParameter(
                Inputs::QUERY_PARAMETER,
                new ObjectCodec(
                    [
                        'source' => new StringCodec(),
                        'arguments' => new MapCodec(new StringCodec()),
                        'format' => new StringCodec(),
                        'formatArguments' => new MapCodec(new StringCodec()),
                        'opensFallback' => new BooleanCodec(),
                    ],
                    ['source'],
                ),
                required: true,
            )
            ->responds(ResponseShape::meta(RequiredMembers::codec([
                'tagText' => new StringCodec(),
            ])))
            ->tag('tags')
            ->description(
                'the text of a tag of the source with the arguments, the formatter and its arguments, these by their names without `format_`: a self-closing tag, or an opening one where it opens a fallback. a character that means more than text in a value is written as a character reference of HTML. no source is read: a preview of the tag tells whether it has a value.',
            );
    }

    public function handle(Request $request): Response
    {
        $input = Inputs::query($request);
        $notification = new Notification();
        $tagText = ($this->writeTag)(
            Inputs::string($input['source'] ?? null),
            Inputs::array($input['arguments'] ?? []),
            isset($input['format']) ? Inputs::string($input['format']) : null,
            Inputs::array($input['formatArguments'] ?? []),
            Inputs::boolean($input['opensFallback'] ?? false),
            $notification,
        );
        $this->refusals->refuseWrongQuery($notification, [
            WrongUse::InvalidSourceName->name => '[source]',
            WrongUse::InvalidArgumentName->name => '[arguments][%s]',
            WrongUse::InvalidArgumentValue->name => '[arguments][%s]',
            WrongUse::InvalidFormatterName->name => '[format]',
            WrongUse::InvalidFormatArgumentName->name
                => '[formatArguments][%s]',
            WrongUse::InvalidFormatArgumentValue->name
                => '[formatArguments][%s]',
        ]);

        return Response::meta(['tagText' => $tagText]);
    }
}
