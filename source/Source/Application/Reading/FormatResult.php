<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\Reading;

use Polunich\Zminna\Locale\Domain\PageLocale;
use Polunich\Zminna\Shared\Domain\Utf8;
use Polunich\Zminna\Source\Application\Hooks;
use Polunich\Zminna\Source\Application\Registry\FormatterDeclarations;
use Polunich\Zminna\Source\Application\Registry\IsolatedFormatter;
use Polunich\Zminna\Source\Application\Registry\RegisteredEntries;
use Polunich\Zminna\Source\Application\Report\Failure;
use Polunich\Zminna\Source\Application\Report\FailureReports;
use Polunich\Zminna\Source\Application\Report\WrongUse;
use Polunich\Zminna\Source\Application\Report\WrongUseReports;
use Polunich\Zminna\Source\Domain\Formatting\Formatting;
use Polunich\Zminna\Source\Domain\Lookup\ArgumentSet;
use Polunich\Zminna\Source\Domain\Lookup\Reason;
use Polunich\Zminna\Source\Domain\Lookup\Result;
use Polunich\Zminna\Tag\Domain\Tag;

/**
 * the formatting step:
 * turns the value that a source gives for a tag into text,
 * through the formatter that the tag names
 * or the one of the most specific type of a typed value,
 * then lets the filter `zminna_value_text` change the text.
 * it runs at each read,
 * before it is decided whether the fallback of the tag shows.
 * the value is remembered and never its text,
 * which depends on the formatter and the arguments that each tag gives it
 *
 * @internal
 */
final readonly class FormatResult
{
    public function __construct(
        private RegisteredEntries $registeredEntries,
        private FormatterDeclarations $declarations,
        private Hooks $hooks,
        private WrongUseReports $wrongUseReports,
        private FailureReports $failureReports,
        private PlaceholderReplacer $placeholderReplacer,
    ) {}

    /**
     * the result of the tag once its value is formatted for the locale
     * and filtered; a result without a value stays as it is
     */
    public function __invoke(
        Result $result,
        Tag $tag,
        PageLocale $pageLocale,
    ): Result {
        $value = $result->value() ?? $result->typedValue();

        if ($value === null) {
            return $result;
        }

        $formatted = $this->formatted(
            $result,
            new Formatting($value, $tag->formatArguments(), $pageLocale),
            $tag->format(),
        );
        $text = $formatted->value();

        if ($text === null) {
            return $formatted;
        }

        $filtered = $this->hooks->valueText(
            $text,
            $value,
            $tag->source(),
            new ArgumentSet($tag->arguments()),
            $pageLocale,
        );

        if ($filtered === $text) {
            return $formatted;
        }

        if (!is_string($filtered)) {
            $this->wrongUseReports->report(
                __METHOD__,
                WrongUse::NonStringValueText,
                get_debug_type($filtered),
            );

            return $formatted;
        }

        if (!Utf8::isValid($filtered)) {
            $this->wrongUseReports->report(
                __METHOD__,
                WrongUse::NonUtf8ValueText,
            );

            return $formatted;
        }

        // a callback may give a text that it kept with its placeholders
        return $formatted->withText(
            $this->placeholderReplacer->replace($filtered),
        );
    }

    /**
     * the value of the formatting as text:
     * through the formatter of the name that the tag gives,
     * through the formatter of the type of a typed value,
     * or as it is for a text without one
     *
     * @param Result $result the one whose value the formatting holds
     */
    private function formatted(
        Result $result,
        Formatting $formatting,
        ?string $format,
    ): Result {
        $formatters = $this->registeredEntries->formatters() ?? [];
        $value = $formatting->value();

        if ($format !== null) {
            $formatter = $formatters[$format] ?? null;

            return $formatter === null
                ? Result::withoutValue(Reason::FormatterNotRegistered)
                : $this->formattedBy($formatter, $formatting);
        }

        if (is_string($value)) {
            return $formatting->arguments() === []
                ? $result
                : Result::withoutValue(Reason::ArgumentsInvalid);
        }

        $formatter = $this->declarations->mostSpecific($formatters, $value);

        return $formatter === null
            ? Result::withoutValue(Reason::ValueNotFormatted)
            : $this->formattedBy($formatter, $formatting);
    }

    /**
     * what the formatter gives for the value,
     * or the reason why it does not take the formatting
     */
    private function formattedBy(
        IsolatedFormatter $formatter,
        Formatting $formatting,
    ): Result {
        $reason = $this->declarations->refusal($formatter, $formatting);

        return $reason === null
            ? $this->ask($formatter, $formatting)
            : Result::withoutValue($reason);
    }

    /**
     * what the formatter gives, or `FormatterFailed` when it throws,
     * or returns a typed value, a text that is no UTF-8
     * or a reason that a formatter may not give
     */
    private function ask(
        IsolatedFormatter $formatter,
        Formatting $formatting,
    ): Result {
        $functionName = $formatter->type() . '::format';

        try {
            $result = $formatter->format($formatting);
        } catch (\Throwable $error) {
            $this->failureReports->reportThrown(
                $functionName,
                Failure::FormatterThrew,
                $error,
            );

            return Result::withoutValue(Reason::FormatterFailed);
        }

        if ($result->typedValue() !== null) {
            $this->failureReports->report(
                $functionName,
                Failure::FormatterGaveTypedValue,
            );

            return Result::withoutValue(Reason::FormatterFailed);
        }

        if (!Utf8::isValid($result->value() ?? '')) {
            $this->failureReports->report(
                $functionName,
                Failure::FormatterGaveNonUtf8Text,
            );

            return Result::withoutValue(Reason::FormatterFailed);
        }

        $reason = $result->reason();

        if ($reason === null) {
            return $result->withText(
                $this->placeholderReplacer->replace((string) $result->value()),
            );
        }

        if ($reason->canComeFromFormatter()) {
            return $result;
        }

        $this->failureReports->report(
            $functionName,
            Failure::FormatterGaveReservedReason,
            $reason->value,
        );

        return Result::withoutValue(Reason::FormatterFailed);
    }
}
