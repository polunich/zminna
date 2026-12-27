<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Application\Trimming;

use Polunich\Zminna\Replacement\Application\Trimming\CutText;
use Polunich\Zminna\Replacement\Application\Trimming\WordTrimming;

/**
 * trims as WordPress does, without WordPress:
 * it drops the tags of a text and keeps the content of each element,
 * where WordPress drops that of a script and of a style
 */
final class WordTrimmingFake implements WordTrimming
{
    public function __construct(public bool $countsCharacters = true) {}

    public function countsCharacters(): bool
    {
        return $this->countsCharacters;
    }

    public function cutText(string $text, int $characterCount): ?CutText
    {
        $characters = mb_str_split(trim(
            (string) preg_replace('/[\n\r\t ]+/', ' ', strip_tags($text)),
            ' ',
        ));

        if (count($characters) <= $characterCount) {
            return null;
        }

        $kept = array_slice($characters, 0, $characterCount + 1);
        array_pop($kept);

        return new CutText(
            implode('', $kept),
            implode('', array_slice($characters, count($kept))),
        );
    }
}
