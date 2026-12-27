<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\Data;

use Polunich\Zminna\Placeholder\Application\Placeholders;
use Polunich\Zminna\Replacement\Application\Replacer\Replacer;
use Polunich\Zminna\Replacement\Application\Report\Notification;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Tag\Domain\Scanner\Scanner;

/**
 * replaces the tags of the strings of data, each as `Replacer` does,
 * by its text kind: the kind under the query that selects it
 * or the nearest value that holds it, and the kind of the data
 * where no query does
 *
 * @internal
 */
final readonly class ReplaceTags
{
    private Scanner $scanner;

    public function __construct(
        private DataTexts $dataTexts,
        private Replacer $replacer,
        private Placeholders $placeholders,
    ) {
        $this->scanner = new Scanner();
    }

    /**
     * @template T
     *
     * @param T $data
     * @param TextKind $textKind the kind of every string
     *        that no query gives a kind
     * @param array<mixed> ...$textKinds each a set of `TextKind` by JSONPath
     *
     * @return T
     */
    public function __invoke(
        mixed $data,
        Notification $notification,
        TextKind $textKind,
        array ...$textKinds,
    ): mixed {
        return $this->dataTexts->replaced(
            $data,
            $notification,
            $textKind,
            $textKinds,
            fn(string $text): array => [
                ...$this->scanner->tags($text),
                ...$this->placeholders->tags($text),
            ],
            fn(string $text, TextKind $kind): string
                => $this->replacer->replace($text, $kind, $notification),
        );
    }
}
