<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Domain\Lookup;

use Polunich\Zminna\Shared\Domain\MessageValue;
use Polunich\Zminna\Source\Domain\GrammarGuard;

/**
 * the arguments that a tag gives its source,
 * every one but `source`, `format` and the arguments of the formatter.
 * a source gets it in the lookup. a plugin builds one
 * to announce a change or to test its source
 *
 * @api
 */
final readonly class ArgumentSet
{
    /**
     * @var array<string, string>
     */
    private array $values;

    /**
     * @api
     *
     * @param array<string, string> $values the value of each argument,
     *        by its name, in any order
     *
     * @throws \InvalidArgumentException when a name or a value
     *         is outside the grammar of a tag,
     *         or a name is `source`, `format` or one that starts with `format_`
     */
    public function __construct(array $values)
    {
        $guard = new GrammarGuard();

        foreach ($values as $name => $value) {
            $guard->requireArgumentName($name);

            if (!is_string($value)) {
                throw new \InvalidArgumentException(sprintf(
                    'the argument %s has a value of type %s, not a string.',
                    json_encode($name, MessageValue::FLAGS),
                    json_encode(get_debug_type($value), MessageValue::FLAGS),
                ));
            }

            $guard->requireValue($value);
        }

        ksort($values, SORT_STRING);
        $this->values = $values;
    }

    /**
     * the value of the argument of the name,
     * or null when the tag does not give it
     */
    public function get(string $name): ?string
    {
        return $this->values[$name] ?? null;
    }

    /**
     * the arguments by name, sorted by name
     *
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return $this->values;
    }
}
