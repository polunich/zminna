<?php

declare(strict_types=1);

namespace Polunich\Zminna\Shared\Infrastructure\Report;

use Polunich\Zminna\Shared\Application\Report\Failure;
use Polunich\Zminna\Shared\Application\Report\FailureReports;

/**
 * reports the failures of a module, which words them,
 * in the language of the request, as WordPress words its own.
 * `wp_trigger_error()` shows a report with `WP_DEBUG`.
 * from WordPress 7.0 it gives a report without `WP_DEBUG` as well,
 * through the action `wp_trigger_error_always_run`, to a plugin that logs
 *
 * @internal
 *
 * @template F of Failure
 *
 * @implements FailureReports<F>
 */
abstract class WordPressFailureReports implements FailureReports
{
    /**
     * the failures that `reportOnce()` reported in the request,
     * each by its case and its arguments
     *
     * @var array<string, true>
     */
    private array $reported = [];

    final public function report(
        string $functionName,
        Failure $failure,
        string ...$arguments,
    ): void {
        wp_trigger_error(
            $functionName,
            $this->message($failure, HtmlMessage::escaped($arguments)),
            $failure->allowsValues() ? E_USER_NOTICE : E_USER_WARNING,
        );
    }

    final public function reportOnce(
        string $functionName,
        Failure $failure,
        string ...$arguments,
    ): void {
        $key = serialize([$failure->name, $arguments]);

        if (isset($this->reported[$key])) {
            return;
        }

        $this->reported[$key] = true;
        $this->report($functionName, $failure, ...$arguments);
    }

    final public function reportThrown(
        string $functionName,
        Failure $failure,
        \Throwable $error,
    ): void {
        $this->report(
            $functionName,
            $failure,
            get_debug_type($error),
            $error->getMessage(),
        );
    }

    /**
     * the message of a failure of the module, in HTML
     *
     * @param F $failure
     * @param list<string> $arguments as the case names them,
     *        escaped as HTML
     */
    abstract protected function message(
        Failure $failure,
        array $arguments,
    ): string;
}
