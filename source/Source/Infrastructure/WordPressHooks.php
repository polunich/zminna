<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Infrastructure;

use Polunich\Zminna\Locale\Domain\PageLocale;
use Polunich\Zminna\Shared\Application\CurrentHooks;
use Polunich\Zminna\Source\Application\Formatter;
use Polunich\Zminna\Source\Application\Hooks;
use Polunich\Zminna\Source\Application\Registry\RegistrationHooks;
use Polunich\Zminna\Source\Application\Registry\Registry;
use Polunich\Zminna\Source\Domain\Lookup\ArgumentSet;

/**
 * fires the actions and applies the filters
 * of the sources and the formatters
 *
 * @internal
 */
final readonly class WordPressHooks implements Hooks, RegistrationHooks
{
    public function __construct(private CurrentHooks $currentHooks) {}

    public function fireRegister(Registry $registry): void
    {
        $this->currentHooks->unwindOnThrow(
            static function () use ($registry): void {
                /**
                 * fires once in a request,
                 * when a source or a formatter is first needed,
                 * so that plugins and themes register theirs
                 *
                 * @param Registry $registry what registers a source
                 *        or a formatter
                 */
                do_action('zminna_register', $registry);
            },
        );
    }

    public function formatters(array $formatters): mixed
    {
        /**
         * filters the formatters, once in a request, after they are registered:
         * a site may leave some out, add one, or change their order,
         * which decides between formatters of equal or unrelated types
         *
         * @param list<Formatter> $formatters the built-in ones,
         *        then the custom ones, in the order of their registration
         */
        return apply_filters('zminna_formatters', $formatters);
    }

    public function valueText(
        string $valueText,
        string|object $value,
        string $source,
        ArgumentSet $argumentSet,
        PageLocale $pageLocale,
    ): mixed {
        /**
         * filters the text of a value after its formatter,
         * before it is escaped by the kind of text that the tag stands in.
         * an empty text shows the fallback of the tag
         *
         * @param string $valueText the text that the source
         *        or the formatter gave
         * @param string|object $value the value that the source gave: text,
         *        or a typed value such as a `Decimal`
         * @param string $source the name of the source of the tag
         * @param ArgumentSet $argumentSet the arguments that the source got
         * @param PageLocale $pageLocale the locale
         *        that the value is formatted for,
         *        with whether WordPress loaded it for the request
         */
        return apply_filters(
            'zminna_value_text',
            $valueText,
            $value,
            $source,
            $argumentSet,
            $pageLocale,
        );
    }

    public function requestData(array $queryParameters): mixed
    {
        /**
         * filters the request data:
         * what the values of sources depend on beyond their arguments,
         * as scalars under string keys.
         * applied once in a request, when a source first needs them,
         * to the query parameters of the request that the visitor made,
         * such as the status that a visitor filters the pets by,
         * so that a plugin or a theme adds what it derives from elsewhere,
         * such as a cookie
         *
         * @param array<string, scalar> $requestData the query parameters
         */
        return apply_filters('zminna_request_data', $queryParameters);
    }

    public function fireValuesChanged(
        string $source,
        ?array $argumentSets,
    ): void {
        /**
         * fires after the values of a source that changed are invalidated,
         * so that a plugin or a theme that caches text with values drops it.
         * a change of many objects of a built-in source fires it several times,
         * each time with a part of them
         *
         * @param string $source the name of the source
         * @param non-empty-list<ArgumentSet>|null $argumentSets
         *        the arguments that the changed values share:
         *        a value changed when the arguments of its tag
         *        hold every argument of one set;
         *        null when the source cannot tell which
         */
        do_action('zminna_values_changed', $source, $argumentSets);
    }
}
