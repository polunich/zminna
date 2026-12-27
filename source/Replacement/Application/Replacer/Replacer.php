<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\Replacer;

use Polunich\Zminna\Placeholder\Application\Placeholders;
use Polunich\Zminna\Replacement\Application\HookCall\FilterCallback;
use Polunich\Zminna\Replacement\Application\HookCall\OpenCalls;
use Polunich\Zminna\Replacement\Application\Report\Notification;
use Polunich\Zminna\Replacement\Application\TagDisplay\Policy;
use Polunich\Zminna\Replacement\Domain\HookCall\Destination;
use Polunich\Zminna\Replacement\Domain\TagDisplay;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Shared\Application\Sites;

/**
 * sets the tags of a text aside as placeholders during a call of its filter
 * and finishes the text at the end of the call,
 * and replaces the tags of a text that code gives by itself.
 * where a text goes decides what it shows (`Destination`):
 * one that goes into the text of an open call keeps its placeholders,
 * so that no code that works on that text sees a value,
 * and the end of the call finishes both.
 * a text that would show a value before the end of `init`,
 * when no source may be read, shows its tags,
 * which goes to the notification
 *
 * @internal
 */
final readonly class Replacer
{
    public function __construct(
        private Policy $tagDisplayPolicy,
        private OpenCalls $openCalls,
        private Sites $sites,
        private Placeholders $placeholders,
        private TagReplacer $tagReplacer,
        private PlaceholderReplacer $placeholderReplacer,
    ) {}

    /**
     * names the last callback of a filter, which finishes its texts
     */
    public function endBy(FilterCallback $end): void
    {
        $this->openCalls->endBy($end);
    }

    /**
     * opens the call that runs the callback, the first of its filter:
     * up to its end HTML that goes into its text keeps its placeholders
     */
    public function start(FilterCallback $start): void
    {
        $this->openCalls->open($start, $this->sites->currentId());
    }

    /**
     * the text of the call that runs the callback with its tags set aside,
     * as it is where nothing would finish it or where it shows its tags
     */
    public function setAside(FilterCallback $callback, string $text): string
    {
        $openCall = $this->openCalls->current($callback);

        if ($openCall === null) {
            return $text;
        }

        return $this->withPlaceholders(
            $text,
            $callback->textKind,
            $openCall->siteId,
            $openCall->tagDisplay,
        );
    }

    /**
     * closes the call that runs the callback, the last of its filter,
     * and finishes its text for where it goes
     */
    public function end(
        FilterCallback $end,
        mixed $text,
        Notification $notification,
    ): mixed {
        return $this->openCalls->close(
            $end,
            $text,
            fn(
                string $open,
                Destination $destination,
                TagDisplay $tagDisplay,
            ): string => $this->finished(
                $open,
                $end->textKind,
                $destination,
                $tagDisplay,
                $notification,
            ),
        );
    }

    /**
     * the text with its tags replaced.
     * a plain text has its values at once wherever it goes,
     * as code uses it as it is.
     * in a request for the admin a text that the request shows
     * keeps its tags, and one that becomes a part of another text
     * holds placeholders, a plain text as well.
     * until placeholders are available, which is before the end of `init`,
     * the text stays as it is
     */
    public function replace(
        string $text,
        TextKind $textKind,
        Notification $notification,
    ): string {
        if ($textKind === TextKind::Verbatim) {
            return $text;
        }

        $destination = $this->openCalls->destination($textKind);
        $tagDisplay = $this->tagDisplayPolicy->tagDisplay($destination);

        if (!$this->placeholders->areAvailable()) {
            if (
                $tagDisplay === TagDisplay::Values
                && $this->tagReplacer->replacesATag($text, $textKind)
            ) {
                $notification->addEarlyRead();
            }

            return $text;
        }

        $setAsideText = $this->withPlaceholders(
            $text,
            $textKind,
            $this->sites->currentId(),
            $tagDisplay,
        );

        if (
            $textKind === TextKind::PlainText
            && $tagDisplay === TagDisplay::Values
        ) {
            return $this->placeholderReplacer
                ->replaceWithValues($setAsideText, $textKind, $notification);
        }

        return $this->finished(
            $setAsideText,
            $textKind,
            $destination,
            $tagDisplay,
            $notification,
        );
    }

    /**
     * whether a text of the kind that is rendered at this moment
     * shows the values of its tags
     */
    public function showsValues(TextKind $textKind): bool
    {
        return $this->tagDisplayPolicy->tagDisplay(
            $this->openCalls->destination($textKind),
        ) === TagDisplay::Values;
    }

    /**
     * the HTML of a block or a shortcode, finished by the callback
     * for where it goes. HTML that becomes a part of another text
     * keeps its placeholders, unless it shows its tags
     */
    public function finish(
        FilterCallback $callback,
        string $html,
        Notification $notification,
    ): string {
        // a display filter finishes the text at the end of its call
        if (
            !$this->placeholders->mayBeIn($html)
            || $this->openCalls->current($callback) !== null
        ) {
            return $html;
        }

        $destination = $this->openCalls->destinationOf($callback);
        $tagDisplay = $this->tagDisplayPolicy->tagDisplay($destination);

        if (
            $destination->isAnotherText()
            && $tagDisplay !== TagDisplay::Tags
        ) {
            return $html;
        }

        return $this->finished(
            $html,
            $callback->textKind,
            $destination,
            $tagDisplay,
            $notification,
        );
    }

    /**
     * the text with its placeholders replaced at once,
     * also where it becomes a part of another text; its tags stay as written.
     * in a request for the admin the text takes its tags back.
     * until placeholders are available the text stays as it is
     */
    public function replacePlaceholders(
        string $text,
        TextKind $textKind,
        Notification $notification,
    ): string {
        if (
            $textKind === TextKind::Verbatim
            || !$this->placeholders->mayBeIn($text)
        ) {
            return $text;
        }

        if (!$this->placeholders->areAvailable()) {
            $notification->addEarlyRead();

            return $text;
        }

        if ($this->keepsTags($textKind)) {
            return $this->placeholderReplacer
                ->replaceWithTags($text, $textKind);
        }

        return $this->placeholderReplacer
            ->replaceWithValues($text, $textKind, $notification);
    }

    /**
     * the plain texts with their placeholders replaced:
     * with the values in a text that a reader sees,
     * and with nothing in any other, such as an address.
     * in a request for the admin each takes its tags back
     *
     * @param list<array{0: string, 1: bool}> $texts each with whether
     *        a reader sees it as text
     *
     * @return list<string>
     */
    public function replacePlaceholdersInTexts(
        array $texts,
        Notification $notification,
    ): array {
        if ($this->keepsTags(TextKind::PlainText)) {
            return array_map(
                fn(array $text): string => $this->placeholderReplacer
                    ->replaceWithTags($text[0], TextKind::PlainText),
                $texts,
            );
        }

        return $this->placeholderReplacer
            ->replaceWithValuesInTexts($texts, $notification);
    }

    /**
     * the text, whose tags are set aside, as it leaves its code:
     * as it is where another text answers for it,
     * and with nothing in place of a value in the tag of an element.
     * a block or a shortcode outside every open call
     * gets the values of a text that it renders:
     * nothing reads its output again
     */
    private function finished(
        string $text,
        TextKind $textKind,
        Destination $destination,
        TagDisplay $tagDisplay,
        Notification $notification,
    ): string {
        return match (true) {
            $tagDisplay === TagDisplay::Tags
                => $this->placeholderReplacer
                    ->replaceWithTags($text, $textKind),
            $tagDisplay === TagDisplay::Undecided,
            $destination === Destination::OpenCall => $text,
            $destination === Destination::HtmlTag
                => $this->placeholderReplacer
                    ->replaceWithNothing($text, $notification),
            default => $this->placeholderReplacer
                ->replaceWithValues($text, $textKind, $notification),
        };
    }

    /**
     * the text of the site with its tags set aside as the display needs it
     */
    private function withPlaceholders(
        string $text,
        TextKind $textKind,
        int $siteId,
        TagDisplay $tagDisplay,
    ): string {
        return match ($tagDisplay) {
            TagDisplay::Tags => $text,
            TagDisplay::Values => $this->tagReplacer
                ->replaceWithPlaceholders($text, $textKind, $siteId),
            TagDisplay::Undecided => $this->tagReplacer
                ->replaceWithUndecidedPlaceholders($text, $textKind, $siteId),
        };
    }

    /**
     * whether a text of the kind that its code finishes at this moment
     * shows its tags
     */
    private function keepsTags(TextKind $textKind): bool
    {
        return $this->tagDisplayPolicy
            ->keepsTags($this->openCalls->destination($textKind));
    }
}
