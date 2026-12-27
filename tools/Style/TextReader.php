<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\Style;

/**
 * the text of the files that the rules of style read, each read once
 */
final class TextReader
{
    /**
     * @var array<string, string>
     */
    private array $texts = [];

    /**
     * @throws \RuntimeException when the file cannot be read
     */
    public function text(string $file): string
    {
        return $this->texts[$file] ??= self::read($file);
    }

    /**
     * the line of the file that holds the byte at the given offset,
     * without its line break
     */
    public function lineAt(string $file, int $offset): string
    {
        $text = $this->text($file);
        $start = strrpos(substr($text, 0, $offset), "\n");
        $start = $start === false ? 0 : $start + 1;
        $end = strpos($text, "\n", $offset);

        $end = $end === false ? strlen($text) : $end;

        return substr($text, $start, $end - $start);
    }

    /**
     * the spaces and tabs that open the line at the given offset
     */
    public function indentationAt(string $file, int $offset): string
    {
        $line = $this->lineAt($file, $offset);

        return substr($line, 0, strspn($line, " \t"));
    }

    /**
     * the text of the last token before the offset
     * that is neither white space nor a comment, or null when there is none
     */
    public function tokenBefore(string $file, int $offset): ?string
    {
        $found = null;

        foreach ($this->tokensAndComments($file)[0] as [$start, $text]) {
            if ($start >= $offset) {
                break;
            }

            $found = $text;
        }

        return $found;
    }

    /**
     * the offset of the first token at or after the given offset
     * that is one of the given texts, or null when there is none.
     * white space and comments are never found
     *
     * @param list<string> $texts
     */
    public function offsetOfToken(
        string $file,
        int $offset,
        array $texts,
    ): ?int {
        foreach ($this->tokensAndComments($file)[0] as [$start, $text]) {
            if ($start >= $offset && in_array($text, $texts, true)) {
                return $start;
            }
        }

        return null;
    }

    /**
     * whether a token that is neither white space nor a comment
     * starts at or after the first offset and before the second one
     */
    public function hasTokenBetween(string $file, int $start, int $end): bool
    {
        foreach ($this->tokensAndComments($file)[0] as [$offset]) {
            if ($offset >= $start && $offset < $end) {
                return true;
            }
        }

        return false;
    }

    /**
     * whether a comment starts at or after the first offset
     * and before the second one
     */
    public function hasCommentBetween(string $file, int $start, int $end): bool
    {
        foreach ($this->tokensAndComments($file)[1] as $comment) {
            if ($comment >= $start && $comment < $end) {
                return true;
            }
        }

        return false;
    }

    /**
     * whether a line break lies at or after the first offset
     * and before the second one
     */
    public function hasLineBreakBetween(
        string $file,
        int $start,
        int $end,
    ): bool {
        return str_contains(
            substr($this->text($file), $start, $end - $start),
            "\n",
        );
    }

    /**
     * whether the line at the given offset
     * holds nothing but spaces and tabs before that offset
     */
    public function opensLine(string $file, int $offset): bool
    {
        $text = $this->text($file);
        $start = strrpos(substr($text, 0, $offset), "\n");
        $start = $start === false ? 0 : $start + 1;

        return trim(substr($text, $start, $offset - $start), " \t") === '';
    }

    /**
     * whether the line at the given offset
     * holds nothing but spaces and tabs from that offset on
     */
    public function closesLine(string $file, int $offset): bool
    {
        $text = $this->text($file);

        return trim(
            substr($text, $offset, strcspn($text, "\n", $offset)),
            " \t",
        ) === '';
    }

    private static function read(string $file): string
    {
        $text = is_readable($file) ? file_get_contents($file) : false;

        if ($text === false) {
            throw new \RuntimeException(sprintf(
                'the style of the file %s cannot be checked, since the file is missing or not readable.',
                $file,
            ));
        }

        return $text;
    }

    /**
     * the offset and the text of each token of a file
     * that is neither white space nor a comment,
     * and the offset of each comment
     *
     * @return array{list<array{int, string}>, list<int>}
     */
    private function tokensAndComments(string $file): array
    {
        $offset = 0;
        $tokens = [];
        $comments = [];

        foreach (token_get_all($this->text($file)) as $token) {
            $text = is_array($token) ? $token[1] : $token;
            $kind = is_array($token) ? $token[0] : null;

            if ($kind === T_COMMENT || $kind === T_DOC_COMMENT) {
                $comments[] = $offset;
            } elseif ($kind !== T_WHITESPACE) {
                $tokens[] = [$offset, $text];
            }

            $offset += strlen($text);
        }

        return [$tokens, $comments];
    }
}
