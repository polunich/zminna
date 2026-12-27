<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Infrastructure\TextSink;

use Polunich\Zminna\Replacement\Domain\TextSink;

/**
 * the elements that are open at the current token of an HTML text,
 * whose tokens the tag processor of WordPress gives in order.
 * each element has a number, 0 for the text outside every element,
 * and the number of its current run of text,
 * which a comment and a closing tag of another name end
 *
 * @internal
 */
final class OpenElements
{
    /**
     * the number of the element that holds the token
     */
    private int $element = 0;

    /**
     * the name of the element that holds the token, '' outside every element
     */
    private string $name = '';

    /**
     * the store of the Interactivity API that the scripts of the element
     * belong to, or null where no element names one
     */
    private ?string $store = null;

    /**
     * the number, the name and the store of each element
     * around the one that holds the token, the outermost first
     *
     * @var list<array{int, string, string|null}>
     */
    private array $ancestors = [];

    /**
     * the current run of each element, by its number
     *
     * @var array<int, int>
     */
    private array $runs = [0 => 0];

    /**
     * the number of the next element that opens
     */
    private int $nextElement = 1;

    /**
     * the text sink of a span in the text of the token:
     * the current run of the element that holds it
     */
    public function textSink(): TextSink
    {
        return TextSink::inText($this->element, $this->runs[$this->element]);
    }

    public function open(string $name, ?string $store): void
    {
        $this->ancestors[] = [$this->element, $this->name, $this->store];
        $this->store = $store;
        $this->element = $this->nextElement;
        $this->name = $name;
        $this->runs[$this->element] = 0;
        $this->nextElement++;
    }

    /**
     * closes the element that holds the token where the name is its own;
     * any other closing tag ends its run
     */
    public function close(string $name): void
    {
        if ($this->ancestors === [] || $name !== $this->name) {
            $this->endRun();

            return;
        }

        [$this->element, $this->name, $this->store]
            = array_pop($this->ancestors);
    }

    public function store(): ?string
    {
        return $this->store;
    }

    public function endRun(): void
    {
        $this->runs[$this->element]++;
    }
}
