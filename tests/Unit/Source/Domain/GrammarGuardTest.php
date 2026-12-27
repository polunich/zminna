<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Domain;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Source\Domain\GrammarGuard;

final class GrammarGuardTest extends TestCase
{
    /**
     * @return iterable<string, array{\Closure(GrammarGuard): void, string}>
     */
    public static function refusals(): iterable
    {
        yield 'name outside the grammar' => [
            static fn(GrammarGuard $guard) => $guard->requireName('Id'),
            '"Id" cannot name an argument of a source or of a formatter.'
                . ' a name is a lowercase letter, then lowercase letters,'
                . ' digits and "_".',
        ];
        yield 'integer in place of a name' => [
            static fn(GrammarGuard $guard) => $guard->requireName(5),
            '5 cannot name an argument of a source or of a formatter.'
                . ' a name is a lowercase letter, then lowercase letters,'
                . ' digits and "_".',
        ];
        yield 'name of an argument outside the grammar' => [
            static fn(GrammarGuard $guard) => $guard->requireArgumentName('Id'),
            '"Id" cannot name an argument of a source or of a formatter.'
                . ' a name is a lowercase letter, then lowercase letters,'
                . ' digits and "_".',
        ];
        yield 'reserved name of an argument' => [
            static fn(GrammarGuard $guard) => $guard
                ->requireArgumentName('source'),
            'a source gets no argument of the name "source". the names'
                . ' "source", "format" and those that start with "format_"'
                . ' are reserved.',
        ];
        yield 'value outside the grammar' => [
            static fn(GrammarGuard $guard) => $guard->requireValue("a\tb"),
            '"a\tb" cannot be the value of an argument of a tag. a value is'
                . ' one line of text in UTF-8, not empty, without a control'
                . ' character such as a tab, a space at either end, two'
                . ' spaces in a row, a no-break space, a zero-width space or'
                . ' a character reference of HTML.',
        ];
    }

    /**
     * @param \Closure(GrammarGuard): void $require
     */
    #[Test]
    #[DataProvider('refusals')]
    public function tellsWhatARefusedNameOrValueBreaks(
        \Closure $require,
        string $message,
    ): void {
        $this->expectExceptionObject(new \InvalidArgumentException($message));

        $require(new GrammarGuard());
    }

    /**
     * an argument of a formatter may have a reserved name
     */
    #[Test]
    public function letsANameAnArgumentAndAValueOfTheGrammarThrough(): void
    {
        $guard = new GrammarGuard();
        $this->expectNotToPerformAssertions();

        $guard->requireName('source');
        $guard->requireArgumentName('event_id');
        $guard->requireValue('Dubai Opera, 10:30');
    }
}
