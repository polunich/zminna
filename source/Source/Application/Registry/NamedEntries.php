<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\Registry;

use Polunich\Zminna\Shared\Domain\MessageValue;
use Polunich\Zminna\Source\Application\Report\FailureReports;
use Polunich\Zminna\Source\Application\Report\WrongUse;
use Polunich\Zminna\Source\Application\Report\WrongUseReports;
use Polunich\Zminna\Source\Domain\Names;

/**
 * the entries of one kind by name, the sources or the formatters:
 * the built-in ones, then those that plugins and themes register,
 * in the order of their registration
 *
 * @internal
 *
 * @template T of Named
 */
final class NamedEntries
{
    /**
     * @var array<string, T>
     */
    private array $entries = [];

    /**
     * @param list<T> $builtInEntries
     *
     * @throws \LogicException when a built-in entry has a name
     *         that none of them may have, or the name of another
     */
    public function __construct(
        private readonly EntryKind $kind,
        private readonly Names $names,
        private readonly WrongUseReports $wrongUseReports,
        private readonly FailureReports $failureReports,
        array $builtInEntries,
    ) {
        foreach ($builtInEntries as $entry) {
            $name = $entry->name();

            if (
                !$names->acceptsBuiltIn($name)
                || isset($this->entries[$name])
            ) {
                throw new \LogicException(sprintf(
                    '%s cannot name a built-in %s. the name must be one part of letters, digits, "_" and "-" that no other of its kind has, without "--", "Wordpress" or a product of numbers, such as "1x2".',
                    json_encode($name, MessageValue::FLAGS),
                    // the word is one of the two of `EntryKind`
                    // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
                    $kind->noun,
                ));
            }

            $this->entries[$name] = $entry;
        }
    }

    /**
     * @return array<string, T>
     */
    public function all(): array
    {
        return $this->entries;
    }

    /**
     * adds the entry, or refuses it with a report:
     * under a name outside the grammar of a custom name,
     * under a name that another entry has, or when its name throws
     *
     * @param T $entry
     */
    public function register(Named $entry): void
    {
        $name = $this->nameOf($entry);

        if ($name === null) {
            return;
        }

        if (!$this->names->acceptsCustom($name)) {
            $this->refuse($this->kind->wrongName, $entry->type(), $name);

            return;
        }

        $holder = $this->entries[$name] ?? null;

        if ($holder !== null) {
            $this->refuse(
                $this->kind->takenName,
                $entry->type(),
                $name,
                $holder->type(),
            );

            return;
        }

        $this->entries[$name] = $entry;
    }

    /**
     * refuses an entry that is registered outside the action `zminna_register`
     *
     * @param T $entry
     */
    public function refuseLate(Named $entry): void
    {
        $this->refuse($this->kind->lateRegistration, $entry->type());
    }

    /**
     * the name of the entry,
     * or null when it throws or gives no string, which is reported
     *
     * @param T $entry
     */
    public function nameOf(Named $entry): ?string
    {
        try {
            return $entry->name();
        } catch (\Throwable $error) {
            $this->failureReports->reportThrown(
                $entry->type() . '::name',
                $this->kind->thrown,
                $error,
            );

            return null;
        }
    }

    private function refuse(WrongUse $wrongUse, string ...$arguments): void
    {
        $this->wrongUseReports->report(
            $this->kind->registeringFunction,
            $wrongUse,
            ...$arguments,
        );
    }
}
