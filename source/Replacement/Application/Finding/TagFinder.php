<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\Finding;

use Polunich\Zminna\Replacement\Application\TextSink\TextSinks;
use Polunich\Zminna\Replacement\Domain\Replacer\TextTags;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Tag\Domain\Scanner\Scanner;

/**
 * finds the tags of a text of a kind and what a page does with each,
 * for the replacement of the tags and for the search of them alike,
 * so that an editor finds what a page shows. it reads no source
 *
 * @internal
 */
final readonly class TagFinder
{
    private Scanner $scanner;

    public function __construct(
        private TextSinks $textSinks,
    ) {
        $this->scanner = new Scanner();
    }

    public function tags(string $text, TextKind $textKind): TextTags
    {
        $tokens = $this->scanner->tokens($text);

        return new TextTags(
            $textKind,
            $text,
            $tokens,
            // where nothing tells the text sinks, each tag stays as written
            $this->textSinks->of(
                $textKind,
                $text,
                $tokens->starts,
                $tokens->ends,
            ) ?? [],
        );
    }
}
