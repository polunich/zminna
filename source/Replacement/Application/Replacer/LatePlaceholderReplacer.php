<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\Replacer;

use Polunich\Zminna\Replacement\Application\Report\Notification;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Source\Application\Reading\PlaceholderReplacer as SourcePlaceholderReplacer;

/**
 * puts the values into the texts that sources and formatters give.
 * the reader of values needs a replacer, and the replacer needs the reader,
 * so the replacer is set once both are built
 *
 * @internal
 */
final class LatePlaceholderReplacer implements SourcePlaceholderReplacer
{
    private ?PlaceholderReplacer $placeholderReplacer = null;

    public function setPlaceholderReplacer(
        PlaceholderReplacer $placeholderReplacer,
    ): void {
        $this->placeholderReplacer = $placeholderReplacer;
    }

    /**
     * @throws \LogicException where the replacer is not set,
     *         a mistake of the code that builds the objects
     */
    public function replace(string $text): string
    {
        if ($this->placeholderReplacer === null) {
            throw new \LogicException(
                'the replacer of the placeholders in the texts of sources and formatters is not set. call setPlaceholderReplacer() before a source is read.',
            );
        }

        // a read in progress follows `init`, so the notification stays empty
        return $this->placeholderReplacer
            ->replaceWithValues($text, TextKind::PlainText, new Notification());
    }
}
