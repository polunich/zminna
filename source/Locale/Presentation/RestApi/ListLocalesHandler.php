<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Presentation\RestApi;

use Polunich\WpJsonApi\ApiBuilder;
use Polunich\WpJsonApi\Codec\BooleanCodec;
use Polunich\WpJsonApi\Codec\ListCodec;
use Polunich\WpJsonApi\Codec\StringCodec;
use Polunich\WpJsonApi\Declaration\Endpoint;
use Polunich\WpJsonApi\Declaration\Implementation;
use Polunich\WpJsonApi\Declaration\ResponseShape;
use Polunich\WpJsonApi\Endpoint\Handler;
use Polunich\WpJsonApi\Endpoint\Request;
use Polunich\WpJsonApi\Endpoint\Response;
use Polunich\Zminna\Locale\Application\ListLocales;
use Polunich\Zminna\Locale\Application\Report\Notification;
use Polunich\Zminna\Locale\Application\Report\WrongUse;
use Polunich\Zminna\Locale\Domain\IdentifierStandard;
use Polunich\Zminna\Locale\Domain\SiteLocale;
use Polunich\Zminna\Shared\Presentation\RestApi\Refusals;
use Polunich\Zminna\Shared\Presentation\RestApi\RequiredMembers;

/**
 * `GET /locales`, the route of `Zminna::locales()`
 *
 * @internal
 */
final readonly class ListLocalesHandler implements Handler
{
    /**
     * @param Refusals<WrongUse> $refusals
     */
    public function __construct(
        private ListLocales $listLocales,
        private Refusals $refusals,
    ) {}

    public static function addEndpoint(ApiBuilder $builder): Endpoint
    {
        return $builder
            ->get('/locales', Implementation::service(self::class))
            ->name('locales')
            ->responds(ResponseShape::meta(RequiredMembers::codec([
                'locales' => new ListCodec(RequiredMembers::codec([
                    'identifiers' => RequiredMembers::codec(array_map(
                        static fn(): StringCodec => new StringCodec(),
                        self::standardsByValue(),
                    )),
                    'isTranslatedByWordPress' => new BooleanCodec(),
                ])),
            ])))
            ->tag('locales')
            ->description(
                'the locales that the site shows its pages in, each with its identifiers and whether WordPress translates its pages itself. each identifier stands under the name of its standard: `bcp47` is the Unicode BCP 47 locale identifier, such as `de-DE`, `cldr` the Unicode CLDR locale identifier, such as `de_DE`, and `wordpress` the name that WordPress has for the locale. a preview takes any of them. where two locales have one name in WordPress, only the other two identifiers tell them apart.',
            );
    }

    public function handle(Request $request): Response
    {
        $notification = new Notification();
        $locales = ($this->listLocales)($notification);
        $this->refusals->refuseWrongQuery($notification, []);

        return Response::meta([
            'locales' => array_map(self::members(...), $locales),
        ]);
    }

    /**
     * @return array{
     *     identifiers: array<string, string>,
     *     isTranslatedByWordPress: bool,
     * }
     */
    private static function members(SiteLocale $siteLocale): array
    {
        $locale = $siteLocale->locale();

        return [
            'identifiers' => array_map(
                $locale->identifier(...),
                self::standardsByValue(),
            ),
            'isTranslatedByWordPress'
                => $siteLocale->isTranslatedByWordPress(),
        ];
    }

    /**
     * each standard by the name of the member that holds its identifier
     *
     * @return array<string, IdentifierStandard>
     */
    private static function standardsByValue(): array
    {
        return array_column(IdentifierStandard::cases(), null, 'value');
    }
}
