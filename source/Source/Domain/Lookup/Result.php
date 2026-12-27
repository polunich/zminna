<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Domain\Lookup;

/**
 * what a source gives for one argument set, or a formatter for one value:
 * a value as text, or no value and the reason.
 * a source may give a typed value instead,
 * which a formatter turns into text.
 * the text is not escaped here: it is escaped where it shows,
 * by the kind of the text that its tag stands in
 *
 * @api
 */
final readonly class Result
{
    private function __construct(
        private ?string $value,
        private ?object $typedValue,
        private ?Reason $reason,
    ) {}

    /**
     * a result with the value, as text in UTF-8 that is not escaped
     */
    public static function withValue(string $value): self
    {
        return new self($value, null, null);
    }

    /**
     * a result with a typed value, such as a `Decimal`, a `Money`
     * or a `DateTimeInterface`, which a formatter turns into text:
     * the formatter that the tag names,
     * or the one of the most specific type of the value
     */
    public static function withTypedValue(object $value): self
    {
        return new self(null, $value, null);
    }

    /**
     * a result without a value, for the reason given
     */
    public static function withoutValue(Reason $reason): self
    {
        return new self(null, null, $reason);
    }

    /**
     * the value as text, or null when there is none or it is typed
     */
    public function value(): ?string
    {
        return $this->value;
    }

    /**
     * the typed value, or null when there is none or it is text
     */
    public function typedValue(): ?object
    {
        return $this->typedValue;
    }

    /**
     * why there is no value, or null when there is one
     */
    public function reason(): ?Reason
    {
        return $this->reason;
    }
}
