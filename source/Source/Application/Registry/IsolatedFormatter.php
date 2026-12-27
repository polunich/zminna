<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\Registry;

use Polunich\Zminna\Shared\Application\ExtensionCalls;
use Polunich\Zminna\Source\Application\Formatter;
use Polunich\Zminna\Source\Domain\Description\Description;
use Polunich\Zminna\Source\Domain\Formatting\Formatting;
use Polunich\Zminna\Source\Domain\Lookup\Result;

/**
 * a formatter that gives each answer through `ExtensionCalls`.
 * it gives what the formatter gives and throws what the formatter throws
 *
 * @internal
 */
final readonly class IsolatedFormatter implements Named
{
    public function __construct(
        private Formatter $formatter,
        private ExtensionCalls $extensionCalls,
    ) {}

    /**
     * the formatter itself, whose calls are not isolated
     */
    public function formatter(): Formatter
    {
        return $this->formatter;
    }

    public function type(): string
    {
        return get_debug_type($this->formatter);
    }

    public function name(): string
    {
        return $this->extensionCalls->make($this->formatter->name(...));
    }

    /**
     * @return list<class-string>
     */
    public function types(): array
    {
        return $this->extensionCalls->make($this->formatter->types(...));
    }

    public function description(): Description
    {
        return $this->extensionCalls->make($this->formatter->description(...));
    }

    public function format(Formatting $formatting): Result
    {
        return $this->extensionCalls->make(
            fn(): Result => $this->formatter->format($formatting),
        );
    }
}
