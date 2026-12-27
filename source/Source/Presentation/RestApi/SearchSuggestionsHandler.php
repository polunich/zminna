<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Presentation\RestApi;

use Polunich\WpJsonApi\ApiBuilder;
use Polunich\WpJsonApi\Codec\IntegerCodec;
use Polunich\WpJsonApi\Codec\ListCodec;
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
use Polunich\Zminna\Source\Application\Editor\SearchSuggestions;
use Polunich\Zminna\Source\Application\InputCheck;
use Polunich\Zminna\Source\Application\Report\Notification;
use Polunich\Zminna\Source\Application\Report\WrongUse;
use Polunich\Zminna\Source\Domain\Description\Search;
use Polunich\Zminna\Tag\Domain\Grammar;

/**
 * `GET /suggestions`, the route of `Zminna::suggestions()`
 *
 * @internal
 */
final readonly class SearchSuggestionsHandler implements Handler
{
    /**
     * @param Refusals<WrongUse> $refusals
     */
    public function __construct(
        private SearchSuggestions $searchSuggestions,
        private InputCheck $inputCheck,
        private Refusals $refusals,
    ) {}

    public static function addEndpoint(ApiBuilder $builder): Endpoint
    {
        return $builder
            ->get('/suggestions', Implementation::service(self::class))
            ->name('suggestions')
            ->queryParameter(
                Inputs::QUERY_PARAMETER,
                new ObjectCodec(
                    [
                        'source' => new StringCodec(),
                        'parameter' => new StringCodec(pattern: sprintf(
                            '^[%s][%s]*$',
                            Grammar::NAME_START_CHARACTERS,
                            Grammar::NAME_CHARACTERS,
                        )),
                        'text' => new StringCodec(),
                        'count' => new IntegerCodec(1, Search::MAX_COUNT),
                    ],
                    ['source', 'parameter', 'text'],
                ),
                required: true,
            )
            ->responds(ResponseShape::meta(RequiredMembers::codec([
                'suggestions' => new ListCodec(Members::choiceCodec()),
            ])))
            ->tag('sources')
            ->description(sprintf(
                'the values of a parameter of a source that match the search text, each with its label, at most as many as the count, %d without one; none where the source does not search the parameter. the names `source`, `format` and those that start with `format_` are refused: no source has a parameter of such a name.',
                Search::DEFAULT_COUNT,
            ));
    }

    public function handle(Request $request): Response
    {
        $input = Inputs::query($request);
        $notification = new Notification();
        $parameter = Inputs::string($input['parameter'] ?? null);
        $this->inputCheck->checkArgumentName($parameter, $notification);
        $this->refusals->refuseWrongQuery(
            $notification,
            [WrongUse::InvalidArgumentName->name => '[parameter]'],
        );
        $suggestions = ($this->searchSuggestions)(
            Inputs::string($input['source'] ?? null),
            new Search(
                $parameter,
                Inputs::string($input['text'] ?? null),
                Inputs::integer($input['count'] ?? Search::DEFAULT_COUNT),
            ),
            $notification,
        );
        $this->refusals->refuseWrongQuery(
            $notification,
            [WrongUse::SourceNotRegistered->name => '[source]'],
        );

        return Response::meta([
            'suggestions' => array_map(Members::choice(...), $suggestions),
        ]);
    }
}
