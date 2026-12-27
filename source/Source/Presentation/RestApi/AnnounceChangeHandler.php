<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Presentation\RestApi;

use Polunich\WpJsonApi\ApiBuilder;
use Polunich\WpJsonApi\Codec\ListCodec;
use Polunich\WpJsonApi\Codec\MapCodec;
use Polunich\WpJsonApi\Codec\NullableCodec;
use Polunich\WpJsonApi\Codec\ObjectCodec;
use Polunich\WpJsonApi\Codec\StringCodec;
use Polunich\WpJsonApi\Declaration\BodyShape;
use Polunich\WpJsonApi\Declaration\Endpoint;
use Polunich\WpJsonApi\Declaration\Implementation;
use Polunich\WpJsonApi\Declaration\ResponseShape;
use Polunich\WpJsonApi\Endpoint\Handler;
use Polunich\WpJsonApi\Endpoint\Request;
use Polunich\WpJsonApi\Endpoint\Response;
use Polunich\Zminna\Shared\Presentation\RestApi\Inputs;
use Polunich\Zminna\Shared\Presentation\RestApi\Refusals;
use Polunich\Zminna\Source\Application\InputCheck;
use Polunich\Zminna\Source\Application\Report\Notification;
use Polunich\Zminna\Source\Application\Report\WrongUse;
use Polunich\Zminna\Source\Application\ValueChange\AnnounceChange;
use Polunich\Zminna\Source\Domain\Lookup\ArgumentSet;

/**
 * `POST /changes`, the route of `Zminna::announceChange()`
 *
 * @internal
 */
final readonly class AnnounceChangeHandler implements Handler
{
    /**
     * @param Refusals<WrongUse> $refusals
     */
    public function __construct(
        private AnnounceChange $announceChange,
        private InputCheck $inputCheck,
        private Refusals $refusals,
    ) {}

    public static function addEndpoint(ApiBuilder $builder): Endpoint
    {
        return $builder
            ->post('/changes', Implementation::service(self::class))
            ->name('announceChange')
            ->body(BodyShape::meta(new ObjectCodec(
                [
                    'source' => new StringCodec(),
                    'argumentSets' => new NullableCodec(
                        new ListCodec(new MapCodec(new StringCodec())),
                    ),
                ],
                ['source'],
            )))
            ->responds(ResponseShape::noContent())
            ->tag('sources')
            ->description(
                'announces that values of a source changed: invalidates the results of the tags that hold every argument of one of the sets, or of every tag of the source where the sets are null or left out, then fires `zminna_values_changed`. an empty list announces nothing.',
            );
    }

    public function handle(Request $request): Response
    {
        $meta = Inputs::meta($request);
        $argumentSets = ($meta['argumentSets'] ?? null) === null
            ? null
            : $this->argumentSets(Inputs::array($meta['argumentSets']));
        $notification = new Notification();
        ($this->announceChange)(
            Inputs::string($meta['source'] ?? null),
            $argumentSets,
            $notification,
        );
        $this->refusals->refuseWrongBody(
            $notification,
            [WrongUse::InvalidSourceName->name => '/meta/source'],
        );

        return Response::noContent();
    }

    /**
     * the argument sets of the entries;
     * a name or a value outside the grammar of a tag refuses the request
     *
     * @param array<mixed> $entries
     *
     * @return list<ArgumentSet>
     */
    private function argumentSets(array $entries): array
    {
        $notifications = [];
        $accepted = [];

        foreach ($entries as $entry) {
            $notification = new Notification();
            $accepted[] = $this->inputCheck
                ->arguments(Inputs::array($entry), $notification);
            $notifications[] = $notification;
        }

        $this->refusals->refuseWrongBodyEntries(
            '/meta/argumentSets',
            $notifications,
            [
                WrongUse::InvalidArgumentName->name => '/%s',
                WrongUse::InvalidArgumentValue->name => '/%s',
            ],
        );

        return array_map(
            static fn(array $arguments): ArgumentSet
                => new ArgumentSet($arguments),
            $accepted,
        );
    }
}
