<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\Editor;

use Polunich\Zminna\Shared\Application\Lifecycle;
use Polunich\Zminna\Source\Application\Registry\RegisteredEntries;
use Polunich\Zminna\Source\Application\Report\Failure;
use Polunich\Zminna\Source\Application\Report\FailureReports;
use Polunich\Zminna\Source\Application\Report\Notification;
use Polunich\Zminna\Source\Application\Report\WrongUse;
use Polunich\Zminna\Source\Domain\Description\Choice;
use Polunich\Zminna\Source\Domain\Description\Search;

/**
 * asks a source for the values of one of its arguments
 * that match a search text (`Searchable`),
 * for an editor that offers them to an author.
 * a source that does not search gives none;
 * one that throws or breaks the contract gives none, which is reported
 *
 * @internal
 */
final readonly class SearchSuggestions
{
    public function __construct(
        private RegisteredEntries $registeredEntries,
        private Lifecycle $lifecycle,
        private FailureReports $failureReports,
    ) {}

    /**
     * the suggestions of the source registered under the name;
     * none before the end of the action `init`,
     * and none for a name that no source is registered under,
     * both of which go to the notification
     *
     * @return list<Choice>
     */
    public function __invoke(
        string $source,
        Search $search,
        Notification $notification,
    ): array {
        $notification->requireInit($this->lifecycle);

        if ($notification->hasEarlyRead()) {
            return [];
        }

        $registered = $this->registeredEntries->sources()[$source] ?? null;

        if ($registered === null) {
            $notification->add(WrongUse::SourceNotRegistered, $source);

            return [];
        }

        $functionName = $registered->type() . '::suggestions';

        try {
            $suggestions = $registered->suggestions($search);
        } catch (\Throwable $error) {
            $this->failureReports->reportThrown(
                $functionName,
                Failure::SourceThrewInSearch,
                $error,
            );

            return [];
        }

        if ($suggestions === null) {
            return [];
        }

        if (!self::areSuggestions($suggestions, $search->count())) {
            $this->failureReports->report(
                $functionName,
                Failure::SourceGaveWrongSuggestions,
                (string) $search->count(),
            );

            return [];
        }

        return array_values($suggestions);
    }

    /**
     * whether the values are choices, at most the count of them
     *
     * @param array<mixed> $values
     *
     * @phpstan-assert-if-true array<Choice> $values
     */
    private static function areSuggestions(array $values, int $count): bool
    {
        if (count($values) > $count) {
            return false;
        }

        foreach ($values as $value) {
            if (!$value instanceof Choice) {
                return false;
            }
        }

        return true;
    }
}
