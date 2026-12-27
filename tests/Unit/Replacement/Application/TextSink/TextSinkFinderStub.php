<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Application\TextSink;

use Polunich\Zminna\Replacement\Application\TextSink\TextSinkFinder;
use Polunich\Zminna\Replacement\Domain\TextSink;

/**
 * a finder that gives the text sinks that a test names,
 * by the index of a span, whatever the text,
 * or null as for a text that cannot be read
 */
final readonly class TextSinkFinderStub implements TextSinkFinder
{
    /**
     * @param array<int, TextSink>|null $sinks
     */
    public function __construct(private ?array $sinks) {}

    public function sinks(string $text, array $starts, array $ends): ?array
    {
        return $this->sinks;
    }
}
