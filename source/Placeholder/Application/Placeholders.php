<?php

declare(strict_types=1);

namespace Polunich\Zminna\Placeholder\Application;

use Polunich\Zminna\Placeholder\Domain\Meaning;
use Polunich\Zminna\Placeholder\Domain\MeaningEncoding;
use Polunich\Zminna\Placeholder\Domain\Occurrences;
use Polunich\Zminna\Placeholder\Domain\Placeholder;
use Polunich\Zminna\Shared\Application\RuntimeCache;
use Polunich\Zminna\Shared\Application\RuntimeCachedObject;
use Polunich\Zminna\Tag\Domain\Tag;

/**
 * writes placeholders and finds the placeholders of a text.
 * a placeholder says by itself what it stands for, under a signature,
 * so that a text that other code keeps is read in any later request
 *
 * @internal
 */
final class Placeholders
{
    /**
     * how many digits the signature has: a string that the site did not sign
     * passes once in 60^11, about 2^65. it is the least number of digits
     * that holds the 64 bits below which NIST SP 800-107 discourages
     * the tag of a MAC, and each further digit leaves fewer tags
     * a placeholder of their length
     */
    private const SIGNATURE_LENGTH = 11;

    /**
     * the most hexadecimal digits of the hash that a digit of the signature
     * is made of: as many as an integer of 32 bits holds
     */
    private const MAX_HASH_SHARE = 7;

    /**
     * a flush of the cache of WordPress ends the known placeholders,
     * by which a process that runs for long frees the memory:
     * each is read again from its text
     *
     * @var RuntimeCachedObject<KnownPlaceholders>
     */
    private readonly RuntimeCachedObject $known;

    /**
     * made for the first tag, as most requests show none
     */
    private ?MeaningEncoding $encoding = null;

    private readonly Placeholder $unreadable;

    public function __construct(
        private readonly SigningKey $key,
        RuntimeCache $runtimeCache,
    ) {
        $this->known = new RuntimeCachedObject(
            $runtimeCache,
            static fn(): KnownPlaceholders => new KnownPlaceholders(
                strlen(Placeholder::PREFIX) + self::SIGNATURE_LENGTH,
            ),
        );
        $this->unreadable = Placeholder::unreadable();
    }

    /**
     * whether placeholders are written and read yet: the key of the site
     * signs them, so that any later request reads what this one writes
     */
    public function areAvailable(): bool
    {
        return $this->key->isAvailable();
    }

    /**
     * the placeholder of the meaning,
     * as long as the part of a text that it takes the place of,
     * or longer where the meaning does not fit
     */
    public function of(Meaning $meaning, int $length = 0): string
    {
        $code = '';

        foreach ($this->encoding()->encoded($meaning) as $digit) {
            $code .= Placeholder::DIGITS[$digit];
        }

        // the zeros after the code say nothing
        $code = str_pad(
            $code === '' ? Placeholder::DIGITS[0] : $code,
            $length
                - strlen(Placeholder::PREFIX . Placeholder::END)
                - self::SIGNATURE_LENGTH,
            Placeholder::DIGITS[0],
        );
        $text = Placeholder::PREFIX
            . $this->signature($code)
            . $code
            . Placeholder::END;
        $known = $this->known->current();

        if ($known->placeholder($text) === null) {
            $known->add(new Placeholder($text, $meaning));
        }

        return $text;
    }

    /**
     * whether the text may hold a placeholder: whether `in()` finds one
     * once placeholders are available
     */
    public function mayBeIn(string $text): bool
    {
        return str_contains($text, Placeholder::PREFIX)
            || self::inAnotherCase($text, $this->known->current())->valid();
    }

    /**
     * the placeholders of the text.
     * a string that starts with the prefix is one, whole or cut.
     * a string in another case is one, which nobody can read any more,
     * only where it starts as a known placeholder does, signature and all:
     * anything else that starts with those letters is a word of its author.
     * the search takes a time in proportion to the length of the text,
     * whatever the text holds.
     * it finds none until placeholders are available:
     * nothing tells what one says, so that it stays for whoever reads it later
     */
    public function in(string $text): Occurrences
    {
        if (!$this->areAvailable()) {
            return new Occurrences([], [], []);
        }

        $known = $this->known->current();
        $starts = [];
        $ends = [];
        $placeholders = [];

        foreach (self::prefixed($text) as $start => $end) {
            $match = substr($text, $start, $end - $start);
            $starts[] = $start;
            $ends[] = $end;
            $placeholders[] = $known->placeholder($match)
                ?? $this->read($match, $known);
        }

        // the strings in another case come second:
        // one may stand before the placeholder that it copies,
        // which the loop above makes known
        $prefixedCount = count($starts);

        foreach (self::inAnotherCase($text, $known) as $start => $end) {
            $starts[] = $start;
            $ends[] = $end;
            $placeholders[] = $this->unreadable;
        }

        return count($starts) === $prefixedCount
            ? new Occurrences($starts, $ends, $placeholders)
            : self::inOrder($starts, $ends, $placeholders);
    }

    /**
     * the tags of the placeholders of the text
     *
     * @return list<Tag>
     */
    public function tags(string $text): array
    {
        $tags = [];

        foreach ($this->in($text)->placeholders as $placeholder) {
            $siteTag = $placeholder->meaning->siteTag;

            if ($siteTag !== null) {
                $tags[] = $siteTag->tag;
            }
        }

        return $tags;
    }

    /**
     * the placeholder that the text is, which becomes a known one,
     * or the unreadable one where the text is cut or the site did not sign it
     */
    private function read(string $text, KnownPlaceholders $known): Placeholder
    {
        $digits = substr($text, strlen(Placeholder::PREFIX), -1);
        $signature = substr($digits, 0, self::SIGNATURE_LENGTH);
        $code = substr($digits, self::SIGNATURE_LENGTH);

        if (
            !str_ends_with($text, Placeholder::END)
            || !hash_equals($this->signature($code), $signature)
        ) {
            return $this->unreadable;
        }

        $placeholder = new Placeholder(
            $text,
            $this->encoding()->decoded(array_map(
                static fn(string $digit): int
                    => (int) strpos(Placeholder::DIGITS, $digit),
                str_split($code),
            )),
        );
        $known->add($placeholder);

        return $placeholder;
    }

    /**
     * the strings by their offsets in the text,
     * without one that starts inside another one, which is a part of it
     *
     * @param list<int> $starts
     * @param list<int> $ends
     * @param list<Placeholder> $placeholders
     */
    private static function inOrder(
        array $starts,
        array $ends,
        array $placeholders,
    ): Occurrences {
        asort($starts);
        $orderedStarts = [];
        $orderedEnds = [];
        $orderedPlaceholders = [];
        $searched = 0;

        foreach ($starts as $i => $start) {
            if ($start >= $searched) {
                $searched = $ends[$i];
                $orderedStarts[] = $start;
                $orderedEnds[] = $searched;
                $orderedPlaceholders[] = $placeholders[$i];
            }
        }

        return new Occurrences(
            $orderedStarts,
            $orderedEnds,
            $orderedPlaceholders,
        );
    }

    /**
     * the offset after each string that starts with the prefix,
     * by the offset of the string: the prefix, the digits after it
     * and the end, unless that letter starts the next placeholder
     *
     * @return \Generator<int, int>
     */
    private static function prefixed(string $text): \Generator
    {
        $prefixLength = strlen(Placeholder::PREFIX);
        $offset = 0;

        while (
            ($start = strpos($text, Placeholder::PREFIX, $offset)) !== false
        ) {
            $offset = $start + $prefixLength;
            $offset += strspn($text, Placeholder::DIGITS, $offset);

            if (
                ($text[$offset] ?? '') === Placeholder::END
                && substr_compare(
                    $text,
                    Placeholder::PREFIX,
                    $offset,
                    $prefixLength,
                ) !== 0
            ) {
                $offset += strlen(Placeholder::END);
            }

            yield $start => $offset;
        }
    }

    /**
     * the offset after each string
     * that is a known placeholder in another case, whole or cut,
     * by the offset of the string.
     * the text is brought to small letters once and searched there:
     * a search that ignores the case reads the rest of the text at each call
     *
     * @return \Generator<int, int>
     */
    private static function inAnotherCase(
        string $text,
        KnownPlaceholders $known,
    ): \Generator {
        if (
            $known->isEmpty()
            || stripos($text, Placeholder::PREFIX) === false
        ) {
            return;
        }

        $small = strtolower($text);
        $prefix = strtolower(Placeholder::PREFIX);
        $reach = strlen($prefix) - 1;
        $offset = 0;

        while (($start = strpos($small, $prefix, $offset)) !== false) {
            $offset = $start + strlen($prefix);

            // `prefixed()` finds this one
            if (substr($text, $start, strlen($prefix)) === Placeholder::PREFIX) {
                continue;
            }

            $length = $known->lengthAt($small, $start);

            if ($length === 0) {
                continue;
            }

            // the last letters of the string may begin the next prefix,
            // as a placeholder ends in the letter that a prefix starts with:
            // the next string starts there
            $next = strpos(
                substr($small, $start + $length - $reach, 2 * $reach),
                $prefix,
            );
            $offset = $start + $length
                - ($next === false ? 0 : $reach - $next);

            yield $start => $offset;
        }
    }

    private function encoding(): MeaningEncoding
    {
        return $this->encoding ??= new MeaningEncoding();
    }

    /**
     * the signature of the code, together with all that tells
     * what the code means, the encoding and the digits:
     * a placeholder that another encoding wrote is unreadable.
     * each digit of the signature is made of a share of the hash of its own,
     * all of one length: a shorter hash shortens each share
     * and leaves no digit without one
     */
    private function signature(string $code): string
    {
        $hash = hash_hmac(
            SigningKey::HASH_ALGORITHM,
            implode(' ', [
                $this->encoding()->identifier(),
                Placeholder::DIGITS,
                $code,
            ]),
            $this->key->bytes(),
        );
        $share = min(
            self::MAX_HASH_SHARE,
            intdiv(strlen($hash), self::SIGNATURE_LENGTH),
        );
        $signature = '';

        for ($i = 0; $i < self::SIGNATURE_LENGTH; $i++) {
            $number = intval(substr($hash, $i * $share, $share), 16);
            $signature .= Placeholder::DIGITS[
                $number % strlen(Placeholder::DIGITS)
            ];
        }

        return $signature;
    }
}
