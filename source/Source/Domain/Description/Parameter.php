<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Domain\Description;

use Polunich\Zminna\Shared\Domain\MessageValue;
use Polunich\Zminna\Source\Domain\GrammarGuard;

/**
 * a name under which a source or a formatter takes an argument,
 * with a label for an editor and the values that the argument may have
 *
 * @api
 */
final readonly class Parameter
{
    /**
     * @var list<Choice>|null
     */
    private ?array $choices;

    /**
     * @api
     *
     * @param string $name the name,
     *        without the prefix `format_` for a parameter of a formatter
     * @param string $label the label in the language of the request,
     *        which the plugin translates in its own text domain
     * @param list<Choice>|null $choices the values it takes,
     *        or null for any value of the grammar of a tag
     *
     * @throws \InvalidArgumentException when the name is outside
     *         the grammar of a tag, a choice is of another type,
     *         or two choices have one value
     */
    public function __construct(
        private string $name,
        private string $label,
        ?array $choices = null,
    ) {
        (new GrammarGuard())->requireName($name);
        $values = [];

        foreach ($choices ?? [] as $choice) {
            if (!$choice instanceof Choice) {
                throw new \InvalidArgumentException(sprintf(
                    'a choice of %s is of type %s, not Choice.',
                    json_encode($name, MessageValue::FLAGS),
                    json_encode(get_debug_type($choice), MessageValue::FLAGS),
                ));
            }

            if (isset($values[$choice->value()])) {
                throw new \InvalidArgumentException(sprintf(
                    'two choices of %s have the value %s.',
                    json_encode($name, MessageValue::FLAGS),
                    json_encode($choice->value(), MessageValue::FLAGS),
                ));
            }

            $values[$choice->value()] = true;
        }

        $this->choices = $choices === null ? null : array_values($choices);
    }

    public function name(): string
    {
        return $this->name;
    }

    public function label(): string
    {
        return $this->label;
    }

    /**
     * the values it takes, or null for any value of the grammar of a tag
     *
     * @return list<Choice>|null
     */
    public function choices(): ?array
    {
        return $this->choices;
    }

    /**
     * whether it takes the value: any value without choices,
     * otherwise the value of one of them
     */
    public function accepts(string $value): bool
    {
        if ($this->choices === null) {
            return true;
        }

        foreach ($this->choices as $choice) {
            if ($choice->value() === $value) {
                return true;
            }
        }

        return false;
    }
}
