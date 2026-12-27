<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Application\Reading;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Source\Application\Reading\QueuedTags;
use Polunich\Zminna\Tag\Domain\Tag;

final class QueuedTagsTest extends TestCase
{
    #[Test]
    public function givesTheTagsOfAnObjectToTheFirstTakeAlone(): void
    {
        $tag = new Tag('((zminna source=acme/a /))', 'acme/a', [], false);
        $holder = new \stdClass();
        $queuedTags = new QueuedTags();
        $queuedTags->add(1, [$holder], static fn(): array => [$tag]);

        $first = $queuedTags->take(1);
        $second = $queuedTags->take(1);

        self::assertSame([[$tag], []], [$first, $second]);
    }
}
