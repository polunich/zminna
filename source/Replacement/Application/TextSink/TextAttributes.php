<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\TextSink;

use Polunich\Zminna\Replacement\Application\Hooks;
use Polunich\Zminna\Replacement\Application\Report\WrongUse;
use Polunich\Zminna\Replacement\Application\Report\WrongUseReports;
use Polunich\Zminna\Shared\Application\Lifecycle;
use Polunich\Zminna\Shared\Application\RecursionGuard;

/**
 * the attributes of an element whose quoted value shows the value of a tag.
 * a site may narrow them through the filter `zminna_text_attributes`
 * and never widen them:
 * nearly every other attribute holds an address, CSS, HTML or script,
 * which escaping for HTML does not make safe
 *
 * @internal
 */
final class TextAttributes
{
    /**
     * the attributes of every element that hold text for a reader:
     * those that the HTML standard gives as text to show or to read out,
     * and those of WAI-ARIA whose value is a string to read out,
     * the five that the draft of WAI-ARIA 1.3 adds among them,
     * which a browser that does not know them ignores.
     * an attribute `data-*` is no text: scripts read it, often as JSON,
     * which a value with a quote breaks once the browser decodes it.
     * nor is the attribute `value`: a form sends it or a script reads it,
     * as the address of an `option` that WordPress opens on a change
     */
    public const DEFAULT_NAMES = [
        'abbr',
        'alt',
        'aria-braillelabel',
        'aria-brailleroledescription',
        'aria-colindextext',
        'aria-description',
        'aria-label',
        'aria-placeholder',
        'aria-roledescription',
        'aria-rowindextext',
        'aria-valuetext',
        'label',
        'placeholder',
        'title',
    ];

    /**
     * the names that `names()` keeps, if any
     *
     * @var list<string>|null
     */
    private ?array $names = null;

    private readonly RecursionGuard $recursionGuard;

    public function __construct(
        private readonly Lifecycle $lifecycle,
        private readonly Hooks $hooks,
        private readonly WrongUseReports $wrongUseReports,
    ) {
        $this->recursionGuard = new RecursionGuard();
    }

    /**
     * the names, in lower case,
     * as the tag processor of WordPress gives the names of attributes.
     * a read before the end of the action `init` is not kept,
     * so that a callback that a plugin or the theme adds later
     * narrows the names of the rest of the request.
     * a callback of the filter that shows a tag in an attribute
     * gets the default names: the filter does not run inside itself
     *
     * @return list<string>
     */
    public function names(): array
    {
        return $this->names ?? $this->recursionGuard->call(
            'filter',
            $this->read(...),
            static fn(): array => self::DEFAULT_NAMES,
        );
    }

    /**
     * @return list<string>
     */
    private function read(): array
    {
        $names = $this->narrowed();

        if ($this->lifecycle->hasCompletedInit()) {
            $this->names = $names;
        }

        return $names;
    }

    /**
     * the default names that the filter returns.
     * a filter that returns no array leaves the default,
     * and an entry that the default does not hold is left out
     *
     * @return list<string>
     */
    private function narrowed(): array
    {
        $filtered = $this->hooks->textAttributes(self::DEFAULT_NAMES);

        if (!is_array($filtered)) {
            $this->wrongUseReports->report(
                __METHOD__,
                WrongUse::NonArrayTextAttributes,
                get_debug_type($filtered),
            );

            return self::DEFAULT_NAMES;
        }

        $names = [];

        foreach ($filtered as $name) {
            if (
                is_string($name)
                && in_array($name, self::DEFAULT_NAMES, true)
            ) {
                $names[$name] = true;

                continue;
            }

            $this->wrongUseReports->report(
                __METHOD__,
                WrongUse::InvalidTextAttributesEntry,
                is_string($name) ? $name : get_debug_type($name),
            );
        }

        return array_keys($names);
    }
}
