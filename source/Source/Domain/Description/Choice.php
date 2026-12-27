<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Domain\Description;

use Polunich\Zminna\Source\Domain\GrammarGuard;

/**
 * a value that a parameter takes, with a label for an editor
 *
 * @api
 */
final readonly class Choice
{
    /**
     * @api
     *
     * @param string $label the label in the language of the request,
     *        which the plugin translates in its own text domain
     *
     * @throws \InvalidArgumentException when the value
     *         is outside the grammar of a tag
     */
    public function __construct(
        private string $value,
        private string $label,
    ) {
        (new GrammarGuard())->requireValue($value);
    }

    public function value(): string
    {
        return $this->value;
    }

    public function label(): string
    {
        return $this->label;
    }
}
