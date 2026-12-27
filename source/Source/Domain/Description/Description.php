<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Domain\Description;

use Polunich\Zminna\Shared\Domain\MessageValue;

/**
 * how a source or a formatter describes itself to an editor:
 * a label, its parameters,
 * and, for a source, the sets of parameters that it takes together
 *
 * @api
 */
final readonly class Description
{
    /**
     * the parameters by name, in their order
     *
     * @var array<string, Parameter>
     */
    private array $parameters;

    /**
     * @var list<ParameterSet>
     */
    private array $parameterSets;

    /**
     * @api
     *
     * @param string $label the label in the language of the request,
     *        which the plugin translates in its own text domain
     * @param list<Parameter> $parameters the parameters of the source
     *        or of the formatter
     * @param list<ParameterSet> $parameterSets the sets of parameters
     *        that a source takes; none for a formatter
     *
     * @throws \InvalidArgumentException when an entry is of another type,
     *         two parameters have one name, or a parameter set names
     *         a parameter that the description does not hold
     */
    public function __construct(
        private string $label,
        array $parameters = [],
        array $parameterSets = [],
    ) {
        $byName = [];

        foreach ($parameters as $parameter) {
            if (!$parameter instanceof Parameter) {
                throw new \InvalidArgumentException(sprintf(
                    'a parameter is of type %s, not Parameter.',
                    json_encode(
                        get_debug_type($parameter),
                        MessageValue::FLAGS,
                    ),
                ));
            }

            if (isset($byName[$parameter->name()])) {
                throw new \InvalidArgumentException(sprintf(
                    'two parameters have the name %s.',
                    json_encode($parameter->name(), MessageValue::FLAGS),
                ));
            }

            $byName[$parameter->name()] = $parameter;
        }

        foreach ($parameterSets as $parameterSet) {
            if (!$parameterSet instanceof ParameterSet) {
                throw new \InvalidArgumentException(sprintf(
                    'a parameter set is of type %s, not ParameterSet.',
                    json_encode(
                        get_debug_type($parameterSet),
                        MessageValue::FLAGS,
                    ),
                ));
            }

            $names = [
                ...$parameterSet->required(),
                ...$parameterSet->optional(),
            ];

            foreach ($names as $name) {
                if (!isset($byName[$name])) {
                    throw new \InvalidArgumentException(sprintf(
                        'a parameter set names %s, which no parameter has.',
                        json_encode($name, MessageValue::FLAGS),
                    ));
                }
            }
        }

        $this->parameters = $byName;
        $this->parameterSets = array_values($parameterSets);
    }

    public function label(): string
    {
        return $this->label;
    }

    /**
     * @return list<Parameter>
     */
    public function parameters(): array
    {
        return array_values($this->parameters);
    }

    /**
     * the parameter of the name, or null when the description holds none
     */
    public function parameter(string $name): ?Parameter
    {
        return $this->parameters[$name] ?? null;
    }

    /**
     * @return list<ParameterSet>
     */
    public function parameterSets(): array
    {
        return $this->parameterSets;
    }
}
