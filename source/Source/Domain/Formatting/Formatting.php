<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Domain\Formatting;

use Polunich\Zminna\Locale\Domain\Code;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Shared\Domain\MessageValue;
use Polunich\Zminna\Source\Domain\GrammarGuard;

/**
 * what a formatter gets for one value of a tag:
 * the value, the arguments that the tag gives the formatter,
 * and the locale of the context,
 * with whether WordPress loaded it for the request.
 * a plugin builds one only to test its formatter
 *
 * @api
 */
final readonly class Formatting
{
    /**
     * @var array<string, string>
     */
    private array $arguments;

    /**
     * @api
     *
     * @param string|object $value the text that the source gave,
     *        or its typed value
     * @param array<string, string> $arguments the value of each argument,
     *        by its name without the prefix `format_`
     * @param Locale $locale the locale that the value is formatted for;
     *        by default `en_US`,
     *        as a locale that WordPress did not load for the request
     *
     * @throws \InvalidArgumentException when a name or a value
     *         of an argument is outside the grammar of a tag
     */
    public function __construct(
        private string|object $value,
        array $arguments = [],
        private Locale $locale = new Locale(
            Code::DEFAULT,
            isLoadedByWordPress: false,
        ),
    ) {
        $guard = new GrammarGuard();

        foreach ($arguments as $name => $argument) {
            $guard->requireName($name);

            if (!is_string($argument)) {
                throw new \InvalidArgumentException(sprintf(
                    'the argument %s has a value of type %s, not a string.',
                    json_encode($name, MessageValue::FLAGS),
                    json_encode(
                        get_debug_type($argument),
                        MessageValue::FLAGS,
                    ),
                ));
            }

            $guard->requireValue($argument);
        }

        ksort($arguments, SORT_STRING);
        $this->arguments = $arguments;
    }

    /**
     * the text that the source gave, or its typed value
     */
    public function value(): string|object
    {
        return $this->value;
    }

    /**
     * the value of the argument of the name,
     * or null when the tag does not give it
     */
    public function argument(string $name): ?string
    {
        return $this->arguments[$name] ?? null;
    }

    /**
     * the arguments by name, sorted by name
     *
     * @return array<string, string>
     */
    public function arguments(): array
    {
        return $this->arguments;
    }

    /**
     * the locale that the value is formatted for.
     * `Locale::isLoadedByWordPress()` tells whether `$wp_locale`
     * and `wp_date()` hold its data or a formatter takes them elsewhere
     */
    public function locale(): Locale
    {
        return $this->locale;
    }
}
