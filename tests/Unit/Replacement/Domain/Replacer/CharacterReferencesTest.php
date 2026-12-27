<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Domain\Replacer;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Replacement\Domain\Replacer\CharacterReferences;

final class CharacterReferencesTest extends TestCase
{
    /**
     * a browser shows the reference as the character that it stands for
     */
    #[Test]
    public function givesAReferenceOfTheCharacter(): void
    {
        foreach (['[', ']', '(', '/', ':', '-', '<', '>'] as $character) {
            self::assertSame(
                $character,
                html_entity_decode(CharacterReferences::of($character)),
            );
        }
    }

    #[Test]
    public function leavesNoShortcodeAndNoTagInAValue(): void
    {
        $value = 'a [gallery ids=&quot;1&quot;] ((zminna source=a /)) &lt;b';

        $escaped = CharacterReferences::inValue($value);

        self::assertDoesNotMatchRegularExpression('/[\[\]]|zminna/', $escaped);
        self::assertSame(
            html_entity_decode($value),
            html_entity_decode($escaped),
        );
    }

    #[Test]
    public function namesTheReferencesOfAValue(): void
    {
        self::assertSame(
            ['&#x5B;', '&#x7A;minna'],
            CharacterReferences::writtenIn(
                CharacterReferences::inValue('[a [b ((zminna &lt;b&gt;'),
            ),
        );
        self::assertSame([], CharacterReferences::writtenIn('a &lt;b&gt;'));
    }

    #[Test]
    public function decodesTheGivenReferencesOfAPlainText(): void
    {
        self::assertSame(
            '[a] (zminna) https://example.org/ -- b',
            CharacterReferences::decoded(
                '&#x5B;a&#x5D; &#x28;&#x7A;minna) https&#x3A;/&#x2F;'
                    . 'example.org/ -&#x2D; b',
                [
                    '&#x5B;',
                    '&#x5D;',
                    '&#x28;',
                    '&#x7A;minna',
                    '&#x3A;',
                    '&#x2F;',
                    '&#x2D;',
                ],
            ),
        );
    }

    /**
     * the author of the text may have written it
     */
    #[Test]
    public function leavesAReferenceThatIsNotGiven(): void
    {
        self::assertSame(
            '[a&#x5D;',
            CharacterReferences::decoded('&#x5B;a&#x5D;', ['&#x5B;']),
        );
    }

    /**
     * code that makes a plain text of HTML turns `&lt;` and `&gt;` back,
     * so that one left in it is a text about HTML
     */
    #[Test]
    public function leavesTheReferencesThatEveryCodeDecodes(): void
    {
        $text = 'a &lt;b&gt; &amp; &quot;';

        self::assertSame(
            $text,
            CharacterReferences::decoded($text, ['&lt;', '&gt;']),
        );
    }
}
