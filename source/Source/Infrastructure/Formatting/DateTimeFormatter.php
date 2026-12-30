<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Infrastructure\Formatting;

use Polunich\Zminna\Locale\Application\CoreLocale;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Source\Application\Formatter;
use Polunich\Zminna\Source\Application\Report\Failure;
use Polunich\Zminna\Source\Application\Report\FailureReports;
use Polunich\Zminna\Source\Domain\Description\Description;
use Polunich\Zminna\Source\Domain\Description\Parameter;
use Polunich\Zminna\Source\Domain\Formatting\Formatting;
use Polunich\Zminna\Source\Domain\Lookup\Reason;
use Polunich\Zminna\Source\Domain\Lookup\Result;

/**
 * the formatters `date`, `time` and `datetime`:
 * a `DateTimeInterface`, or a date as text, in the time zone of the site.
 * a date without a time shows the start of its day.
 * the argument `pattern` holds the letters of the date format of PHP.
 *
 * where WordPress loaded the locale for the request,
 * the date goes through `wp_date()`,
 * with the names of months and days of its translation,
 * as the other dates of the page do,
 * and by default the date format and the time format
 * of the general settings;
 * otherwise through the data of ICU,
 * by default with the long date and the short time of the locale,
 * since the formats of the site belong to the locale of the site;
 * without them, through `wp_date()` all the same,
 * which this formatter reports
 *
 * @internal
 */
final class DateTimeFormatter implements Formatter
{
    /**
     * the forms of a date as text that the formatter reads,
     * in the time zone of the site where they give none:
     * the date and the date with the time as WordPress stores them,
     * and ISO 8601 with an offset, as RFC 3339 (5.6) writes it:
     * `Z` or `+00:00` for UTC, and a fraction of the second or none
     */
    private const TEXT_FORMATS = [
        '!Y-m-d',
        '!Y-m-d H:i:s',
        'Y-m-d\TH:i:sP',
        'Y-m-d\TH:i:sp',
        'Y-m-d\TH:i:s.uP',
        'Y-m-d\TH:i:s.up',
    ];

    /**
     * the digits of a fraction of the second before an offset
     */
    private const FRACTION = '/(?<=:[0-9]{2}\.)[0-9]+(?=Z|[+-])/';

    /**
     * the digits of the microseconds
     * that the letter `u` of the date format of PHP writes,
     * the finest fraction that a date of PHP holds
     */
    private const MICROSECOND_DIGITS = 6;

    public function __construct(
        private readonly DateTimeFieldSet $fieldSet,
        private readonly IcuLocales $icuLocales,
        private readonly IcuDates $icuDates,
        private readonly CoreLocale $coreLocale,
        private readonly FailureReports $failureReports,
    ) {}

    public function name(): string
    {
        return $this->fieldSet->value;
    }

    public function types(): array
    {
        return [\DateTimeInterface::class];
    }

    public function description(): Description
    {
        [$label, $patternLabel] = match ($this->fieldSet) {
            DateTimeFieldSet::Date => [
                __('date', 'zminna'),
                __('custom date format, such as d.m.Y', 'zminna'),
            ],
            DateTimeFieldSet::Time => [
                __('time', 'zminna'),
                __('custom time format, such as H:i', 'zminna'),
            ],
            DateTimeFieldSet::DateAndTime => [
                __('date and time', 'zminna'),
                __('custom date and time format, such as d.m.Y H:i', 'zminna'),
            ],
        };

        return new Description($label, [
            new Parameter('pattern', $patternLabel),
        ]);
    }

    public function format(Formatting $formatting): Result
    {
        $value = $formatting->value();
        $date = match (true) {
            $value instanceof \DateTimeInterface => $value,
            is_string($value) => self::date($value),
            default => null,
        };

        if ($date === null) {
            return Result::withoutValue(Reason::ValueNotFormatted);
        }

        $pageLocale = $formatting->pageLocale();
        $locale = $pageLocale->locale();
        $pattern = $formatting->argument('pattern');

        if ($pageLocale->isLoadedByWordPress()) {
            $text = $this->wordPressText($date, $pattern);

            return $text === null
                ? Result::withoutValue(Reason::ValueNotFormatted)
                : Result::withLocalizedValue($text);
        }

        if ($this->icuLocales->holds($locale)) {
            return Result::withLocalizedValue(
                $this->icuText($locale, $date, $pattern),
            );
        }

        $this->failureReports->reportOnce(
            __METHOD__,
            Failure::NumbersAndDatesFellBack,
            $locale->identifier(),
            $this->coreLocale->translationLocale()->identifier(),
        );
        $text = $this->wordPressText($date, $pattern);

        return $text === null
            ? Result::withoutValue(Reason::ValueNotFormatted)
            : Result::withValue($text);
    }

    /**
     * the date through the data of ICU, in the pattern or the locale's own form
     */
    private function icuText(
        Locale $locale,
        \DateTimeInterface $date,
        ?string $pattern,
    ): string {
        $timezone = wp_timezone();

        if ($pattern !== null) {
            return $this->icuDates
                ->patternText($locale, $date, $timezone, $pattern);
        }

        return $this->icuDates
            ->dateTimeText($locale, $date, $timezone, $this->fieldSet);
    }

    /**
     * the date through `wp_date()`,
     * in the pattern or the formats of the general settings,
     * or null when it gives no text
     */
    private function wordPressText(
        \DateTimeInterface $date,
        ?string $pattern,
    ): ?string {
        return $pattern === null
            ? $this->siteText($date)
            : self::patternText($date, $pattern);
    }

    /**
     * the date in the formats of the general settings,
     * or null when one of them gives no text
     */
    private function siteText(\DateTimeInterface $date): ?string
    {
        return match ($this->fieldSet) {
            DateTimeFieldSet::Date => self::optionText($date, 'date_format'),
            DateTimeFieldSet::Time => self::optionText($date, 'time_format'),
            DateTimeFieldSet::DateAndTime => self::joinedText(
                self::optionText($date, 'date_format'),
                self::optionText($date, 'time_format'),
            ),
        };
    }

    /**
     * the date in the format that the option holds,
     * or null when the option or `wp_date()` gives no text
     */
    private static function optionText(
        \DateTimeInterface $date,
        string $option,
    ): ?string {
        $format = get_option($option);

        return is_string($format) ? self::patternText($date, $format) : null;
    }

    /**
     * the day and the time as the comments of WordPress join the two,
     * in the words of its translation, such as `at` in English,
     * or null when one of them is null.
     * a site may leave one of the two formats empty,
     * and the other one then stands alone
     */
    private static function joinedText(?string $day, ?string $time): ?string
    {
        if ($day === null || $time === null) {
            return null;
        }

        if ($day === '' || $time === '') {
            return $day . $time;
        }

        return sprintf(
            // a text of WordPress, found in its default text domain
            // phpcs:ignore WordPress.WP.I18n
            __('%1$s at %2$s'),
            $day,
            $time,
        );
    }

    private static function patternText(
        \DateTimeInterface $date,
        string $format,
    ): ?string {
        $text = wp_date(
            self::withFraction($format, $date),
            $date->getTimestamp(),
        );

        return is_string($text) ? $text : null;
    }

    /**
     * the format with the digits of the fraction of the second
     * in place of its letters `u` and `v`, but for those after a backslash:
     * `wp_date()` takes a date in whole seconds.
     * a backslash at the end escapes nothing and stands for itself:
     * `wp_date()` reads the character after it past the end of the format
     */
    private static function withFraction(
        string $format,
        \DateTimeInterface $date,
    ): string {
        return (string) preg_replace_callback(
            '/\\\\.|\\\\\z|[uv]/s',
            static fn(array $match): string
                => self::withoutLetterOfFraction($match[0], $date),
            $format,
        );
    }

    /**
     * the digits of the fraction for a letter `u` or `v`,
     * an escaped backslash for one at the end of the format,
     * and any other part of the format as it is
     */
    private static function withoutLetterOfFraction(
        string $part,
        \DateTimeInterface $date,
    ): string {
        return match ($part) {
            'u', 'v' => $date->format($part),
            '\\' => '\\\\',
            default => $part,
        };
    }

    /**
     * the date that the text holds
     * in one of the forms that the formatter reads,
     * or null when it holds none,
     * or a day that the calendar does not have, such as February 30.
     * the text is checked in UTC, which skips no time of the clock,
     * and read in the time zone of the site: a time that the zone skips,
     * at the start of daylight saving time, moves forward by what is skipped,
     * as WordPress shows the date of a post that holds it
     */
    private static function date(string $text): ?\DateTimeImmutable
    {
        $text = self::withMicroseconds($text);
        $utc = new \DateTimeZone('UTC');

        foreach (self::TEXT_FORMATS as $format) {
            $written = \DateTimeImmutable::createFromFormat(
                $format,
                $text,
                $utc,
            );

            if (
                $written === false
                || $written->format(ltrim($format, '!')) !== $text
            ) {
                continue;
            }

            $date = \DateTimeImmutable::createFromFormat(
                $format,
                $text,
                wp_timezone(),
            );

            return $date === false ? null : $date;
        }

        return null;
    }

    /**
     * the text with a fraction of the second as microseconds:
     * filled with zeros, or cut after them
     */
    private static function withMicroseconds(string $text): string
    {
        return (string) preg_replace_callback(
            self::FRACTION,
            static fn(array $fraction): string => str_pad(
                substr($fraction[0], 0, self::MICROSECOND_DIGITS),
                self::MICROSECOND_DIGITS,
                '0',
            ),
            $text,
        );
    }
}
