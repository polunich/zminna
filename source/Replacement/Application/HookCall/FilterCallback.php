<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\HookCall;

use Polunich\Zminna\Replacement\Domain\TextKind;

/**
 * a callback on the filter of a text,
 * which hands itself to its operation:
 * the operation then tells the calls in which WordPress runs the callback
 * from those in which other code runs it by hand
 *
 * @internal
 */
final readonly class FilterCallback
{
    /**
     * @param TextKind $textKind the kind of the text of the filter
     * @param \Closure(self, mixed, mixed): mixed $operation what gives
     *        the text from the callback and the first two arguments
     *        of the filter: the text and what it belongs to
     */
    public function __construct(
        public string $hookName,
        public TextKind $textKind,
        private \Closure $operation,
    ) {}

    public function __invoke(mixed $text, mixed $subject = null): mixed
    {
        return ($this->operation)($this, $text, $subject);
    }
}
