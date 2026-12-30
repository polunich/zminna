<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Presentation\RestApi;

use Polunich\WpJsonApi\ApiBuilder;
use Polunich\WpJsonApi\Codec\EnumCodec;
use Polunich\WpJsonApi\Codec\MapCodec;
use Polunich\WpJsonApi\Codec\NullableCodec;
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
use Polunich\Zminna\Source\Application\Editor\PreviewTag;
use Polunich\Zminna\Source\Application\Report\Notification;
use Polunich\Zminna\Source\Application\Report\WrongUse;
use Polunich\Zminna\Source\Domain\Lookup\Reason;

/**
 * `GET /tag-previews`, the route of `Zminna::tagPreview()`
 *
 * @internal
 */
final readonly class PreviewTagHandler implements Handler
{
    /**
     * @param Refusals<WrongUse> $refusals
     */
    public function __construct(
        private PreviewTag $previewTag,
        private Refusals $refusals,
    ) {}

    public static function addEndpoint(ApiBuilder $builder): Endpoint
    {
        return $builder
            ->get('/tag-previews', Implementation::service(self::class))
            ->name('tagPreview')
            ->queryParameter(
                Inputs::QUERY_PARAMETER,
                new ObjectCodec(
                    [
                        'tagText' => new StringCodec(),
                        'locale' => new StringCodec(),
                        'requestData' => new MapCodec(new StringCodec()),
                    ],
                    ['tagText', 'locale'],
                ),
                required: true,
            )
            ->responds(ResponseShape::meta(RequiredMembers::codec([
                'result' => RequiredMembers::codec([
                    'value' => new NullableCodec(new StringCodec()),
                    'reason' => new NullableCodec(
                        new EnumCodec(Reason::class),
                    ),
                ]),
            ])))
            ->tag('tags')
            ->description(
                'the value of one tag as a visitor in the locale with the request data sees it, as text that is not escaped, or the reason that it has none. a plugin that translates the finished page has no part in it: the words that it would translate show untranslated. the locale is any of the identifiers that the route of the locales gives for a locale of the site. a text is read as a Unicode locale identifier first, and where the site has no such locale, it names the first locale whose name in WordPress it is, letter for letter. the request data are strings, since a query string carries text without its type.',
            );
    }

    public function handle(Request $request): Response
    {
        $input = Inputs::query($request);
        $notification = new Notification();
        $result = ($this->previewTag)(
            Inputs::string($input['tagText'] ?? null),
            Inputs::string($input['locale'] ?? null),
            Inputs::array($input['requestData'] ?? []),
            $notification,
        );
        $this->refusals->refuseWrongQuery($notification, [
            WrongUse::NoTag->name => '[tagText]',
            WrongUse::DefectiveTag->name => '[tagText]',
            WrongUse::UnknownLocale->name => '[locale]',
            WrongUse::NonStringRequestDataKey->name => '[requestData][%s]',
        ]);

        if ($result === null) {
            throw new \LogicException(
                'the preview gave neither a result nor a wrong use.',
            );
        }

        return Response::meta(['result' => [
            'value' => $result->value(),
            'reason' => $result->reason(),
        ]]);
    }
}
