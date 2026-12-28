<?php

declare(strict_types=1);

namespace Polunich\Zminna;

use Polunich\WpJsonApi\ApiBuilder;
use Polunich\WpJsonApi\Declaration\Implementation;
use Polunich\WpJsonApi\JsonApi;
use Polunich\Zminna\Locale\Presentation\RestApi\ListLocalesHandler;
use Polunich\Zminna\Replacement\Presentation\RestApi\EditPostsPermission;
use Polunich\Zminna\Replacement\Presentation\RestApi\FindTagsHandler;
use Polunich\Zminna\Replacement\Presentation\RestApi\ListTextAttributesHandler;
use Polunich\Zminna\Replacement\Presentation\RestApi\ReplacePlaceholdersHandler;
use Polunich\Zminna\Replacement\Presentation\RestApi\ReplaceTagsHandler;
use Polunich\Zminna\Source\Presentation\RestApi\AnnounceChangeHandler;
use Polunich\Zminna\Source\Presentation\RestApi\AnnounceChangesPermission;
use Polunich\Zminna\Source\Presentation\RestApi\ListFormattersHandler;
use Polunich\Zminna\Source\Presentation\RestApi\ListSourcesHandler;
use Polunich\Zminna\Source\Presentation\RestApi\PreviewTagHandler;
use Polunich\Zminna\Source\Presentation\RestApi\SearchSuggestionsHandler;
use Polunich\Zminna\Source\Presentation\RestApi\WriteTagHandler;

/**
 * the REST API under `zminna/v1`, the mirror of the service:
 * one route for each method of `Zminna`, each for a user who can edit posts
 * but the announcement of a change,
 * which needs the capability `zminna_announce_changes`
 *
 * @internal
 */
final class RestApi
{
    /**
     * the routes, each with its handler and its permission
     * as classes that the container of the API gives.
     * the contract is written from it without WordPress,
     * so it calls no function of WordPress
     */
    public static function define(): ApiBuilder
    {
        $builder = JsonApi::api(
            name: 'zminna',
            version: self::version(),
            restNamespace: 'zminna/v1',
        )->languageSources();
        $editPosts = Implementation::service(EditPostsPermission::class);

        ListSourcesHandler::addEndpoint($builder)->permission($editPosts);
        ListFormattersHandler::addEndpoint($builder)->permission($editPosts);
        ListLocalesHandler::addEndpoint($builder)->permission($editPosts);
        ListTextAttributesHandler::addEndpoint($builder)->permission($editPosts);
        SearchSuggestionsHandler::addEndpoint($builder)->permission($editPosts);
        WriteTagHandler::addEndpoint($builder)->permission($editPosts);
        PreviewTagHandler::addEndpoint($builder)->permission($editPosts);
        FindTagsHandler::addEndpoint($builder)->permission($editPosts);
        ReplaceTagsHandler::addEndpoint($builder)->permission($editPosts);
        ReplacePlaceholdersHandler::addEndpoint($builder)
            ->permission($editPosts);
        AnnounceChangeHandler::addEndpoint($builder)->permission(
            Implementation::service(AnnounceChangesPermission::class),
        );

        return $builder;
    }

    /**
     * the version of the plugin, from the header of its main file:
     * WordPress reads it there as text,
     * so a constant would be a second copy of it
     */
    private static function version(): string
    {
        $file = (string) file_get_contents(dirname(__DIR__) . '/zminna.php');

        if (preg_match('/^ \* version: (\S+)$/m', $file, $field) !== 1) {
            throw new \LogicException(
                'the header of zminna.php has no line " * version: ".',
            );
        }

        return $field[1];
    }
}
