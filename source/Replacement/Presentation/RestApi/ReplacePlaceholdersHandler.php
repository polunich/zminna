<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Presentation\RestApi;

use Polunich\WpJsonApi\ApiBuilder;
use Polunich\WpJsonApi\Declaration\Endpoint;
use Polunich\WpJsonApi\Declaration\Implementation;
use Polunich\WpJsonApi\Endpoint\Handler;
use Polunich\WpJsonApi\Endpoint\Request;
use Polunich\WpJsonApi\Endpoint\Response;
use Polunich\Zminna\Replacement\Application\Data\ReplacePlaceholders;
use Polunich\Zminna\Replacement\Application\Report\WrongUse;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Shared\Presentation\RestApi\Refusals;

/**
 * `POST /placeholder-replacements`,
 * the route of `Zminna::replacePlaceholders()`
 *
 * @internal
 */
final readonly class ReplacePlaceholdersHandler implements Handler
{
    /**
     * @param Refusals<WrongUse> $refusals
     */
    public function __construct(
        private ReplacePlaceholders $replacePlaceholders,
        private Refusals $refusals,
    ) {}

    public static function addEndpoint(ApiBuilder $builder): Endpoint
    {
        return $builder
            ->post(
                '/placeholder-replacements',
                Implementation::service(self::class),
            )
            ->name('replacePlaceholders')
            ->body(DataEndpoint::bodyShape())
            ->responds(DataEndpoint::responseShape())
            ->tag('placeholder-replacements')
            ->description(sprintf(
                'the data that holds texts that WordPress has rendered, with the placeholders of every string replaced as its kind asks: HTML shows each value escaped and only where a browser reads it as text, a plain text shows it as it is, and a verbatim text keeps its placeholders. the kind under a JSONPath of the text kinds holds for the value that it selects and for every string inside it: of several such values around a string the nearest gives its kind, and where there is none, the text kind does, "%s" when that is left out. a value that a JSONPath selects as verbatim stays as written, with every string inside it, whatever others select there. a JSONPath of RFC 9535 selects by names, indices and wildcards alone, such as `$..url` for a name at any depth. a request for the admin gives the tag back. the tags of the strings stay as written. a wrong JSONPath or text kind, and a value that gives a string both the kind HTML and the kind plain text, refuse the whole request.',
                TextKind::DEFAULT->value,
            ));
    }

    public function handle(Request $request): Response
    {
        return DataEndpoint::respond(
            $request,
            ($this->replacePlaceholders)(...),
            $this->refusals,
        );
    }
}
