<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tag\Domain\Scanner;

use Polunich\Zminna\Tag\Domain\Character;
use Polunich\Zminna\Tag\Domain\Grammar;
use Polunich\Zminna\Tag\Domain\Value;

/**
 * reads the value of an argument, which is any text of one line:
 * it ends where the tag ends,
 * or before whitespace, a word and `=`, which start the next argument.
 *
 * a character that would end the value, start markup or a shortcode
 * stands in it as a reference (`Character`),
 * and `Wordpress`, which WordPress rewrites, holds one
 *
 * @internal
 */
final class ValueScanner
{
    /**
     * the control characters of ASCII, line breaks among them:
     * a value that reaches one before its end has no end
     */
    private const CONTROL_CHARACTERS
        = "\x00\x01\x02\x03\x04\x05\x06\x07\x08\t\n\v\f\r\x0E\x0F"
        . "\x10\x11\x12\x13\x14\x15\x16\x17\x18\x19\x1A\e\x1C\x1D\x1E\x1F\x7F";

    /**
     * the bytes that may be more than a character of the value
     */
    private const STOPS = self::CONTROL_CHARACTERS
        . Grammar::SPACE
        . Grammar::EQUALS_SIGN
        . '()<[]'
        . Character::FORM_STARTS;

    /**
     * the word before a `=` that starts an argument
     */
    private const ARGUMENT_WORD
        = '/\A' . Grammar::ARGUMENT_WORD_CHARACTERS . '++\z/u';

    /**
     * the start of an element, of a comment
     * or of what a browser reads as one
     */
    private const MARKUP_START = '/\G<[a-z!?]/i';

    /**
     * what the scanner has read of the value
     */
    private string $value = '';

    /**
     * the count of the parentheses that the value opens and does not close
     */
    private int $openCount = 0;

    /**
     * the offset of the word after whitespace that no `=` has followed,
     * or null where no argument can start
     */
    private ?int $wordStart = null;

    private function __construct(
        private readonly Grammar $grammar,
        private readonly string $text,
        private readonly int $start,
        private int $offset,
    ) {}

    /**
     * the value that starts at the offset, or its defect
     */
    public static function valueAt(
        Grammar $grammar,
        string $text,
        int $offset,
    ): Value|Token {
        return (new self($grammar, $text, $offset, $offset))->scan();
    }

    /**
     * reads the value stop by stop, each byte of it once,
     * so that the time grows with the length alone
     */
    private function scan(): Value|Token
    {
        do {
            $length = strcspn($this->text, self::STOPS, $this->offset);
            $this->value .= substr($this->text, $this->offset, $length);
            $this->offset += $length;
            $end = $this->readStop();
        } while ($end === null);

        return $end;
    }

    /**
     * reads what stands at a stop:
     * null where the value goes on after it
     */
    private function readStop(): Value|Token|null
    {
        $stop = substr($this->text, $this->offset, 1);

        return match (true) {
            $stop === '',
            str_contains(self::CONTROL_CHARACTERS, $stop)
                => $this->defect(Defect::MissingEnd),
            $stop === Grammar::EQUALS_SIGN => $this->readEqualsSign(),
            $stop === '(' => $this->readOpeningParenthesis(),
            $stop === ')' => $this->readClosingParenthesis(),
            $stop === '<' => $this->readLessThanSign(),
            $stop === '[', $stop === ']'
                => $this->defect(Defect::InvalidValue),
            default => $this->readCharacter(),
        };
    }

    /**
     * the end of the value where a word that starts an argument
     * stands before the `=`
     */
    private function readEqualsSign(): Value|Token|null
    {
        $wordStart = $this->wordStart ?? $this->offset;
        $this->wordStart = null;
        $length = $this->offset - $wordStart;
        $word = substr($this->text, $wordStart, $length);

        if (preg_match(self::ARGUMENT_WORD, $word) !== 1) {
            return $this->readPlain();
        }

        $this->value = substr($this->value, 0, -$length);

        return $this->end($wordStart);
    }

    /**
     * two in a row may start another tag, so that no value holds them
     * and the scan of a text stays linear
     */
    private function readOpeningParenthesis(): ?Token
    {
        if ($this->startsWith(Grammar::START)) {
            return $this->defect(Defect::MissingEnd);
        }

        $this->openCount++;

        return $this->readPlain();
    }

    /**
     * a parenthesis that closes one of the value belongs to it,
     * and so does one that no other follows;
     * `/))` ends the tag wherever it stands
     */
    private function readClosingParenthesis(): Value|Token|null
    {
        $isTagEnd = $this->startsWith(Grammar::END);

        if (
            $isTagEnd
            && $this->text[$this->offset - 1] === Grammar::CLOSING_MARK
        ) {
            $this->value = substr($this->value, 0, -1);

            return $this->end($this->offset - 1);
        }

        if ($this->openCount > 0) {
            $this->openCount--;

            return $this->readPlain();
        }

        return $isTagEnd ? $this->end($this->offset) : $this->readPlain();
    }

    /**
     * an element that ends here holds the start of the tag and not its end
     */
    private function readLessThanSign(): ?Token
    {
        if ($this->startsWith('</')) {
            return $this->defect(Defect::MissingEnd);
        }

        $isMarkup = preg_match(
            self::MARKUP_START,
            $this->text,
            offset: $this->offset,
        ) === 1;

        return $isMarkup
            ? $this->defect(Defect::InvalidValue)
            : $this->readPlain();
    }

    /**
     * reads a character in the form that the text holds it in;
     * whitespace reads as one space, however much of it there is
     */
    private function readCharacter(): ?Token
    {
        $character = Character::at($this->text, $this->offset);

        if ($character->text === null) {
            return $this->defect(Defect::InvalidValue);
        }

        $this->offset = $character->end;

        if ($character->text !== Grammar::SPACE) {
            $this->value .= $character->text;

            return null;
        }

        $this->wordStart = $this->offset;

        if (!str_ends_with($this->value, Grammar::SPACE)) {
            $this->value .= Grammar::SPACE;
        }

        return null;
    }

    /**
     * reads the byte as it is
     */
    private function readPlain(): null
    {
        $this->value .= $this->text[$this->offset];
        $this->offset++;

        return null;
    }

    /**
     * the value up to the end, without the spaces around it, or its defect
     */
    private function end(int $end): Value|Token
    {
        $written = substr($this->text, $this->start, $end - $this->start);
        $rewrittenWord = strpos($written, Grammar::REWRITTEN_WORD);

        if ($rewrittenWord !== false) {
            return new Token(
                $this->start + $rewrittenWord,
                Defect::InvalidValue,
            );
        }

        $value = trim($this->value, Grammar::SPACE);

        return $this->grammar->acceptsValue($value)
            ? new Value($value, $end)
            : new Token($this->start, Defect::InvalidValue);
    }

    private function defect(Defect $defect): Token
    {
        return new Token($this->offset, $defect);
    }

    private function startsWith(string $literal): bool
    {
        return substr($this->text, $this->offset, strlen($literal))
            === $literal;
    }
}
