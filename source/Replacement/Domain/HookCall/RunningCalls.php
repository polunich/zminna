<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Domain\HookCall;

use Polunich\Zminna\Replacement\Domain\TextKind;

/**
 * the calls of filters and actions that are in progress,
 * one inside another, as the callback that asks for them finds them
 *
 * @internal
 */
final readonly class RunningCalls
{
    /**
     * @param list<RunningCall> $calls the innermost first
     * @param int $distance how many functions of other code stand
     *        between the innermost call and the callback that asks,
     *        0 outside every call.
     *        it is the same for every callback that the call runs itself,
     *        also where other code wraps each one in a function,
     *        and greater for one that another callback runs by hand
     * @param Nesting $ofHtml the nesting of a text of HTML
     * @param Nesting $ofPlainText the nesting of a plain text,
     *        which is another one behind a fiber that other code resumed
     *        or a destructor
     */
    public function __construct(
        public array $calls,
        public int $distance,
        private Nesting $ofHtml,
        private Nesting $ofPlainText,
    ) {}

    public function innermost(): ?RunningCall
    {
        return $this->calls[0] ?? null;
    }

    /**
     * the calls whose text a text of the kind may become a part of
     *
     * @return list<RunningCall>
     */
    public function enclosing(TextKind $textKind): array
    {
        return array_slice(
            $this->calls,
            0,
            $this->nesting($textKind)->callCount,
        );
    }

    public function nesting(TextKind $textKind): Nesting
    {
        return $textKind === TextKind::Html
            ? $this->ofHtml
            : $this->ofPlainText;
    }
}
