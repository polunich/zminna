<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\Mail;

use Polunich\Zminna\Placeholder\Application\Placeholders;
use Polunich\Zminna\Replacement\Application\Replacer\PlaceholderReplacer;
use Polunich\Zminna\Replacement\Application\Replacer\WrittenCharacterReferences;
use Polunich\Zminna\Replacement\Application\Report\Notification;
use Polunich\Zminna\Replacement\Domain\TextKind;

/**
 * finishes the texts of a mail: puts the values into them in place
 * of the placeholders, which the text of a display filter brings there,
 * and characters into the plain ones in place of the references
 * that came with a value into HTML (`WrittenCharacterReferences`).
 * no tag of a mail is read
 *
 * @internal
 */
final readonly class TextFinisher
{
    public function __construct(
        private PlaceholderReplacer $placeholderReplacer,
        private Placeholders $placeholders,
        private WrittenCharacterReferences $writtenCharacterReferences,
    ) {}

    /**
     * whether the text holds a placeholder or a written reference
     */
    public function appliesTo(string $text): bool
    {
        return $this->placeholders->mayBeIn($text)
            || $this->writtenCharacterReferences->decoded($text) !== $text;
    }

    public function finished(
        string $text,
        TextKind $textKind,
        Notification $notification,
    ): string {
        return $this->placeholderReplacer->replaceWithValues(
            $textKind === TextKind::PlainText
                ? $this->writtenCharacterReferences->decoded($text)
                : $text,
            $textKind,
            $notification,
        );
    }
}
