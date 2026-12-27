<?php

declare(strict_types=1);

namespace Polunich\Zminna\Placeholder\Domain;

use Polunich\Zminna\Tag\Domain\Writer\Writer;

/**
 * what a placeholder stands for
 *
 * @internal
 */
final readonly class Meaning
{
    /**
     * @param SiteTag|null $siteTag the tag of a `Value` or a `FallbackStart`
     * @param string $closingTag the closing tag of a `FallbackEnd`
     */
    private function __construct(
        public MeaningKind $kind,
        public ?SiteTag $siteTag = null,
        private string $closingTag = '',
    ) {}

    /**
     * a tag, also one whose value hides the fallback after it,
     * which the placeholder takes the place of as well
     */
    public static function value(SiteTag $siteTag): self
    {
        return new self(MeaningKind::Value, $siteTag);
    }

    public static function nothing(): self
    {
        return new self(MeaningKind::Nothing);
    }

    public static function fallbackStart(SiteTag $openingTag): self
    {
        return new self(MeaningKind::FallbackStart, $openingTag);
    }

    public static function fallbackEnd(string $closingTag): self
    {
        return new self(MeaningKind::FallbackEnd, closingTag: $closingTag);
    }

    public static function unreadable(): self
    {
        return new self(MeaningKind::Unreadable);
    }

    /**
     * the tag that the placeholder took the place of,
     * self-closing where it took that of a fallback as well,
     * as it may stand in any text (`Writer::escapedText()`),
     * and '' where nothing tells a tag
     */
    public function tagText(): string
    {
        if ($this->siteTag === null) {
            return $this->closingTag;
        }

        $tag = $this->siteTag->tag;

        return $this->kind === MeaningKind::Value && $tag->opensFallback()
            ? Writer::withSelfClosingEnd($tag)
            : Writer::escapedText($tag);
    }
}
