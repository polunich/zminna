<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Application\Replacer;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Replacement\Application\Replacer\LatePlaceholderReplacer;

final class LatePlaceholderReplacerTest extends TestCase
{
    /**
     * objects built without the replacer would give the texts
     * of sources and formatters with their placeholders, in silence
     */
    #[Test]
    public function refusesATextUntilAReplacerServesIt(): void
    {
        $latePlaceholderReplacer = new LatePlaceholderReplacer();

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(
            'the replacer of the placeholders in the texts of sources and'
                . ' formatters is not set. call setPlaceholderReplacer() before'
                . ' a source is read.',
        );

        $latePlaceholderReplacer->replace('t');
    }
}
