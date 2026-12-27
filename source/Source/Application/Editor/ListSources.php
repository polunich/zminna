<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\Editor;

use Polunich\Zminna\Shared\Application\Lifecycle;
use Polunich\Zminna\Source\Application\Reading\Reader;
use Polunich\Zminna\Source\Application\Registry\IsolatedSource;
use Polunich\Zminna\Source\Application\Registry\RegisteredEntries;
use Polunich\Zminna\Source\Application\Report\Failure;
use Polunich\Zminna\Source\Application\Report\FailureReports;
use Polunich\Zminna\Source\Application\Report\Notification;
use Polunich\Zminna\Source\Domain\Description\Description;
use Polunich\Zminna\Source\Domain\Description\RegisteredSource;
use Polunich\Zminna\Tag\Domain\Grammar;

/**
 * lists the sources for an editor,
 * the built-in ones and the custom ones, each with its description,
 * the keys of its request data and whether it searches.
 * a source whose keys fail is left out, since its tags have no value;
 * one whose description fails is listed without it
 *
 * @internal
 */
final readonly class ListSources
{
    private Grammar $grammar;

    public function __construct(
        private RegisteredEntries $registeredEntries,
        private Reader $reader,
        private Lifecycle $lifecycle,
        private FailureReports $failureReports,
    ) {
        $this->grammar = new Grammar();
    }

    /**
     * the sources in the order of their registration;
     * none before the end of the action `init`, which goes to the notification
     *
     * @return list<RegisteredSource>
     */
    public function __invoke(Notification $notification): array
    {
        $notification->requireInit($this->lifecycle);

        if ($notification->hasEarlyRead()) {
            return [];
        }

        $registered = [];

        $sources = $this->registeredEntries->sources() ?? [];

        foreach ($sources as $name => $source) {
            $keys = $this->reader->requestDataKeys($name, $source);

            if ($keys === null) {
                continue;
            }

            $registered[] = new RegisteredSource(
                $name,
                $this->description($source),
                $keys,
                $source->isSearchable(),
            );
        }

        return $registered;
    }

    /**
     * how the source describes itself, or null for a source that does not.
     * a source that throws, or that describes a parameter of a reserved name,
     * gives null as well, which is reported
     */
    private function description(IsolatedSource $source): ?Description
    {
        $functionName = $source->type() . '::description';

        try {
            $description = $source->description();
        } catch (\Throwable $error) {
            $this->failureReports->reportThrown(
                $functionName,
                Failure::SourceThrewInDescription,
                $error,
            );

            return null;
        }

        foreach ($description?->parameters() ?? [] as $parameter) {
            if ($this->grammar->reservesName($parameter->name())) {
                $this->failureReports->report(
                    $functionName,
                    Failure::SourceDescribedReservedParameter,
                    $parameter->name(),
                );

                return null;
            }
        }

        return $description;
    }
}
