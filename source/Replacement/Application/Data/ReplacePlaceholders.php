<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\Data;

use Polunich\Zminna\Placeholder\Application\Placeholders;
use Polunich\Zminna\Replacement\Application\Replacer\Replacer;
use Polunich\Zminna\Replacement\Application\Report\Notification;
use Polunich\Zminna\Replacement\Domain\TextKind;

/**
 * replaces the placeholders in the strings of data, each as `Replacer` does,
 * by its text kind: the kind under the query that selects it
 * or the nearest value that holds it, and the kind of the data
 * where no query does.
 * the tags of the strings stay as written
 *
 * @internal
 */
final readonly class ReplacePlaceholders
{
    public function __construct(
        private DataTexts $dataTexts,
        private Replacer $replacer,
        private Placeholders $placeholders,
    ) {}

    /**
     * @template T
     *
     * @param T $data
     * @param TextKind $textKind the kind of every string
     *        that no query gives a kind
     * @param array<mixed> $textKinds `TextKind` by JSONPath
     *
     * @return T
     */
    public function __invoke(
        mixed $data,
        Notification $notification,
        TextKind $textKind,
        array $textKinds,
    ): mixed {
        return $this->dataTexts->replaced(
            $data,
            $notification,
            $textKind,
            [$textKinds],
            $this->placeholders->tags(...),
            fn(string $text, TextKind $kind): string => $this->replacer
                ->replacePlaceholders($text, $kind, $notification),
        );
    }
}
