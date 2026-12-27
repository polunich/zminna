<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Application\Trimming;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Placeholder\Application\Placeholders;
use Polunich\Zminna\Placeholder\Domain\Meaning;
use Polunich\Zminna\Placeholder\Domain\Placeholder;
use Polunich\Zminna\Replacement\Application\Trimming\DropCutPlaceholder;
use Polunich\Zminna\Tests\Unit\Placeholder\Application\SigningKeyStub;
use Polunich\Zminna\Tests\Unit\Shared\Application\RuntimeCacheStub;

final class DropCutPlaceholderTest extends TestCase
{
    private Placeholders $placeholders;

    private WordTrimmingFake $wordTrimming;

    private DropCutPlaceholder $dropCutPlaceholder;

    protected function setUp(): void
    {
        $this->placeholders = new Placeholders(
            new SigningKeyStub(),
            new RuntimeCacheStub(),
        );
        $this->wordTrimming = new WordTrimmingFake();
        $this->dropCutPlaceholder = new DropCutPlaceholder(
            $this->placeholders,
            $this->wordTrimming,
        );
    }

    /**
     * how many bytes of the placeholder the trim keeps,
     * counted from its end where the number is below zero
     *
     * @return iterable<string, array{int}>
     */
    public static function lengthsKeptOfAPlaceholder(): iterable
    {
        yield 'first byte' => [1];
        yield 'prefix' => [strlen(Placeholder::PREFIX)];
        yield 'all but the last byte' => [-1];
    }

    #[Test]
    #[DataProvider('lengthsKeptOfAPlaceholder')]
    public function dropsWhatIsLeftOfAPlaceholderThatTheTrimCuts(
        int $keptLength,
    ): void {
        $placeholder = $this->placeholders->of(Meaning::nothing());
        $kept = 'x ' . substr($placeholder, 0, $keptLength);

        $text = ($this->dropCutPlaceholder)(
            $kept . '...',
            strlen($kept),
            '...',
            'x ' . $placeholder . ' y',
        );

        self::assertSame('x ...', $text);
    }

    #[Test]
    public function keepsAPlaceholderThatTheTrimKeepsWhole(): void
    {
        $placeholder = $this->placeholders->of(Meaning::nothing());
        $kept = 'x ' . $placeholder;

        $text = ($this->dropCutPlaceholder)(
            $kept . '...',
            strlen($kept),
            '...',
            'x ' . $placeholder . ' y',
        );

        self::assertSame('x ' . $placeholder . '...', $text);
    }

    #[Test]
    public function keepsThePlaceholdersBeforeTheOneThatTheTrimCuts(): void
    {
        $placeholder = $this->placeholders->of(Meaning::nothing());
        $kept = $placeholder . ' ' . substr($placeholder, 0, 3);

        $text = ($this->dropCutPlaceholder)(
            $kept . '...',
            strlen($kept),
            '...',
            $placeholder . ' ' . $placeholder,
        );

        self::assertSame($placeholder . ' ...', $text);
    }

    /**
     * a trim by words cuts no placeholder:
     * a text that ends in a part of one comes from other code
     */
    #[Test]
    public function keepsATextWhereWordPressCountsWords(): void
    {
        $this->wordTrimming->countsCharacters = false;
        $placeholder = $this->placeholders->of(Meaning::nothing());
        $kept = 'x ' . substr($placeholder, 0, 3);

        $text = ($this->dropCutPlaceholder)(
            $kept . '...',
            strlen($kept),
            '...',
            'x ' . $placeholder . ' y',
        );

        self::assertSame($kept . '...', $text);
    }

    /**
     * a trim gives what it keeps of the original text:
     * any other trimmed text comes from other code
     */
    #[Test]
    public function keepsATrimmedTextThatTheTrimDoesNotMake(): void
    {
        $placeholder = $this->placeholders->of(Meaning::nothing());

        $text = ($this->dropCutPlaceholder)(
            'other...',
            strlen('x ') + 3,
            '...',
            'x ' . $placeholder . ' y',
        );

        self::assertSame('other...', $text);
    }

    #[Test]
    public function keepsATextThatTheNumberOfCharactersHolds(): void
    {
        $placeholder = $this->placeholders->of(Meaning::nothing());
        $whole = 'x ' . $placeholder;

        $text = ($this->dropCutPlaceholder)(
            $whole,
            strlen($whole),
            '...',
            $whole,
        );

        self::assertSame($whole, $text);
    }
}
