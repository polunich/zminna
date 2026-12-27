<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\Interactivity;

use Polunich\Zminna\Placeholder\Application\Placeholders;
use Polunich\Zminna\Replacement\Application\Replacer\Replacer;
use Polunich\Zminna\Replacement\Application\Report\Notification;
use Polunich\Zminna\Replacement\Application\Report\WrongUse;
use Polunich\Zminna\Replacement\Application\Report\WrongUseReports;
use Polunich\Zminna\Replacement\Domain\JsonPath\QueryArgument\Location;
use Polunich\Zminna\Replacement\Domain\JsonPath\QueryArgument\QueryArgument;

/**
 * replaces the placeholders in the data that WordPress prints
 * for the scripts of blocks: the state and the configuration
 * of each store of the Interactivity API.
 * a string that a script shows as text (`InteractivityTexts`) takes the values
 * as they are, any other one takes nothing in place of a placeholder,
 * which is reported once for each part of a store.
 * in a request for the admin both take their tags back.
 * no tag of the data is read
 *
 * @internal
 */
final readonly class ReplacePlaceholdersInInteractivityData
{
    /**
     * the parts that WordPress prints for each store;
     * the markup holds the contexts
     */
    private const PARTS = [StorePart::State, StorePart::Config];

    public function __construct(
        private Replacer $replacer,
        private InteractivityTexts $interactivityTexts,
        private Placeholders $placeholders,
        private WrongUseReports $wrongUseReports,
    ) {}

    /**
     * @param array<mixed> $data the state and the configuration,
     *        each by the store
     *
     * @return array<mixed>
     */
    public function __invoke(array $data): array
    {
        $notification = new Notification();
        $texts = [];

        foreach (self::PARTS as $part) {
            $stores = $data[$part->value] ?? null;

            if (!is_array($stores)) {
                continue;
            }

            foreach ($stores as $store => $storeData) {
                array_push($texts, ...$this->texts(
                    (string) $store,
                    $part,
                    $storeData,
                    $notification,
                ));
            }
        }

        $replacedTexts = $this->replacer
            ->replacePlaceholdersInTexts($texts, $notification);
        $notification->reportThrough($this->wrongUseReports, __METHOD__);
        $replaced = [];

        foreach ($replacedTexts as $i => $text) {
            $replaced[] = [$texts[$i][2], $text];
        }

        /** @var array<mixed> $value */
        $value = (new QueryArgument($data))->withTexts($replaced)->value;

        return $value;
    }

    /**
     * the strings of a part of a store that hold a placeholder,
     * each with whether a script shows it as text and its location
     *
     * @return list<array{string, bool, Location}>
     */
    private function texts(
        string $store,
        StorePart $part,
        mixed $data,
        Notification $notification,
    ): array {
        $queryArgument = new QueryArgument([$part->value => $data]);
        $queries = $this->interactivityTexts->queries()[$store] ?? [];
        $shown = [];

        foreach ($queryArgument->leaves(...$queries) as $leaf) {
            $shown[$leaf->location->normalizedPath()] = true;
        }

        $texts = [];
        $hidden = null;

        foreach ($queryArgument->strings() as [$location, $string]) {
            if (!$this->placeholders->mayBeIn($string)) {
                continue;
            }

            $normalizedPath = $location->normalizedPath();
            $isShown = isset($shown[$normalizedPath]);
            $keys = $location->keys;
            array_splice($keys, 1, 0, [$store]);
            $texts[] = [$string, $isShown, new Location($keys)];
            $hidden ??= $isShown ? null : $normalizedPath;
        }

        // the first of them tells the author of the block
        // which strings to name
        if ($hidden !== null) {
            $notification->add(
                WrongUse::UnnamedInteractivityText,
                $store,
                $hidden,
            );
        }

        return $texts;
    }
}
