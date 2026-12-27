<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Replacement\Presentation\Hook;

/**
 * a callback of a filter that shows a text in each of its calls,
 * as one that shows the title of a post does, and passes on what it got.
 * it records the texts and how many of its calls ran inside each other
 */
final class ShowingFilterSpy
{
    /**
     * a number of calls inside each other that only an endless read reaches:
     * a read that ends makes a few.
     * from it on the callback shows no text,
     * so that an endless read fails a test and not the process
     */
    public const ENDLESS_CALL_COUNT = 10;

    /**
     * @var list<string>
     */
    public array $texts = [];

    public int $greatestRunningCount = 0;

    private int $runningCount = 0;

    /**
     * @param \Closure(): string $shown
     */
    public function __construct(private readonly \Closure $shown) {}

    public function filter(mixed $given): mixed
    {
        $this->runningCount++;
        $this->greatestRunningCount = max(
            $this->greatestRunningCount,
            $this->runningCount,
        );

        if ($this->runningCount < self::ENDLESS_CALL_COUNT) {
            $this->texts[] = ($this->shown)();
        }

        $this->runningCount--;

        return $given;
    }
}
