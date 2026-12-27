<?php

declare(strict_types=1);

namespace Polunich\Zminna\Placeholder\Application;

use Polunich\Zminna\Placeholder\Domain\Placeholder;

/**
 * the placeholders that this request wrote or read, by their texts.
 * one that it wrote holds the tag as its author wrote it,
 * and one that it read holds a tag with the same arguments
 *
 * @internal
 */
final class KnownPlaceholders
{
    /**
     * @var array<string, Placeholder>
     */
    private array $placeholders = [];

    /**
     * the texts of the placeholders in small letters, by their heads.
     * null until a text holds the prefix in another case
     *
     * @var array<string, non-empty-list<string>>|null
     */
    private ?array $smallTextsByHead = null;

    /**
     * @param int $headLength how long the head of a placeholder is,
     *        its prefix and its signature, which tells it from a word
     */
    public function __construct(private readonly int $headLength) {}

    public function isEmpty(): bool
    {
        return $this->placeholders === [];
    }

    public function placeholder(string $text): ?Placeholder
    {
        return $this->placeholders[$text] ?? null;
    }

    public function add(Placeholder $placeholder): void
    {
        $this->placeholders[$placeholder->text] = $placeholder;

        if ($this->smallTextsByHead !== null) {
            $this->index($placeholder);
        }
    }

    /**
     * how much of a known placeholder the text in small letters holds
     * at the offset, or zero where it does not hold the whole head of one
     */
    public function lengthAt(string $small, int $offset): int
    {
        if ($this->smallTextsByHead === null) {
            $this->smallTextsByHead = [];

            foreach ($this->placeholders as $placeholder) {
                $this->index($placeholder);
            }
        }

        $head = substr($small, $offset, $this->headLength);
        $most = 0;

        foreach ($this->smallTextsByHead[$head] ?? [] as $known) {
            $length = strlen($head);

            while (
                $length < strlen($known)
                && ($small[$offset + $length] ?? '') === $known[$length]
            ) {
                $length++;
            }

            $most = max($most, $length);
        }

        return $most;
    }

    private function index(Placeholder $placeholder): void
    {
        $small = strtolower($placeholder->text);
        $head = substr($small, 0, $this->headLength);
        $this->smallTextsByHead[$head][] = $small;
    }
}
