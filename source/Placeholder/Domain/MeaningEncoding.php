<?php

declare(strict_types=1);

namespace Polunich\Zminna\Placeholder\Domain;

use Polunich\Zminna\Placeholder\Domain\RangeCoder\FrequencyTable;
use Polunich\Zminna\Placeholder\Domain\RangeCoder\RangeBounds;
use Polunich\Zminna\Placeholder\Domain\RangeCoder\RangeDecoder;
use Polunich\Zminna\Placeholder\Domain\RangeCoder\RangeEncoder;
use Polunich\Zminna\Placeholder\Domain\RangeCoder\TextEncoding;
use Polunich\Zminna\Tag\Domain\Grammar;
use Polunich\Zminna\Tag\Domain\Scanner\Scanner;
use Polunich\Zminna\Tag\Domain\Tag;
use Polunich\Zminna\Tag\Domain\Writer\Writer;

/**
 * writes what a placeholder stands for as digits and reads it back:
 * its kind, its tag and the ID of the site of the tag.
 * each symbol takes the fewer digits the likelier it is in a tag,
 * so that the digits and the frame of a placeholder
 * fit where the tag stood, also for a tag with an ID of random characters.
 *
 * a symbol of the frequency w in a table with the total t takes
 * log(t / w) digits of base 60: 8 of 402 take 0.96 of a digit,
 * and 56 of 64 take 0.03. the frequencies follow from the room in a tag:
 * an argument, its name and the space before it included,
 * takes fewer digits than characters
 * where its value is a word of small letters,
 * and the kind `Value`, the first site and the end of the arguments
 * take less than a digit together.
 * with equal frequencies the placeholder of a short tag
 * of a custom source outgrows the tag.
 * a frequency that suits a tag badly makes its placeholder longer,
 * never one that is read wrong
 *
 * @internal
 */
final class MeaningEncoding
{
    /**
     * the version of what no table tells: the order of the symbols
     * of a meaning and the arithmetic of the coder
     */
    private const VERSION = 1;

    /**
     * ends a run of symbols: a word, a name that is spelled out,
     * the numerals of a site and the arguments of a tag.
     * it is no character, so that no character of a tag is taken for it
     */
    private const END = '';

    /**
     * the frequency of each readable kind of meaning, by its name.
     * nearly every placeholder stands for a value, so that kind
     * takes 0.03 of a digit and leaves the tag its room.
     * the others take most of a digit: they stand for the tags
     * of a fallback, which fewer texts hold
     */
    private const KINDS = [
        MeaningKind::Nothing->name => 2,
        MeaningKind::FallbackEnd->name => 2,
        MeaningKind::FallbackStart->name => 4,
        MeaningKind::Value->name => 56,
    ];

    /**
     * whether the tag is one of the first site of a network.
     * a site that is no network has that ID alone,
     * so it takes 0.03 of a digit, and the numerals of another ID
     * follow half a digit
     */
    private const SITES = ['first' => 56, 'other' => 8];

    /**
     * the numerals of the ID of a site and their end,
     * which is the likelier of them, as an ID has few numerals
     */
    private const NUMERALS = ['end' => 3, 'numeral' => 2];

    /**
     * the closing tag as most authors write it takes 0.01 of a digit,
     * and each other way to write one takes a digit
     */
    private const CLOSING_TAGS = ['shortest' => 61, 'other' => 1];

    /**
     * the names of the arguments that the tags of the built-in sources
     * and formatters hold, with the frequency of each,
     * the greater the more tags hold the name.
     * each takes under a digit in place of its characters and its `=`
     */
    private const NAMES = [
        'id' => 20,
        'field' => 16,
        'meta' => 12,
        Grammar::FORMAT => 8,
        Grammar::FORMAT_PREFIX . 'decimals' => 4,
        Grammar::FORMAT_PREFIX . 'currency' => 4,
        Grammar::FORMAT_PREFIX . 'pattern' => 4,
        Grammar::FORMAT_PREFIX . 'rounding_mode' => 4,
    ];

    /**
     * in place of the name of an argument: one that is spelled out follows,
     * as a custom source gives its arguments names of its own
     */
    private const SPELLED = '=';

    /**
     * what stands in place of the name of an argument beside `NAMES`:
     * the end of the arguments, which every tag has once,
     * and the mark of a name that is spelled out
     */
    private const STARTS = [self::END => 40, self::SPELLED => 24];

    /**
     * a character of a name that is spelled out takes 0.91 of a digit,
     * and its end half a digit, as such names are short
     */
    private const SPELLED_NAMES = ['end' => 40, 'character' => 8];

    /**
     * the frequencies of the characters of a word and of its end,
     * in a table for each kind of words: those of small letters,
     * those of letters of both cases and those of capitals.
     * a character of the frequency 8 takes under a digit
     * while the total of its table is under 8 * 60 = 480,
     * as each one in a word of one case does but a separator.
     * the 62 letters and numerals cannot all have 8 under that total,
     * so in a word of both cases each takes a little over a digit.
     * the end of a word is the more frequent the shorter such words are:
     * an ID of both cases is long, a word in small letters is not
     */
    private const WORDS = [
        'small' => [
            'end' => 36,
            'small' => 8,
            'capital' => 2,
            'other' => 8,
            'separator' => 5,
        ],
        'mixed' => [
            'end' => 10,
            'small' => 8,
            'capital' => 8,
            'other' => 8,
            'separator' => 2,
        ],
        'capital' => [
            'end' => 16,
            'small' => 2,
            'capital' => 8,
            'other' => 8,
            'separator' => 5,
        ],
    ];

    /**
     * what joins the parts of a source, of a number or of a date
     */
    private const WORD_SEPARATORS = './';

    /**
     * the characters of the values that a table of `WORDS` writes
     */
    private const WORD_CHARACTERS = Grammar::PART_CHARACTERS
        . self::WORD_SEPARATORS;

    /**
     * in place of the name of a table of `WORDS`:
     * a value that holds another character is written by `TextEncoding`
     */
    private const TEXT = 'text';

    /**
     * which table of `WORDS` a word is written with:
     * most words of a tag are of small letters
     */
    private const CHOICES = [
        'small' => 12,
        'mixed' => 3,
        'capital' => 1,
        self::TEXT => 2,
    ];

    /**
     * the tables of this class, in the order they are made
     *
     * @var list<FrequencyTable>
     */
    private array $tables = [];

    private readonly RangeBounds $bounds;

    private readonly FrequencyTable $kinds;

    private readonly FrequencyTable $sites;

    private readonly FrequencyTable $numerals;

    private readonly FrequencyTable $closingTags;

    private readonly FrequencyTable $starts;

    private readonly FrequencyTable $spelledNames;

    private readonly FrequencyTable $choices;

    /** @var array<string, FrequencyTable> */
    private readonly array $words;

    private readonly TextEncoding $texts;

    private readonly string $identifier;

    public function __construct()
    {
        $this->bounds = new RangeBounds(strlen(Placeholder::DIGITS));
        $this->kinds = $this->table(self::KINDS);
        $this->sites = $this->table(self::SITES);
        $this->numerals = $this->table(
            [self::END => self::NUMERALS['end']]
                + self::each('0123456789', self::NUMERALS['numeral']),
        );
        $this->closingTags = $this->table(self::closingTagFrequencies());
        $this->starts = $this->table(self::STARTS + self::NAMES);
        $this->spelledNames = $this->table(
            [self::END => self::SPELLED_NAMES['end']] + self::each(
                Grammar::NAME_CHARACTERS,
                self::SPELLED_NAMES['character'],
            ),
        );
        $this->choices = $this->table(self::CHOICES);
        $this->words = array_map(
            fn(array $frequencies): FrequencyTable
                => $this->table(self::wordFrequencies($frequencies)),
            self::WORDS,
        );
        $this->texts = new TextEncoding($this->bounds);
        $this->identifier = self::VERSION . '-' . hash('sha256', json_encode(
            [
                $this->bounds->base,
                $this->bounds->leastWidth,
                array_column(
                    [...$this->tables, ...$this->texts->tables()],
                    'places',
                ),
            ],
            JSON_THROW_ON_ERROR,
        ));
    }

    /**
     * what tells this encoding from any other one: its version
     * and a digest of the coder and of every symbol and frequency
     */
    public function identifier(): string
    {
        return $this->identifier;
    }

    /**
     * the digits of a meaning that is readable
     *
     * @return list<int>
     *
     * @throws \DomainException for a meaning that no table holds:
     *         a closing tag that the scanner reads nowhere,
     *         or a tag with a character outside the grammar
     */
    public function encoded(Meaning $meaning): array
    {
        $encoder = new RangeEncoder($this->bounds);
        $encoder->encode($this->kinds, $meaning->kind->name);

        if ($meaning->kind === MeaningKind::FallbackEnd) {
            $encoder->encode($this->closingTags, $meaning->tagText());
        }

        if ($meaning->siteTag !== null) {
            $this->writeSite($meaning->siteTag->siteId, $encoder);
            $this->writeTag($meaning->siteTag->tag, $encoder);
        }

        return $encoder->finalize();
    }

    /**
     * @param list<int> $digits as `encoded()` gives them,
     *        with any number of zeros after them
     */
    public function decoded(array $digits): Meaning
    {
        $decoder = new RangeDecoder($digits, $this->bounds);
        $kind = $decoder->decode($this->kinds);

        if ($kind === MeaningKind::FallbackEnd->name) {
            return Meaning::fallbackEnd($decoder->decode($this->closingTags));
        }

        if ($kind === MeaningKind::Nothing->name) {
            return Meaning::nothing();
        }

        $siteId = $this->readSite($decoder);
        $opensFallback = $kind === MeaningKind::FallbackStart->name;
        $tag = $this->readTag($decoder, $opensFallback);

        if ($tag === null) {
            return Meaning::nothing();
        }

        $siteTag = new SiteTag($tag, $siteId);

        return $opensFallback
            ? Meaning::fallbackStart($siteTag)
            : Meaning::value($siteTag);
    }

    private function writeSite(int $siteId, RangeEncoder $encoder): void
    {
        if ($siteId === 1) {
            $encoder->encode($this->sites, 'first');

            return;
        }

        $encoder->encode($this->sites, 'other');
        $encoder->encode(
            $this->numerals,
            ...str_split((string) $siteId),
            ...[self::END],
        );
    }

    private function readSite(RangeDecoder $decoder): int
    {
        return $decoder->decode($this->sites) === 'first'
            ? 1
            : (int) $decoder->decodeUntil(self::END, $this->numerals);
    }

    private function writeTag(Tag $tag, RangeEncoder $encoder): void
    {
        $this->writeValue($tag->source(), $encoder);

        foreach (Writer::argumentsOf($tag) as $name => $value) {
            if (isset(self::NAMES[$name])) {
                $encoder->encode($this->starts, $name);
            } else {
                $encoder->encode($this->starts, self::SPELLED);
                $encoder->encode(
                    $this->spelledNames,
                    ...str_split($name),
                    ...[self::END],
                );
            }

            $this->writeValue($value, $encoder);
        }

        $encoder->encode($this->starts, self::END);
    }

    /**
     * the tag as the scanner reads what the writer makes
     * of the source and the arguments, or null where it reads no tag
     */
    private function readTag(RangeDecoder $decoder, bool $opensFallback): ?Tag
    {
        $source = $this->readValue($decoder);
        $arguments = [];

        while (($name = $decoder->decode($this->starts)) !== self::END) {
            if ($name === self::SPELLED) {
                $name = $decoder->decodeUntil(self::END, $this->spelledNames);
            }

            $arguments[$name] = $this->readValue($decoder);
        }

        $text = $opensFallback
            ? Writer::openingTag($source, $arguments)
            : Writer::selfClosingTag($source, $arguments);

        return (new Scanner())->tags($text)[0] ?? null;
    }

    /**
     * writes the value: a word with the table of `WORDS`
     * that takes the fewest digits for it, another text by `TextEncoding`
     */
    private function writeValue(string $value, RangeEncoder $encoder): void
    {
        if (strspn($value, self::WORD_CHARACTERS) !== strlen($value)) {
            $encoder->encode($this->choices, self::TEXT);
            $this->texts->encode($value, $encoder);

            return;
        }

        $encoder->encodeWithShortest(
            $this->choices,
            $this->words,
            ...str_split($value),
            ...[self::END],
        );
    }

    private function readValue(RangeDecoder $decoder): string
    {
        $choice = $decoder->decode($this->choices);

        return $choice === self::TEXT
            ? $this->texts->decode($decoder)
            : $decoder->decodeUntil(self::END, $this->words[$choice]);
    }

    /**
     * @param array<array-key, int> $frequencies by the symbol
     */
    private function table(array $frequencies): FrequencyTable
    {
        return $this->tables[] = new FrequencyTable(
            $frequencies,
            $this->bounds,
        );
    }

    /**
     * @return array<string, int>
     */
    private static function closingTagFrequencies(): array
    {
        $closingTags = Writer::closingTags();

        return [$closingTags[0] => self::CLOSING_TAGS['shortest']]
            + array_fill_keys($closingTags, self::CLOSING_TAGS['other']);
    }

    /**
     * the frequency of the end of a word and of each character of one,
     * by its kind
     *
     * @param array<string, int> $frequencies a table of `WORDS`
     *
     * @return array<array-key, int>
     */
    private static function wordFrequencies(array $frequencies): array
    {
        $symbols = [self::END => $frequencies['end']];

        foreach (str_split(Grammar::PART_CHARACTERS) as $character) {
            $symbols[$character] = $frequencies[match (true) {
                strtoupper($character) !== $character => 'small',
                strtolower($character) !== $character => 'capital',
                default => 'other',
            }];
        }

        return $symbols + array_fill_keys(
            str_split(self::WORD_SEPARATORS),
            $frequencies['separator'],
        );
    }

    /**
     * @return array<array-key, int>
     */
    private static function each(string $characters, int $frequency): array
    {
        return array_fill_keys(str_split($characters), $frequency);
    }
}
