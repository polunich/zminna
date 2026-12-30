<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Infrastructure\Formatting;

use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Shared\Domain\MessageValue;

/**
 * writes dates by the data of ICU, for a locale that `IcuLocales` holds
 *
 * @internal
 */
final class IcuDates
{
    /**
     * the fields of a pattern of ICU,
     * by the letter of the date format of PHP that each stands for.
     * a month and a day of the week take the name that stands alone,
     * a month beside a day of the month another one (`MONTHS_OF_A_DAY`)
     */
    private const DATE_LETTERS = [
        'd' => 'dd',
        'j' => 'd',
        'D' => 'ccc',
        'l' => 'cccc',
        'F' => 'LLLL',
        'M' => 'LLL',
        'm' => 'MM',
        'n' => 'M',
        'Y' => 'uuuu',
        'g' => 'h',
        'G' => 'H',
        'h' => 'hh',
        'H' => 'HH',
        'i' => 'mm',
        's' => 'ss',
        'v' => 'SSS',
    ];

    /**
     * the fields of a month beside the day of the month (`isBesideADay()`),
     * by the letter of the date format of PHP:
     * the name that languages which decline it give a month in a date,
     * as the genitive of Ukrainian.
     * the locale data of Unicode tell the two names apart by this use
     */
    private const MONTHS_OF_A_DAY = ['F' => 'MMMM', 'M' => 'MMM'];

    /**
     * the letters of the date format of PHP for the day of the month
     */
    private const DAY_LETTERS = ['d', 'j'];

    /**
     * what may part a month from its day in a pattern:
     * a character that is no letter, also after a backslash,
     * and the English suffix of the day
     */
    private const DAY_SEPARATOR = '/\A(?:\\\\?\P{L}|S)\z/u';

    /**
     * the characters of a pattern, each with the backslash before it
     */
    private const PATTERN_CHARACTERS = '/\\\\.|./su';

    /**
     * the transform of ICU that gives the half of the day its case,
     * by the letter of the date format of PHP that writes it:
     * ICU writes it in one case of its own
     */
    private const HALF_DAY_LETTERS = ['a' => 'Lower', 'A' => 'Upper'];

    /**
     * the other letters of the date format of PHP whose text is a number
     * of the day, the week, the month, the year or the time.
     * `DateTimeInterface::format()` writes it,
     * and it takes the numbering system of the locale, as the fields of ICU do.
     * `y` is among them: its field of ICU counts a year before the year 1
     * in the era before it, where PHP counts on through zero
     */
    private const NUMBER_LETTERS = 'NwzWtLoyXxBu';

    /**
     * the letters of the date format of PHP
     * whose text is the same in every locale,
     * as `DateTimeInterface::format()` writes it:
     * the English suffix of a day, the time zone,
     * and a whole date in the form of a standard.
     * the locale data of Unicode keep the ISO 8601 form of a time zone
     * in ASCII digits in every locale as well
     */
    private const INVARIANT_LETTERS = 'SeIOPpTZcrU';

    /**
     * the moment of the change from the Julian calendar to the Gregorian one
     * that makes every date of ICU Gregorian, in milliseconds:
     * the least integer of 64 bits, which ICU takes in this meaning
     */
    private const GREGORIAN_CHANGE = -(2.0 ** 63);

    /**
     * the key of the calendar among the keywords of a locale
     */
    private const CALENDAR_KEY = 'ca';

    private const GREGORIAN_CALENDAR = 'gregory';

    public function __construct(
        private readonly IcuNumberingSystems $numberingSystems,
    ) {}

    /**
     * the date in the locale, in the time zone,
     * in the Gregorian calendar, also before its first day,
     * as `wp_date()` counts it:
     * the long date of the locale, its time in hours and minutes,
     * or both, joined as the locale joins them
     *
     * @throws \RuntimeException when intl fails to format the date
     */
    public function dateTimeText(
        Locale $locale,
        \DateTimeInterface $date,
        \DateTimeZone $timezone,
        DateTimeFieldSet $fieldSet,
    ): string {
        [$dateStyle, $timeStyle] = match ($fieldSet) {
            DateTimeFieldSet::Date => [
                \IntlDateFormatter::LONG,
                \IntlDateFormatter::NONE,
            ],
            DateTimeFieldSet::Time => [
                \IntlDateFormatter::NONE,
                \IntlDateFormatter::SHORT,
            ],
            DateTimeFieldSet::DateAndTime => [
                \IntlDateFormatter::LONG,
                \IntlDateFormatter::SHORT,
            ],
        };

        $dateLocale = $this->numberingSystems->dateLocale($locale);

        return self::fieldText(
            $dateLocale,
            self::dateFormatter($dateLocale, $dateStyle, $timeStyle),
            null,
            self::zoned($date, $timezone),
        );
    }

    /**
     * the date in the locale, in the time zone,
     * in the Gregorian calendar, also before its first day,
     * as `wp_date()` counts it:
     * the text of each letter of the pattern, one after another.
     * a letter of a name takes the name of the locale,
     * and a letter of a number takes its numbering system;
     * the English suffix of a day, the time zone and a whole date
     * are the same in every locale;
     * any other character stays, as does a letter after a backslash
     *
     * @param string $pattern in UTF-8
     *
     * @throws \RuntimeException when intl fails to format the date
     */
    public function patternText(
        Locale $locale,
        \DateTimeInterface $date,
        \DateTimeZone $timezone,
        string $pattern,
    ): string {
        $zoned = self::zoned($date, $timezone);
        $dateLocale = $this->numberingSystems->dateLocale($locale);
        // each letter sets a pattern of its own in place of the styles
        $formatter = self::dateFormatter(
            $dateLocale,
            \IntlDateFormatter::NONE,
            \IntlDateFormatter::NONE,
        );

        preg_match_all(self::PATTERN_CHARACTERS, $pattern, $matches);
        $letters = $matches[0];
        $text = '';

        foreach ($letters as $place => $letter) {
            $monthOfADay = self::MONTHS_OF_A_DAY[$letter] ?? null;

            // only a month looks for the day around it,
            // so that the time grows with the length of the pattern alone
            if (
                $monthOfADay !== null
                && self::isBesideADay($letters, $place)
            ) {
                $text .= self::fieldText(
                    $dateLocale,
                    $formatter,
                    $monthOfADay,
                    $zoned,
                );
            } else {
                $text .= $this->letterText(
                    $dateLocale,
                    $formatter,
                    $letter,
                    $zoned,
                );
            }
        }

        return $text;
    }

    /**
     * whether the day of the month stands before the letter or after it
     * with no word between them.
     * a word there joins the two already, as `de` in `j \d\e F`,
     * and the name of a month in a Catalan date holds it itself: `de gener`
     *
     * @param list<string> $letters the characters of a pattern
     */
    private static function isBesideADay(array $letters, int $place): bool
    {
        foreach ([-1, 1] as $step) {
            $other = $place + $step;

            while (
                isset($letters[$other])
                && preg_match(self::DAY_SEPARATOR, $letters[$other]) === 1
            ) {
                $other += $step;
            }

            if (in_array($letters[$other] ?? '', self::DAY_LETTERS, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * the text of one letter of the date format of PHP for the date,
     * or the character itself where it is no letter of the format,
     * without the backslash before it.
     * each letter is a field of its own, as in the date format of PHP:
     * two letters that stand for one letter of ICU,
     * side by side in one pattern, would make one longer field of it
     *
     * @throws \RuntimeException when intl fails to format the date
     */
    private function letterText(
        Locale $locale,
        \IntlDateFormatter $formatter,
        string $letter,
        \DateTimeImmutable $date,
    ): string {
        if (isset(self::DATE_LETTERS[$letter])) {
            $field = self::DATE_LETTERS[$letter];

            return self::fieldText($locale, $formatter, $field, $date);
        }

        if (isset(self::HALF_DAY_LETTERS[$letter])) {
            $transform = self::HALF_DAY_LETTERS[$letter];

            return self::halfDay($locale, $formatter, $date, $transform);
        }

        if (str_contains(self::NUMBER_LETTERS, $letter)) {
            return $this->numberingSystems
                ->numbersText($locale, $date->format($letter));
        }

        if (str_contains(self::INVARIANT_LETTERS, $letter)) {
            return $date->format($letter);
        }

        // a backslash alone, at the end of a pattern, stands for itself
        if (strlen($letter) > 1 && $letter[0] === '\\') {
            return substr($letter, 1);
        }

        return $letter;
    }

    /**
     * the wall clock of the date (`wallClock()`) as the formatter writes it:
     * in the field of a pattern of ICU,
     * or without one in the pattern that the formatter holds.
     * one formatter takes the field of each letter of a date in turn,
     * as building it costs several times what formatting with it does
     *
     * @throws \RuntimeException when intl fails to format the date
     */
    private static function fieldText(
        Locale $locale,
        \IntlDateFormatter $formatter,
        ?string $field,
        \DateTimeImmutable $date,
    ): string {
        $text = $field === null || $formatter->setPattern($field)
            ? $formatter->format(self::wallClock($date))
            : false;

        // intl declares `false` for a failure of ICU,
        // though ICU fails on none of the fields and the dates given here
        if (!is_string($text)) {
            throw new \RuntimeException(sprintf(
                'intl formats no date in the locale %s: %s.',
                json_encode($locale->identifier(), MessageValue::FLAGS),
                json_encode($formatter->getErrorMessage(), MessageValue::FLAGS),
            ));
        }

        return $text;
    }

    /**
     * a formatter of the wall clock of a date (`wallClock()`)
     * in the styles of intl for the date and the time.
     * the locale names the calendar as well,
     * since a style is otherwise the pattern of the calendar
     * that the locale prefers, as the Buddhist one in Thai,
     * which differs from the Gregorian pattern of the locale in the era.
     * the calendar is Gregorian for every date:
     * by default ICU counts the dates before October 15, 1582
     * in the Julian one, unlike PHP
     */
    private static function dateFormatter(
        Locale $locale,
        int $dateStyle,
        int $timeStyle,
    ): \IntlDateFormatter {
        $gregorianLocale = $locale
            ->withUnicodeKeyword(self::CALENDAR_KEY, self::GREGORIAN_CALENDAR)
            ->identifier();
        $utc = new \DateTimeZone('UTC');
        $calendar = new \IntlGregorianCalendar($utc);
        $calendar->setGregorianChange(self::GREGORIAN_CHANGE);

        return new \IntlDateFormatter(
            $gregorianLocale,
            $dateStyle,
            $timeStyle,
            $utc,
            $calendar,
        );
    }

    private static function zoned(
        \DateTimeInterface $date,
        \DateTimeZone $timezone,
    ): \DateTimeImmutable {
        return \DateTimeImmutable::createFromInterface($date)
            ->setTimezone($timezone);
    }

    /**
     * what the clock shows in the time zone of the date, as a moment in UTC,
     * so that ICU applies no rules of a time zone:
     * its own differ from those of PHP by the version of the data
     * and by the zones that they hold
     */
    private static function wallClock(
        \DateTimeImmutable $date,
    ): \DateTimeImmutable {
        return $date->setTimezone(new \DateTimeZone('UTC'))
            ->modify(sprintf('%+d seconds', $date->getOffset()));
    }

    /**
     * the half of the day in the locale,
     * in the case that the transform of ICU gives
     *
     * @throws \RuntimeException when intl fails to format or to transform it
     */
    private static function halfDay(
        Locale $locale,
        \IntlDateFormatter $formatter,
        \DateTimeImmutable $date,
        string $transform,
    ): string {
        $halfDay = self::fieldText($locale, $formatter, 'a', $date);
        $cased = transliterator_transliterate($transform, $halfDay);

        if (!is_string($cased)) {
            $error = intl_get_error_message();

            throw new \RuntimeException(sprintf(
                'intl cannot change the case of the half of the day (AM or PM) in the locale %s: %s.',
                json_encode($locale->identifier(), MessageValue::FLAGS),
                json_encode($error, MessageValue::FLAGS),
            ));
        }

        return $cased;
    }
}
