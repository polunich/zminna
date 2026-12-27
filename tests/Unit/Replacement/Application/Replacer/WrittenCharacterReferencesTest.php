<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Application\Replacer;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Replacement\Application\Replacer\WrittenCharacterReferences;

final class WrittenCharacterReferencesTest extends TestCase
{
    #[Test]
    public function turnsEveryReferenceBackThatWasWritten(): void
    {
        $writtenCharacterReferences = new WrittenCharacterReferences();
        $writtenCharacterReferences->add(['&#x5B;']);
        $writtenCharacterReferences->add([]);
        $writtenCharacterReferences->add(['&#x5D;']);

        self::assertSame(
            '[a] &#x2F;b',
            $writtenCharacterReferences->decoded('&#x5B;a&#x5D; &#x2F;b'),
        );
    }

    #[Test]
    public function leavesATextAsItIsWhereNoReferenceWasWritten(): void
    {
        self::assertSame(
            '&#x5B;a&#x5D;',
            (new WrittenCharacterReferences())->decoded('&#x5B;a&#x5D;'),
        );
    }
}
