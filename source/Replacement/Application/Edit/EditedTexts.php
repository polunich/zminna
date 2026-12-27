<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\Edit;

use Polunich\Zminna\Placeholder\Application\Placeholders;
use Polunich\Zminna\Replacement\Application\HookCall\OpenCalls;
use Polunich\Zminna\Replacement\Application\Replacer\PlaceholderReplacer;
use Polunich\Zminna\Replacement\Application\Report\Notification;
use Polunich\Zminna\Replacement\Application\TagDisplay\Policy;
use Polunich\Zminna\Replacement\Domain\JsonPath\QueryArgument\QueryArgument;
use Polunich\Zminna\Replacement\Domain\TagDisplay;
use Polunich\Zminna\Replacement\Domain\TextKind;

/**
 * takes the placeholders out of the texts that authors edit,
 * to whom one says nothing.
 * a string that only looks like a placeholder stays:
 * it may be the author's own
 *
 * @internal
 */
final readonly class EditedTexts
{
    public function __construct(
        private Policy $tagDisplayPolicy,
        private OpenCalls $openCalls,
        private Placeholders $placeholders,
        private PlaceholderReplacer $placeholderReplacer,
    ) {}

    /**
     * the HTML of a post that WordPress is about to save,
     * which code may have made of texts that it rendered.
     * in a request for the admin it takes its tags back,
     * and in any other it holds the values, as whatever leaves the request;
     * before the end of `init` it takes its tags back,
     * which goes to the notification
     */
    public function saved(string $html, Notification $notification): string
    {
        if (!$this->placeholders->mayBeIn($html)) {
            return $html;
        }

        $destination = $this->openCalls->destination(TextKind::Html);

        if ($this->tagDisplayPolicy->keepsTags($destination)) {
            return $this->placeholderReplacer->replaceReadableWithTags($html);
        }

        return $this->placeholderReplacer
            ->replaceReadableWithValues($html, TextKind::Html, $notification);
    }

    /**
     * the data of a response with the tags back in each of its strings,
     * where a request for the admin shows it:
     * WordPress fills the attributes that the directives of a block name
     * after the last filter of the block,
     * with a text that the block may have kept in its state
     *
     * @template T
     *
     * @param T $data
     *
     * @return T
     */
    public function shown(mixed $data): mixed
    {
        $tagDisplay = $this->tagDisplayPolicy
            ->tagDisplay($this->openCalls->destination(TextKind::Html));

        if ($tagDisplay !== TagDisplay::Tags) {
            return $data;
        }

        $queryArgument = new QueryArgument($data);
        $texts = [];

        foreach ($queryArgument->strings() as [$location, $string]) {
            if ($this->placeholders->mayBeIn($string)) {
                $texts[] = [
                    $location,
                    $this->placeholderReplacer
                        ->replaceReadableWithTags($string),
                ];
            }
        }

        /** @var T $value */
        $value = $queryArgument->withTexts($texts)->value;

        return $value;
    }
}
