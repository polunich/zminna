<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\Registry;

use Polunich\Zminna\Source\Application\Report\Failure;
use Polunich\Zminna\Source\Application\Report\WrongUse;

/**
 * how the messages on a source and on a formatter differ:
 * the noun, the function that registers one,
 * and the case of `WrongUse` or `Failure` for each refusal
 *
 * @internal
 */
final readonly class EntryKind
{
    /**
     * @param string $noun the word for one entry in a message
     * @param string $registeringFunction the function
     *        through which a plugin or a theme registers one
     */
    private function __construct(
        public string $noun,
        public string $registeringFunction,
        public WrongUse $lateRegistration,
        public WrongUse $wrongName,
        public WrongUse $takenName,
        public Failure $thrown,
    ) {}

    public static function source(): self
    {
        return new self(
            noun: 'source',
            registeringFunction: Registry::class . '::registerSource',
            lateRegistration: WrongUse::LateSourceRegistration,
            wrongName: WrongUse::InvalidCustomSourceName,
            takenName: WrongUse::TakenSourceName,
            thrown: Failure::SourceThrew,
        );
    }

    public static function formatter(): self
    {
        return new self(
            noun: 'formatter',
            registeringFunction: Registry::class . '::registerFormatter',
            lateRegistration: WrongUse::LateFormatterRegistration,
            wrongName: WrongUse::InvalidCustomFormatterName,
            takenName: WrongUse::TakenFormatterName,
            thrown: Failure::FormatterThrew,
        );
    }
}
