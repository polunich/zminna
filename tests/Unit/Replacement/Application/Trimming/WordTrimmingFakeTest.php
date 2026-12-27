<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Application\Trimming;

use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Replacement\Application\Trimming\CutText;

/**
 * the fake cuts a text as the trimming of WordPress does
 */
final class WordTrimmingFakeTest extends TestCase
{
    #[Test]
    #[DataProviderExternal(WordTrimmingCases::class, 'cutTexts')]
    public function cutsATextAfterTheNumberOfCharacters(
        string $text,
        int $characterCount,
        string $kept,
        string $dropped,
    ): void {
        $cutText = (new WordTrimmingFake())->cutText($text, $characterCount);

        self::assertEquals(new CutText($kept, $dropped), $cutText);
    }

    #[Test]
    #[DataProviderExternal(WordTrimmingCases::class, 'wholeTexts')]
    public function cutsNoTextThatTheNumberOfCharactersHolds(
        string $text,
        int $characterCount,
    ): void {
        $cutText = (new WordTrimmingFake())->cutText($text, $characterCount);

        self::assertNull($cutText);
    }
}
