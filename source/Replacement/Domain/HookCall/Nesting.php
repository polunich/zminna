<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Domain\HookCall;

/**
 * what a text goes into that is rendered at this moment:
 * the calls and the renderings of blocks and shortcodes around it,
 * out to the code whose texts go somewhere of their own
 *
 * @internal
 */
final readonly class Nesting
{
    /**
     * @param int $callCount how many of the calls in progress,
     *        the innermost first, the text may become a part of
     * @param int $renderingCount how many blocks and shortcodes
     *        WordPress renders around the text, one inside another
     * @param bool $isInHtmlTag whether the innermost of them
     *        is a shortcode in the tag of an element
     * @param Destination $outermost where the text goes
     *        that neither a call nor a rendering takes
     */
    public function __construct(
        public int $callCount,
        public int $renderingCount,
        public bool $isInHtmlTag,
        public Destination $outermost,
    ) {}

    public function withOutermost(Destination $outermost): self
    {
        return new self(
            $this->callCount,
            $this->renderingCount,
            $this->isInHtmlTag,
            $outermost,
        );
    }
}
