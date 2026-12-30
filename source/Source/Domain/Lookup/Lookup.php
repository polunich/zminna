<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Domain\Lookup;

use Polunich\Zminna\Locale\Domain\PageLocale;
use Polunich\Zminna\Shared\Domain\MessageValue;

/**
 * what a source is asked for at once:
 * the argument sets of the tags that name it, each once,
 * and the context, with the request data under the keys the source needs.
 * a plugin builds one only to test its source
 *
 * @api
 */
final readonly class Lookup
{
    /**
     * @var list<ArgumentSet>
     */
    private array $argumentSets;

    private Context $context;

    /**
     * @api
     *
     * @param list<ArgumentSet> $argumentSets the argument sets, each once,
     *        in the order of their first tag
     * @param Context|null $context the locale, and the request data
     *        under the keys the source needs;
     *        null for `en-US`,
     *        as a locale that WordPress did not load for the request,
     *        and no request data
     *
     * @throws \InvalidArgumentException when an entry is no argument set
     */
    public function __construct(
        array $argumentSets,
        ?Context $context = null,
    ) {
        foreach ($argumentSets as $argumentSet) {
            if (!$argumentSet instanceof ArgumentSet) {
                throw new \InvalidArgumentException(sprintf(
                    'a value of type %s is not an argument set.',
                    json_encode(
                        get_debug_type($argumentSet),
                        MessageValue::FLAGS,
                    ),
                ));
            }
        }

        $this->argumentSets = array_values($argumentSets);
        $this->context = $context
            ?? new Context(PageLocale::builtIntoWordPress());
    }

    /**
     * the argument sets, each once, in the order of their first tag
     *
     * @return list<ArgumentSet>
     */
    public function argumentSets(): array
    {
        return $this->argumentSets;
    }

    /**
     * the request data under the keys the source needs, each of them given.
     * a query parameter of the visitor's request is a string;
     * a value of another origin may be any scalar.
     * they are input of whoever asks, never a proof of who that is
     *
     * @return array<string, scalar>
     */
    public function requestData(): array
    {
        return $this->context->requestData();
    }

    /**
     * the locale that the visitor sees the value in,
     * with whether WordPress loaded it for the request
     */
    public function pageLocale(): PageLocale
    {
        return $this->context->pageLocale();
    }
}
