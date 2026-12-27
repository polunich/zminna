<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\HookCall;

use Polunich\Zminna\Replacement\Domain\HookCall\Destination;
use Polunich\Zminna\Replacement\Domain\TagDisplay;

/**
 * an open call of a filter that finishes its text at its end
 *
 * @internal
 */
final readonly class OpenCall
{
    /**
     * @param object|null $callbacks the object of the callbacks
     *        that the call runs (`RunningCall`)
     * @param bool $isStartKnown whether WordPress still holds
     *        the callback that opened the call under its own key:
     *        other code may have added the callbacks anew
     *        under other keys, the last one as well
     * @param int $siteId the ID of the site that the text belongs to
     * @param Destination $destination where the text of the call goes
     * @param TagDisplay $tagDisplay what the text shows there
     * @param list<OpenCall> $enclosingCalls the calls that were open around it
     *        when it opened: its text, where it is HTML,
     *        goes into those that still run,
     *        whatever code goes on with a fiber that the call stands on
     */
    public function __construct(
        public string $hookName,
        public ?object $callbacks,
        public bool $isStartKnown,
        public int $siteId,
        public Destination $destination,
        public TagDisplay $tagDisplay,
        public array $enclosingCalls,
    ) {}
}
