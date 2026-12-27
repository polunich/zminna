<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Domain;

use Polunich\Zminna\Replacement\Domain\JsonPath\QueryParser;
use Polunich\Zminna\Shared\Domain\MessageValue;

/**
 * the texts in the data of the responses of a route of the REST API,
 * each selected by a JSONPath that gives its kind.
 * their tags are replaced in each response that is no error.
 * the texts that several objects name for one route add up
 *
 * @api
 */
final readonly class RouteTexts
{
    /**
     * @api
     *
     * @param string $route the route as WordPress registers it,
     *        such as `/wp/v2/posts/(?P<id>[\d]+)`
     * @param array<string, TextKind> $textKinds by JSONPath,
     *        the kind of the value that it selects
     *        and of every string inside it,
     *        such as `['$.note' => TextKind::PlainText]`.
     *        of several such values around a string the nearest gives its kind;
     *        a string in none stays as written,
     *        and so does a value that one selects as `TextKind::Verbatim`,
     *        with every string inside it, whatever others select there
     *
     * @throws \InvalidArgumentException when the route does not start with `/`,
     *         as every route of WordPress does,
     *         or the text kinds hold an entry that is no `TextKind`
     *         under a JSONPath of RFC 9535
     *         that selects by names, indices and wildcards alone
     */
    public function __construct(
        private string $route,
        private array $textKinds,
    ) {
        if (!str_starts_with($route, '/')) {
            throw new \InvalidArgumentException(sprintf(
                '%s is not a route of the REST API as WordPress registers it, which starts with "/".',
                json_encode($route, MessageValue::FLAGS),
            ));
        }

        foreach ($textKinds as $query => $textKind) {
            if (!is_string($query) || QueryParser::parse($query) === null) {
                throw new \InvalidArgumentException(sprintf(
                    'the texts of the route %s name %s, which is no JSONPath of RFC 9535 that selects by names, indices and wildcards alone; "$.title" is one.',
                    json_encode($route, MessageValue::FLAGS),
                    json_encode($query, MessageValue::FLAGS),
                ));
            }

            if (!$textKind instanceof TextKind) {
                throw new \InvalidArgumentException(sprintf(
                    'the texts of the route %s hold a value of type %s under %s, not TextKind.',
                    json_encode($route, MessageValue::FLAGS),
                    json_encode(get_debug_type($textKind), MessageValue::FLAGS),
                    json_encode($query, MessageValue::FLAGS),
                ));
            }
        }
    }

    public function route(): string
    {
        return $this->route;
    }

    /**
     * @return array<string, TextKind> by JSONPath
     */
    public function textKinds(): array
    {
        return $this->textKinds;
    }
}
