<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\Interactivity;

use Polunich\Zminna\Replacement\Application\Hooks;
use Polunich\Zminna\Replacement\Application\Report\WrongUse;
use Polunich\Zminna\Replacement\Application\Report\WrongUseReports;
use Polunich\Zminna\Replacement\Domain\JsonPath\Query;
use Polunich\Zminna\Replacement\Domain\JsonPath\QueryParser;
use Polunich\Zminna\Shared\Application\Lifecycle;
use Polunich\Zminna\Shared\Application\RecursionGuard;

/**
 * the strings of the stores of the Interactivity API
 * that a script shows as text, by the store.
 * any other string in the state, the configuration
 * or a context of a store is an address, a class, a style or data.
 * a site or a plugin names the texts of a store of its own
 * through the filter `zminna_interactivity_texts`
 *
 * @internal
 */
final class InteractivityTexts
{
    /**
     * the texts of a post that blocks of WordPress keep for their scripts:
     * the lightbox of Image, also in a Gallery, and Playlist.
     * WordPress before 6.7 keeps those of the lightbox in the context,
     * and WordPress 7.0 renamed `ariaLabel` to `customAriaLabel`
     */
    public const DEFAULT_QUERIES = [
        'core/image' => [
            '$.state.metadata.*.alt',
            '$.state.metadata.*.ariaLabel',
            '$.state.metadata.*.customAriaLabel',
            '$.context.alt',
            '$.context.ariaLabel',
        ],
        'core/playlist' => [
            '$.state.playlists.*.tracks.*.title',
            '$.state.playlists.*.tracks.*.artist',
            '$.state.playlists.*.tracks.*.album',
            '$.state.playlists.*.tracks.*.imageAlt',
            '$.state.playlists.*.tracks.*.ariaLabel',
        ],
    ];

    /**
     * the queries as the filter gives them,
     * kept from the first read after the action `init`
     *
     * @var array<string, list<Query>>|null
     */
    private ?array $queries = null;

    private readonly RecursionGuard $recursionGuard;

    public function __construct(
        private readonly Lifecycle $lifecycle,
        private readonly Hooks $hooks,
        private readonly WrongUseReports $wrongUseReports,
    ) {
        $this->recursionGuard = new RecursionGuard();
    }

    /**
     * the queries that select the strings of each store
     * that a script shows as text,
     * in the state, the configuration and a context of the store.
     * a callback of the filter that renders a block,
     * whose data is read by the queries, gets `DEFAULT_QUERIES`
     *
     * @return array<string, list<Query>>
     */
    public function queries(): array
    {
        return $this->queries ?? $this->recursionGuard->call(
            'filter',
            $this->read(...),
            fn(): array => $this->parsed(self::DEFAULT_QUERIES),
        );
    }

    /**
     * @return array<string, list<Query>>
     */
    private function read(): array
    {
        $queries = $this->filtered();

        if ($this->lifecycle->hasCompletedInit()) {
            $this->queries = $queries;
        }

        return $queries;
    }

    /**
     * @return array<string, list<Query>>
     */
    private function filtered(): array
    {
        $filtered = $this->hooks->interactivityTexts(self::DEFAULT_QUERIES);

        if (!is_array($filtered)) {
            $this->wrongUseReports->report(
                __METHOD__,
                WrongUse::NonArrayInteractivityTexts,
                get_debug_type($filtered),
            );

            return $this->parsed(self::DEFAULT_QUERIES);
        }

        return $this->parsed($filtered);
    }

    /**
     * the queries of the entries, without those that select no string
     * of a store, which are reported
     *
     * @param array<mixed> $entries
     *
     * @return array<string, list<Query>>
     */
    private function parsed(array $entries): array
    {
        $queries = [];

        foreach ($entries as $store => $storeEntries) {
            $texts = is_array($storeEntries) ? $storeEntries : [$storeEntries];

            foreach ($texts as $text) {
                $query = is_string($text) ? QueryParser::parse($text) : null;

                if (
                    !is_string($store)
                    || $query === null
                    || !self::isInAStore($query)
                ) {
                    $this->wrongUseReports->report(
                        __METHOD__,
                        WrongUse::InvalidInteractivityTextsEntry,
                        (string) $store,
                        is_string($text) ? $text : get_debug_type($text),
                    );

                    continue;
                }

                $queries[$store][] = $query;
            }
        }

        return $queries;
    }

    /**
     * whether every member of the root that the query starts at
     * is a part of a store
     */
    private static function isInAStore(Query $query): bool
    {
        $names = $query->rootNames();

        foreach ($names as $name) {
            if (StorePart::tryFrom($name) === null) {
                return false;
            }
        }

        return $names !== [];
    }
}
