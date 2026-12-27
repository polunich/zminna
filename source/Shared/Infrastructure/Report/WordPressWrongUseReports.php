<?php

declare(strict_types=1);

namespace Polunich\Zminna\Shared\Infrastructure\Report;

use Polunich\Zminna\Shared\Application\Report\WrongUse;
use Polunich\Zminna\Shared\Application\Report\WrongUseReports;

/**
 * reports the wrong uses of a module, which words them,
 * in the language of the request, as WordPress words its own
 *
 * @internal
 *
 * @template W of WrongUse
 *
 * @implements WrongUseReports<W>
 */
abstract readonly class WordPressWrongUseReports implements WrongUseReports
{
    /**
     * the release of the plugin that added the reports of a wrong use,
     * which `_doing_it_wrong()` names
     */
    private const REPORTS_VERSION = '1.0.0';

    final public function report(
        string $functionName,
        WrongUse $wrongUse,
        string ...$arguments,
    ): void {
        _doing_it_wrong(
            esc_html($functionName),
            wp_kses_post($this->message(
                $wrongUse,
                HtmlMessage::escaped($arguments),
                HtmlMessage::code(...),
            )),
            esc_html(self::REPORTS_VERSION),
        );
    }

    final public function text(
        WrongUse $wrongUse,
        string ...$arguments,
    ): string {
        return $this->message(
            $wrongUse,
            array_values($arguments),
            static fn(string $name): string => $name,
        );
    }

    /**
     * the message of a wrong use of the module
     *
     * @param W $wrongUse
     * @param list<string> $arguments as the case names them,
     *        escaped as HTML for a message in HTML
     * @param \Closure(string): string $code writes the name of a hook,
     *        a class or a path as the message shows code
     */
    abstract protected function message(
        WrongUse $wrongUse,
        array $arguments,
        \Closure $code,
    ): string;
}
