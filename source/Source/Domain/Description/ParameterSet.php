<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Domain\Description;

use Polunich\Zminna\Shared\Domain\MessageValue;

/**
 * a set of the parameters that a source takes together:
 * the names that a tag must give, and those it may give beside them
 *
 * @api
 */
final readonly class ParameterSet
{
    /**
     * @var list<string>
     */
    private array $required;

    /**
     * @var list<string>
     */
    private array $optional;

    /**
     * @api
     *
     * @param list<string> $required the names that a tag gives
     * @param list<string> $optional the names that a tag may give beside them
     *
     * @throws \InvalidArgumentException when a name is no string
     *         or stands twice
     */
    public function __construct(array $required, array $optional = [])
    {
        $names = [...$required, ...$optional];

        foreach ($names as $name) {
            if (!is_string($name)) {
                throw new \InvalidArgumentException(sprintf(
                    'a name of a parameter set is of type %s, not a string.',
                    json_encode(get_debug_type($name), MessageValue::FLAGS),
                ));
            }
        }

        $repeated = array_diff_key($names, array_unique($names));

        if ($repeated !== []) {
            throw new \InvalidArgumentException(sprintf(
                'the name %s stands twice in a parameter set.',
                json_encode(reset($repeated), MessageValue::FLAGS),
            ));
        }

        $this->required = array_values($required);
        $this->optional = array_values($optional);
    }

    /**
     * the names that a tag gives
     *
     * @return list<string>
     */
    public function required(): array
    {
        return $this->required;
    }

    /**
     * the names that a tag may give beside the required ones
     *
     * @return list<string>
     */
    public function optional(): array
    {
        return $this->optional;
    }
}
