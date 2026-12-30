<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Infrastructure\Formatting;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\PageLocale;
use Polunich\Zminna\Source\Domain\Description\Parameter;
use Polunich\Zminna\Source\Domain\Formatting\Decimal;
use Polunich\Zminna\Source\Domain\Formatting\Formatting;
use Polunich\Zminna\Source\Domain\Lookup\Reason;
use Polunich\Zminna\Source\Domain\Lookup\Result;
use Polunich\Zminna\Source\Infrastructure\Formatting\DateTimeFieldSet;
use Polunich\Zminna\Source\Infrastructure\Formatting\DateTimeFormatter;
use Polunich\Zminna\Source\Infrastructure\Formatting\IcuDates;
use Polunich\Zminna\Source\Infrastructure\Formatting\IcuLocales;
use Polunich\Zminna\Source\Infrastructure\Formatting\IcuNumberingSystems;
use Polunich\Zminna\Source\Infrastructure\WordPressFailureReports;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

final class DateTimeFormatterTest extends WordPressTestCase
{
    /**
     * the names of the months of the translation before the test
     *
     * @var array<string>
     */
    private array $months = [];

    protected function setUp(): void
    {
        parent::setUp();

        update_option('timezone_string', 'Europe/Kyiv');
        update_option('date_format', 'j F Y');
        update_option('time_format', 'H:i');
        $this->months = self::locale()->month;
    }

    protected function tearDown(): void
    {
        self::locale()->month = $this->months;

        parent::tearDown();
    }

    /**
     * @return iterable<string, array{
     *     DateTimeFieldSet,
     *     string,
     *     string,
     *     string,
     * }>
     */
    public static function descriptions(): iterable
    {
        yield 'date' => [
            DateTimeFieldSet::Date,
            'date',
            'date',
            'custom date format, such as d.m.Y',
        ];
        yield 'time' => [
            DateTimeFieldSet::Time,
            'time',
            'time',
            'custom time format, such as H:i',
        ];
        yield 'date and time' => [
            DateTimeFieldSet::DateAndTime,
            'datetime',
            'date and time',
            'custom date and time format, such as d.m.Y H:i',
        ];
    }

    #[Test]
    #[DataProvider('descriptions')]
    public function describesItselfAsAFormatterOfDates(
        DateTimeFieldSet $fieldSet,
        string $name,
        string $label,
        string $patternLabel,
    ): void {
        $formatter = self::formatter($fieldSet);
        $description = $formatter->description();

        self::assertSame($name, $formatter->name());
        self::assertSame([\DateTimeInterface::class], $formatter->types());
        self::assertSame($label, $description->label());
        self::assertSame(
            ['pattern' => $patternLabel],
            array_combine(
                array_map(
                    static fn(Parameter $parameter): string
                        => $parameter->name(),
                    $description->parameters(),
                ),
                array_map(
                    static fn(Parameter $parameter): string
                        => $parameter->label(),
                    $description->parameters(),
                ),
            ),
        );
        self::assertNull($description->parameters()[0]->choices());
    }

    /**
     * @return iterable<string, array{string|\DateTimeInterface, string}>
     */
    public static function dates(): iterable
    {
        yield 'moment in another zone' => [
            new \DateTimeImmutable(
                '2026-03-01 22:30:00',
                new \DateTimeZone('UTC'),
            ),
            '2026-03-02_00.30',
        ];
        yield 'mutable moment' => [
            new \DateTime('2026-03-01 10:00:00', new \DateTimeZone('UTC')),
            '2026-03-01_12.00',
        ];
        yield 'date as text' => ['2026-03-01', '2026-03-01_00.00'];
        yield 'date and time as text' => [
            '2026-03-01 10:30:00',
            '2026-03-01_10.30',
        ];
        yield 'time that the time zone skips' => [
            '2026-03-29 03:30:00',
            '2026-03-29_04.30',
        ];
        yield 'time that the time zone repeats' => [
            '2026-10-25 03:30:00',
            '2026-10-25_03.30',
        ];
        yield 'ISO 8601 with an offset' => [
            '2026-03-01T10:30:00+00:00',
            '2026-03-01_12.30',
        ];
        yield 'ISO 8601 in UTC' => [
            '2026-03-01T10:30:00Z',
            '2026-03-01_12.30',
        ];
        yield 'ISO 8601 in UTC with milliseconds' => [
            '2026-03-01T10:30:00.000Z',
            '2026-03-01_12.30',
        ];
        yield 'ISO 8601 with an offset and nanoseconds' => [
            '2026-03-01T10:30:59.999999999-05:30',
            '2026-03-01_18.00',
        ];
        yield 'ISO 8601 with the offset of UTC and a fraction' => [
            '2026-03-01T10:30:00.5+00:00',
            '2026-03-01_12.30',
        ];
    }

    #[Test]
    #[DataProvider('dates')]
    public function formatsADateInTheTimeZoneOfTheSiteThroughWordPress(
        string|\DateTimeInterface $value,
        string $text,
    ): void {
        $result = self::formatter()->format(new Formatting(
            $value,
            ['pattern' => 'Y-m-d_H.i'],
            new PageLocale(
                Locale::fromIdentifier('en-US'),
                isLoadedByWordPress: true,
            ),
        ));

        self::assertSame($text, $result->value());
    }

    #[Test]
    #[RequiresPhpExtension('intl')]
    #[DataProvider('dates')]
    public function formatsADateInTheTimeZoneOfTheSiteThroughIcu(
        string|\DateTimeInterface $value,
        string $text,
    ): void {
        $result = self::formatter()->format(new Formatting(
            $value,
            ['pattern' => 'Y-m-d_H.i'],
            new PageLocale(
                Locale::fromIdentifier('en-US'),
                isLoadedByWordPress: false,
            ),
        ));

        self::assertSame($text, $result->value());
    }

    /**
     * WordPress stores the date of a post as its author wrote it,
     * and moves a time that the time zone skips,
     * at the start of daylight saving time, forward by what is skipped
     */
    #[Test]
    public function showsATimeThatTheTimeZoneSkipsAsWordPressShowsIt(): void
    {
        $post = get_post(self::factory()->post->create([
            'post_date' => '2026-03-29 03:30:00',
        ]));
        self::assertInstanceOf(\WP_Post::class, $post);
        self::assertSame('2026-03-29 03:30:00', $post->post_date);

        $result = self::formatter()->format(new Formatting(
            $post->post_date,
            ['pattern' => 'Y-m-d_H.i'],
            new PageLocale(
                Locale::fromIdentifier('en-US'),
                isLoadedByWordPress: true,
            ),
        ));

        self::assertSame(get_the_date('Y-m-d_H.i', $post), $result->value());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function patternsOfDatesLongAgoAndFractions(): iterable
    {
        yield 'day before the Gregorian calendar' => [
            '1492-10-12',
            'Y-m-d',
            '1492-10-12',
        ];
        yield 'milliseconds' => [
            '2026-03-01T10:30:15.123456Z',
            's.v',
            '15.123',
        ];
        yield 'microseconds' => [
            '2026-03-01T10:30:15.123456Z',
            's.u',
            '15.123456',
        ];
        yield 'letters after backslashes' => [
            '2026-03-01',
            'j \d\e F \\\\ \u',
            '1 de March \\ u',
        ];
        yield 'backslash at the end' => ['2026-03-01', 'j F\\', '1 March\\'];
    }

    #[Test]
    #[RequiresPhpExtension('intl')]
    #[DataProvider('patternsOfDatesLongAgoAndFractions')]
    public function agreesOnADateThroughWordPressAndThroughIcu(
        string $value,
        string $pattern,
        string $text,
    ): void {
        $texts = array_map(
            static fn(bool $isLoadedByWordPress): ?string
                => self::formatter()->format(new Formatting(
                    $value,
                    ['pattern' => $pattern],
                    new PageLocale(
                        Locale::fromIdentifier('en-US'),
                        $isLoadedByWordPress,
                    ),
                ))->value(),
            [true, false],
        );

        self::assertSame([$text, $text], $texts);
    }

    /**
     * dates in time zones whose rules in the data of ICU differ
     * from those of PHP, and in a zone that the data may not hold
     *
     * @return iterable<string, array{string, string}>
     */
    public static function datesInZonesOfOtherRules(): iterable
    {
        yield 'link in the data of ICU' => ['Africa/Accra', '1944-07-11'];
        yield 'rules of a later version' => ['America/Asuncion', '2030-05-05'];
        yield 'zone of a later version' => ['America/Coyhaique', '2030-05-05'];
        yield 'offset' => ['+05:45', '2030-05-05'];
    }

    #[Test]
    #[RequiresPhpExtension('intl')]
    #[DataProvider('datesInZonesOfOtherRules')]
    public function countsTheTimeOfTheSiteByTheRulesOfPhp(
        string $timezone,
        string $date,
    ): void {
        add_filter(
            'pre_option_timezone_string',
            static fn(): string => $timezone,
        );

        $result = self::formatter()->format(new Formatting(
            $date,
            ['pattern' => 'Y-m-d_H.i_A'],
            new PageLocale(
                Locale::fromIdentifier('en-US'),
                isLoadedByWordPress: false,
            ),
        ));

        self::assertSame("{$date}_00.00_AM", $result->value());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function yearsBeforeTheFirstOne(): iterable
    {
        yield 'year before the era' => ['-0044-03-15', '-0044-03-15_-44'];
        yield 'year zero' => ['0000-06-01', '0000-06-01_00'];
    }

    #[Test]
    #[RequiresPhpExtension('intl')]
    #[DataProvider('yearsBeforeTheFirstOne')]
    public function writesTheYearBeforeTheFirstOneThroughIcuAsPhp(
        string $date,
        string $text,
    ): void {
        $result = self::formatter()->format(new Formatting(
            new \DateTimeImmutable($date),
            ['pattern' => 'Y-m-d_y'],
            new PageLocale(
                Locale::fromIdentifier('en-US'),
                isLoadedByWordPress: false,
            ),
        ));

        self::assertSame($text, $result->value());
    }

    /**
     * a site may write letters into its date format after backslashes
     */
    #[Test]
    public function keepsTheEscapedLettersOfTheDateFormatOfTheSite(): void
    {
        update_option('date_format', 'j \\v\\u v \\\\u');

        $result = self::formatter()->format(new Formatting(
            new \DateTimeImmutable('2026-03-01 12:00:00.123456'),
            [],
            new PageLocale(
                Locale::fromIdentifier('en-US'),
                isLoadedByWordPress: true,
            ),
        ));

        self::assertSame('1 vu 123 \\123456', $result->value());
    }

    /**
     * @return iterable<string, array{DateTimeFieldSet, string}>
     */
    public static function textsInTheFormatsOfTheSite(): iterable
    {
        yield 'date' => [DateTimeFieldSet::Date, '1 March 2026'];
        yield 'time' => [DateTimeFieldSet::Time, '18:30'];
        yield 'date and time' => [
            DateTimeFieldSet::DateAndTime,
            '1 March 2026 at 18:30',
        ];
    }

    #[Test]
    #[DataProvider('textsInTheFormatsOfTheSite')]
    public function takesTheFormatsOfTheGeneralSettingsByDefault(
        DateTimeFieldSet $fieldSet,
        string $text,
    ): void {
        $result = self::formatter($fieldSet)->format(
            new Formatting(
                self::evening(),
                [],
                new PageLocale(
                    Locale::fromIdentifier('en-US'),
                    isLoadedByWordPress: true,
                ),
            ),
        );

        self::assertSame($text, $result->value());
    }

    /**
     * a site may leave the custom format of its general settings empty
     *
     * @return iterable<string, array{string, string}>
     */
    public static function emptyFormatsOfTheSite(): iterable
    {
        yield 'date format' => ['date_format', '18:30'];
        yield 'time format' => ['time_format', '1 March 2026'];
    }

    #[Test]
    #[DataProvider('emptyFormatsOfTheSite')]
    public function showsTheOtherOneWhereTheSiteLeavesOneFormatEmpty(
        string $option,
        string $text,
    ): void {
        update_option($option, '');

        $result = self::formatter(DateTimeFieldSet::DateAndTime)->format(
            new Formatting(
                self::evening(),
                [],
                new PageLocale(
                    Locale::fromIdentifier('en-US'),
                    isLoadedByWordPress: true,
                ),
            ),
        );

        self::assertSame($text, $result->value());
    }

    /**
     * WordPress joins the date and the time of a comment by a text
     * that each of its translations holds
     */
    #[Test]
    public function joinsADateAndATimeAsWordPressJoinsThoseOfAComment(): void
    {
        add_filter(
            'gettext_default',
            static fn(string $translation, string $text): string
                => $text === '%1$s at %2$s' ? '%2$s, %1$s' : $translation,
            10,
            2,
        );
        $comment = self::factory()->comment->create_and_get([
            'comment_post_ID' => self::factory()->post->create(),
            'comment_date' => '2026-03-01 18:30:05',
        ]);
        self::assertInstanceOf(\WP_Comment::class, $comment);

        $result = self::formatter(DateTimeFieldSet::DateAndTime)->format(
            new Formatting(
                $comment->comment_date,
                [],
                new PageLocale(
                    Locale::fromIdentifier('uk'),
                    isLoadedByWordPress: true,
                ),
            ),
        );

        self::assertSame('18:30, 1 March 2026', $result->value());
        self::assertStringContainsString(
            $result->value(),
            (string) wp_list_comments(['echo' => false], [$comment]),
        );
    }

    /**
     * @return iterable<string, array{DateTimeFieldSet}>
     */
    public static function fieldSets(): iterable
    {
        foreach (DateTimeFieldSet::cases() as $fieldSet) {
            yield $fieldSet->value => [$fieldSet];
        }
    }

    #[Test]
    #[RequiresPhpExtension('intl')]
    #[DataProvider('fieldSets')]
    public function takesThePatternOfTheTagInPlaceOfTheDefault(
        DateTimeFieldSet $fieldSet,
    ): void {
        $texts = array_map(
            static fn(bool $isLoadedByWordPress): ?string
                => self::formatter($fieldSet)->format(new Formatting(
                    self::evening(),
                    ['pattern' => 'd.m.Y G.i'],
                    new PageLocale(
                        Locale::fromIdentifier('en-US'),
                        $isLoadedByWordPress,
                    ),
                ))->value(),
            [true, false],
        );

        self::assertSame(['01.03.2026 18.30', '01.03.2026 18.30'], $texts);
    }

    #[Test]
    #[RequiresPhpExtension('intl')]
    public function showsTheStartOfTheDayOfADateWithoutATime(): void
    {
        $texts = array_map(
            static fn(bool $isLoadedByWordPress): ?string
                => self::formatter(DateTimeFieldSet::Time)->format(
                    new Formatting(
                        '2026-03-01',
                        [],
                        new PageLocale(
                            Locale::fromIdentifier('uk'),
                            $isLoadedByWordPress,
                        ),
                    ),
                )->value(),
            [true, false],
        );

        self::assertSame(['00:00', '00:00'], $texts);
    }

    #[Test]
    public function namesTheMonthAsTheTranslationNamesIt(): void
    {
        self::locale()->month['03'] = 'bereznia';

        $result = self::formatter()->format(
            new Formatting(
                '2026-03-01',
                [],
                new PageLocale(
                    Locale::fromIdentifier('uk'),
                    isLoadedByWordPress: true,
                ),
            ),
        );

        self::assertSame('1 bereznia 2026', $result->value());
    }

    /**
     * @return iterable<string, array{string, ?string, string}>
     */
    public static function localeDates(): iterable
    {
        $march = "M\u{00E4}rz";
        // March in a date, "bereznia", and the short word for year, "r."
        $ukrainianMarch = "\u{0431}\u{0435}\u{0440}\u{0435}\u{0437}\u{043D}"
            . "\u{044F}";
        $ukrainianYear = "\u{0440}.";
        // March standing alone, "berezen", and its short name, "ber."
        $ukrainianMonth = "\u{0431}\u{0435}\u{0440}\u{0435}\u{0437}\u{0435}"
            . "\u{043D}\u{044C}";
        $ukrainianShortMonth = "\u{0431}\u{0435}\u{0440}.";
        // Sunday, "nedilia", and its short name, "nd"
        $ukrainianSunday = "\u{043D}\u{0435}\u{0434}\u{0456}\u{043B}\u{044F}";
        $ukrainianShortSunday = "\u{043D}\u{0434}";
        // March in Persian, "mars", between the day and the year
        // in Extended Arabic-Indic digits
        $persianDate = "\u{06F1} \u{0645}\u{0627}\u{0631}\u{0633}"
            . " \u{06F2}\u{06F0}\u{06F2}\u{06F6}";
        // the date 01.03.2026 in Arabic-Indic digits
        $arabicDate = "\u{0660}\u{0661}.\u{0660}\u{0663}."
            . "\u{0662}\u{0660}\u{0662}\u{0666}";

        yield 'long date of German' => ['de-DE', null, "1. {$march} 2026"];
        yield 'long date of Ukrainian' => [
            'uk',
            null,
            "1 {$ukrainianMarch} 2026\u{202F}{$ukrainianYear}",
        ];
        yield 'Gregorian year in the digits of Persian' => [
            'fa-IR',
            null,
            $persianDate,
        ];
        // March in Thai, "minakhom", and the era, "kho so",
        // which tells the year from that of the Buddhist calendar
        yield 'era of the Gregorian calendar in Thai' => [
            'th',
            null,
            "1 \u{0E21}\u{0E35}\u{0E19}\u{0E32}\u{0E04}\u{0E21}"
                . " \u{0E04}.\u{0E28}. 2026",
        ];
        yield 'Gregorian calendar in a locale that names another one' => [
            'th-u-ca-buddhist',
            null,
            "1 \u{0E21}\u{0E35}\u{0E19}\u{0E32}\u{0E04}\u{0E21}"
                . " \u{0E04}.\u{0E28}. 2026",
        ];
        // ICU writes these numerals by rules:
        // 2026 as two thousand two ten six, and 26 as two ten six.
        // in the long date the word for its unit follows each number
        yield 'long date in Japanese numerals' => [
            'ja-JP-u-nu-jpan',
            null,
            "\u{4E8C}\u{5343}\u{4E8C}\u{5341}\u{516D}\u{5E74}"
                . "\u{4E09}\u{6708}\u{4E00}\u{65E5}",
        ];
        yield 'number of PHP in Japanese numerals' => [
            'ja-JP-u-nu-jpan',
            'y/n',
            "\u{4E8C}\u{5341}\u{516D}/\u{4E09}",
        ];
        yield 'number of PHP in the digits that the locale names' => [
            'ja-JP-u-nu-hanidec',
            'y/n',
            "\u{4E8C}\u{516D}/\u{4E09}",
        ];
        yield 'variant of a locale of the data' => [
            'de-DE-formal',
            null,
            "1. {$march} 2026",
        ];
        yield 'names of Ukrainian standing alone' => [
            'uk',
            'l, F Y',
            "{$ukrainianSunday}, {$ukrainianMonth} 2026",
        ];
        yield 'month of Ukrainian after its day' => [
            'uk',
            'l, j F Y, H:i',
            "{$ukrainianSunday}, 1 {$ukrainianMarch} 2026, 00:00",
        ];
        yield 'month of Ukrainian after its day and signs' => [
            'uk',
            'd-F',
            "01-{$ukrainianMarch}",
        ];
        yield 'month of Ukrainian after its day and an escaped sign' => [
            'uk',
            'j\\. F',
            "1. {$ukrainianMarch}",
        ];
        yield 'month of Ukrainian after the suffix of its day' => [
            'uk',
            'jS F',
            "1st {$ukrainianMarch}",
        ];
        yield 'month of Ukrainian before its day' => [
            'uk',
            'F j, Y',
            "{$ukrainianMarch} 1, 2026",
        ];
        yield 'month of Ukrainian parted from a day by a year' => [
            'uk',
            'F Y, j',
            "{$ukrainianMonth} 2026, 1",
        ];
        yield 'month of Ukrainian beside an escaped letter' => [
            'uk',
            '\\j F',
            "j {$ukrainianMonth}",
        ];
        yield 'month of Catalan with the word that joins it' => [
            'ca',
            'j F',
            "1 de mar\u{00E7}",
        ];
        yield 'month of Catalan after a word of the pattern' => [
            'ca',
            'j \\d\\e F \\d\\e Y',
            "1 de mar\u{00E7} de 2026",
        ];
        yield 'backslashes, and characters outside ASCII after them' => [
            'en-US',
            "j \\\\ \\\u{0446}\u{0446} \\",
            "1 \\ \u{0446}\u{0446} \\",
        ];
        yield 'short names of Ukrainian' => [
            'uk',
            'D.j.M',
            "{$ukrainianShortSunday}.1.{$ukrainianShortMonth}",
        ];
        yield 'short month of German after its day' => [
            'de-DE',
            'j. M',
            "1. {$march}",
        ];
        yield 'short day of German standing alone' => ['de-DE', 'D', 'So'];
        yield 'short month of German standing alone' => [
            'de-DE',
            'M',
            "M\u{00E4}r",
        ];
        yield 'letters of one field of ICU side by side' => [
            'en-US',
            'nm.dj.yy.DD.FM',
            '303.011.2626.SunSun.MarchMar',
        ];
        yield 'digits of Arabic in Egypt' => ['ar-EG', 'd.m.Y', $arabicDate];
        yield 'letters that PHP writes and characters that stay' => [
            'en-US',
            'N_e_q',
            '7_Europe/Kyiv_q',
        ];
        yield 'hours on the clock of twelve' => [
            'en-US',
            'g.i.A',
            '12.00.AM',
        ];
        yield 'hours with and without a leading zero' => [
            'en-US',
            'G.H.g.h',
            '0.00.12.12',
        ];
        yield 'half of the day in small letters' => ['en-US', 'g.a', '12.am'];
        yield 'half of the day of Ukrainian in capitals' => [
            'uk',
            'g.A',
            "12.\u{0414}\u{041F}",
        ];
        yield 'half of the day of Ukrainian in small letters' => [
            'uk',
            'g.a',
            "12.\u{0434}\u{043F}",
        ];
    }

    #[Test]
    #[RequiresPhpExtension('intl')]
    #[DataProvider('localeDates')]
    public function formatsADateInTheDataOfIcu(
        string $identifier,
        ?string $pattern,
        string $text,
    ): void {
        $reports = self::reportsOf('wp_trigger_error_run');

        $result = self::formatter()->format(new Formatting(
            '2026-03-01',
            $pattern === null ? [] : ['pattern' => $pattern],
            new PageLocale(
                Locale::fromIdentifier($identifier),
                isLoadedByWordPress: false,
            ),
        ));

        self::assertSame($text, $result->value());
        self::assertSame([], $reports->calls);
    }

    /**
     * the digits of Arabic in Egypt are the Arabic-Indic ones
     *
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function datesInDefaultDigits(): iterable
    {
        // the first of March, "mars", and the year
        yield 'long date' => [
            [],
            "\u{0661} \u{0645}\u{0627}\u{0631}\u{0633}"
                . " \u{0662}\u{0660}\u{0662}\u{0666}",
        ];
        yield 'pattern' => [
            ['pattern' => 'y/n'],
            "\u{0662}\u{0666}/\u{0663}",
        ];
    }

    /**
     * @param array<string, string> $arguments
     */
    #[Test]
    #[RequiresPhpExtension('intl')]
    #[DataProvider('datesInDefaultDigits')]
    public function formatsADateInTheDefaultDigitsForASystemThatIcuDoesNotKnow(
        array $arguments,
        string $text,
    ): void {
        $reports = self::reportsOf('wp_trigger_error_run');
        $formatter = self::formatter();
        $texts = [];

        self::triggeredErrors(
            static function () use ($formatter, $arguments, &$texts): void {
                $texts[] = $formatter->format(new Formatting(
                    '2026-03-01',
                    $arguments,
                    new PageLocale(
                        Locale::fromIdentifier('ar-EG-u-nu-zzzz'),
                        isLoadedByWordPress: false,
                    ),
                ))->value();
            },
        );

        self::assertSame([$text], $texts);
        self::assertSame(
            [IcuNumberingSystems::class . '::dateLocale'],
            array_column($reports->calls, 0),
        );
    }

    /**
     * @return iterable<string, array{DateTimeFieldSet, string, string}>
     */
    public static function localeTimes(): iterable
    {
        // "1 bereznia 2026 r.", and the word that joins the time to it, "o"
        $ukrainianDate = "1 \u{0431}\u{0435}\u{0440}\u{0435}\u{0437}\u{043D}"
            . "\u{044F} 2026\u{202F}\u{0440}.";

        yield 'time of Ukrainian' => [DateTimeFieldSet::Time, 'uk', '18:30'];
        yield 'time of Danish' => [DateTimeFieldSet::Time, 'da-DK', '18.30'];
        yield 'time of Persian in its digits' => [
            DateTimeFieldSet::Time,
            'fa-IR',
            "\u{06F1}\u{06F8}:\u{06F3}\u{06F0}",
        ];
        yield 'date and time of Ukrainian' => [
            DateTimeFieldSet::DateAndTime,
            'uk',
            "{$ukrainianDate} \u{043E} 18:30",
        ];
        yield 'date and time of German' => [
            DateTimeFieldSet::DateAndTime,
            'de-DE',
            "1. M\u{00E4}rz 2026 um 18:30",
        ];
        yield 'date and time of Japanese' => [
            DateTimeFieldSet::DateAndTime,
            'ja',
            "2026\u{5E74}3\u{6708}1\u{65E5} 18:30",
        ];
    }

    #[Test]
    #[RequiresPhpExtension('intl')]
    #[DataProvider('localeTimes')]
    public function formatsATimeInTheDataOfIcu(
        DateTimeFieldSet $fieldSet,
        string $identifier,
        string $text,
    ): void {
        $result = self::formatter($fieldSet)->format(
            new Formatting(
                self::evening(),
                [],
                new PageLocale(
                    Locale::fromIdentifier($identifier),
                    isLoadedByWordPress: false,
                ),
            ),
        );

        self::assertSame($text, $result->value());
    }

    /**
     * Finnish names a day inside a date in the essive case,
     * "maanantaina", on Monday
     */
    #[Test]
    #[RequiresPhpExtension('intl')]
    public function namesADayOfTheWeekAsItStandsAlone(): void
    {
        $result = self::formatter()->format(
            new Formatting(
                '2026-03-02',
                ['pattern' => 'l'],
                new PageLocale(
                    Locale::fromIdentifier('fi'),
                    isLoadedByWordPress: false,
                ),
            ),
        );

        self::assertSame('maanantai', $result->value());
    }

    /**
     * what `DateTimeInterface::format()` writes for each letter of a number
     * of the day, the week, the month, the year or the time
     * that no field of ICU writes as PHP does,
     * and for such a letter after a field of ICU
     *
     * @return iterable<string, array{string, string}>
     */
    public static function numbersThatPhpWrites(): iterable
    {
        yield 'day of the week of ISO 8601' => ['N', '1'];
        yield 'day of the week' => ['w', '1'];
        yield 'day of the year' => ['z', '364'];
        yield 'week of ISO 8601' => ['W', '01'];
        yield 'days of the month' => ['t', '31'];
        yield 'leap year' => ['L', '1'];
        yield 'year of the week of ISO 8601' => ['o', '2025'];
        yield 'year of two digits' => ['y', '24'];
        yield 'expanded year' => ['X', '+2024'];
        yield 'expanded year where required' => ['x', '2024'];
        yield 'Swatch Internet time' => ['B', '509'];
        yield 'microseconds' => ['u', '123456'];
        yield 'second and its fraction' => ['s.u', '15.123456'];
    }

    /**
     * the digits of Persian are the Extended Arabic-Indic ones,
     * which ICU writes its own fields of a date in
     */
    #[Test]
    #[RequiresPhpExtension('intl')]
    #[DataProvider('numbersThatPhpWrites')]
    public function writesANumberOfPhpInTheDigitsOfTheLocale(
        string $pattern,
        string $number,
    ): void {
        $result = self::formatter()->format(new Formatting(
            new \DateTimeImmutable('2024-12-30 13:14:15.123456', wp_timezone()),
            ['pattern' => $pattern],
            new PageLocale(
                Locale::fromIdentifier('fa-IR'),
                isLoadedByWordPress: false,
            ),
        ));

        self::assertSame(self::inPersianDigits($number), $result->value());
    }

    /**
     * what `DateTimeInterface::format()` writes for each letter
     * of the time zone and of a whole date, and for the suffix of a day
     *
     * @return iterable<string, array{string, string}>
     */
    public static function textsOfEveryLocale(): iterable
    {
        yield 'English suffix of a day' => ['S', 'th'];
        yield 'identifier of the time zone' => ['e', 'Europe/Kyiv'];
        yield 'daylight saving time' => ['I', '0'];
        yield 'offset' => ['O', '+0200'];
        yield 'offset with a colon' => ['P', '+02:00'];
        yield 'offset with a colon or Z' => ['p', '+02:00'];
        yield 'abbreviation of the time zone' => ['T', 'EET'];
        yield 'offset in seconds' => ['Z', '7200'];
        yield 'date of ISO 8601' => ['c', '2024-12-30T13:14:15+02:00'];
        yield 'date of RFC 2822' => ['r', 'Mon, 30 Dec 2024 13:14:15 +0200'];
        yield 'seconds since the Unix epoch' => ['U', '1735557255'];
    }

    #[Test]
    #[RequiresPhpExtension('intl')]
    #[DataProvider('textsOfEveryLocale')]
    public function writesTheTimeZoneAndAWholeDateAsPhpWritesThem(
        string $pattern,
        string $text,
    ): void {
        $result = self::formatter()->format(new Formatting(
            new \DateTimeImmutable('2024-12-30 13:14:15.123456', wp_timezone()),
            ['pattern' => $pattern],
            new PageLocale(
                Locale::fromIdentifier('fa-IR'),
                isLoadedByWordPress: false,
            ),
        ));

        self::assertSame($text, $result->value());
    }

    /**
     * a site may take an offset from UTC for its time zone,
     * whose name in PHP then holds digits:
     * the numbering system of the locale leaves them as they are
     */
    #[Test]
    #[RequiresPhpExtension('intl')]
    public function writesATimeZoneThatIsAnOffsetAsPhpWritesIt(): void
    {
        add_filter(
            'pre_option_timezone_string',
            static fn(): string => '+02:00',
        );

        $result = self::formatter()->format(
            new Formatting(
                new \DateTimeImmutable('2024-12-30 13:14:15', wp_timezone()),
                ['pattern' => 'e_T'],
                new PageLocale(
                    Locale::fromIdentifier('fa-IR'),
                    isLoadedByWordPress: false,
                ),
            ),
        );

        self::assertSame('+02:00_GMT+0200', $result->value());
    }

    #[Test]
    #[RequiresPhpExtension('intl')]
    public function formatsThroughWordPressWithoutDataAndReports(): void
    {
        $formatter = self::formatter();
        $reports = self::reportsOf('wp_trigger_error_run');

        $errors = self::triggeredErrors(
            static function () use ($formatter): void {
                $formatter->format(
                    new Formatting(
                        '2026-03-01',
                        [],
                        new PageLocale(
                            Locale::fromIdentifier('arg-ES'),
                            isLoadedByWordPress: false,
                        ),
                    ),
                );
            },
        );
        $result = $formatter->format(
            new Formatting(
                '2026-03-01',
                [],
                new PageLocale(
                    Locale::fromIdentifier('arg-ES'),
                    isLoadedByWordPress: false,
                ),
            ),
        );

        self::assertSame('1 March 2026', $result->value());
        self::assertSame(
            [[
                'level' => E_USER_NOTICE,
                'message' => DateTimeFormatter::class . '::format(): numbers,'
                    . ' dates and times in the locale arg-ES show as in the'
                    . ' locale en-US, since WordPress did not load arg-ES for'
                    . ' the request'
                    . ' and the data of ICU of the extension intl do not hold'
                    . ' it. a version of ICU that holds the locale shows them in'
                    . ' the locale, and so does a translation of WordPress in it'
                    . ' where determine_locale() gives the locale.',
            ]],
            $errors,
        );
        self::assertCount(1, $reports->calls);
    }

    #[Test]
    public function formatsThroughWordPressWithoutIntlAndReports(): void
    {
        self::skipWithIntl();
        $formatter = self::formatter();
        $result = null;

        $errors = self::triggeredErrors(
            static function () use ($formatter, &$result): void {
                $result = $formatter->format(new Formatting(
                    '2026-03-01',
                    [],
                    new PageLocale(
                        Locale::fromIdentifier('de-DE'),
                        isLoadedByWordPress: false,
                    ),
                ));
            },
        );

        self::assertInstanceOf(Result::class, $result);
        self::assertSame('1 March 2026', $result->value());
        self::assertSame(
            [[
                'level' => E_USER_NOTICE,
                'message' => DateTimeFormatter::class . '::format(): numbers,'
                    . ' dates and times in the locale de-DE show as in the'
                    . ' locale en-US, since WordPress did not load de-DE for'
                    . ' the request and the extension intl, which holds the'
                    . ' data of locales, is not loaded. load the extension'
                    . ' intl.',
            ]],
            $errors,
        );
    }

    /**
     * @return iterable<string, array{DateTimeFieldSet, string}>
     */
    public static function formatsThatAreNoText(): iterable
    {
        yield 'date' => [DateTimeFieldSet::Date, 'date_format'];
        yield 'time' => [DateTimeFieldSet::Time, 'time_format'];
        yield 'date of a date and time' => [
            DateTimeFieldSet::DateAndTime,
            'date_format',
        ];
        yield 'time of a date and time' => [
            DateTimeFieldSet::DateAndTime,
            'time_format',
        ];
    }

    /**
     * a filter of the option may give the format of the site
     * as a value that is no text
     */
    #[Test]
    #[DataProvider('formatsThatAreNoText')]
    public function givesValueNotFormattedForAFormatThatIsNoText(
        DateTimeFieldSet $fieldSet,
        string $option,
    ): void {
        add_filter(
            "pre_option_{$option}",
            static fn(): array => ['j F Y'],
        );

        $result = self::formatter($fieldSet)->format(
            new Formatting(
                '2026-03-01',
                [],
                new PageLocale(
                    Locale::fromIdentifier('en-US'),
                    isLoadedByWordPress: true,
                ),
            ),
        );

        self::assertSame(Reason::ValueNotFormatted, $result->reason());
    }

    #[Test]
    public function givesValueNotFormattedOutsideBothTranslationAndData(): void
    {
        $formatter = self::formatter();
        $result = null;
        add_filter(
            'pre_option_date_format',
            static fn(): array => ['j F Y'],
        );

        self::triggeredErrors(
            static function () use ($formatter, &$result): void {
                $result = $formatter->format(new Formatting(
                    '2026-03-01',
                    [],
                    new PageLocale(
                        Locale::fromIdentifier('arg'),
                        isLoadedByWordPress: false,
                    ),
                ));
            },
        );

        self::assertInstanceOf(Result::class, $result);
        self::assertSame(Reason::ValueNotFormatted, $result->reason());
    }

    /**
     * @return iterable<string, array{string|object}>
     */
    public static function nonDates(): iterable
    {
        yield 'day that the calendar does not have' => ['2026-02-30'];
        yield 'hour that the clock does not have' => ['2026-03-01 25:00:00'];
        yield 'other order' => ['01.03.2026'];
        yield 'time without seconds' => ['2026-03-01 10:30'];
        yield 'text' => ['tomorrow'];
        yield 'number' => [new Decimal('5')];
    }

    #[Test]
    #[DataProvider('nonDates')]
    public function givesValueNotFormattedForANonDate(
        string|object $value,
    ): void {
        $result = self::formatter()->format(
            new Formatting($value),
        );

        self::assertSame(Reason::ValueNotFormatted, $result->reason());
    }

    /**
     * the text with its ASCII digits as the Extended Arabic-Indic ones
     */
    private static function inPersianDigits(string $text): string
    {
        return str_replace(
            ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'],
            [
                "\u{06F0}",
                "\u{06F1}",
                "\u{06F2}",
                "\u{06F3}",
                "\u{06F4}",
                "\u{06F5}",
                "\u{06F6}",
                "\u{06F7}",
                "\u{06F8}",
                "\u{06F9}",
            ],
            $text,
        );
    }

    /**
     * half past six in the evening of the first of March 2026
     * in the time zone of the site
     */
    private static function evening(): \DateTimeImmutable
    {
        return new \DateTimeImmutable(
            '2026-03-01 16:30:05',
            new \DateTimeZone('UTC'),
        );
    }

    /**
     * @return iterable<string, array{PageLocale, bool}>
     */
    public static function localesOfTheText(): iterable
    {
        yield 'loaded by WordPress' => [
            new PageLocale(
                Locale::fromIdentifier('arg'),
                isLoadedByWordPress: true,
            ),
            true,
        ];
        yield 'of the data of ICU' => [
            new PageLocale(
                Locale::fromIdentifier('de-DE'),
                isLoadedByWordPress: false,
            ),
            true,
        ];
        yield 'of neither' => [
            new PageLocale(
                Locale::fromIdentifier('arg'),
                isLoadedByWordPress: false,
            ),
            false,
        ];
    }

    /**
     * a text that fell back to the locale of WordPress
     * is not in the one that was asked for
     */
    #[Test]
    #[RequiresPhpExtension('intl')]
    #[DataProvider('localesOfTheText')]
    public function tellsWhetherItsTextIsInTheLocale(
        PageLocale $pageLocale,
        bool $isLocalized,
    ): void {
        $formatter = self::formatter();
        $result = null;

        self::triggeredErrors(
            static function () use (
                $formatter,
                $pageLocale,
                &$result,
            ): void {
                $result = $formatter
                    ->format(new Formatting('2026-03-01', [], $pageLocale));
            },
        );

        self::assertInstanceOf(Result::class, $result);
        self::assertSame($isLocalized, $result->isLocalized());
    }

    private static function formatter(
        DateTimeFieldSet $fieldSet = DateTimeFieldSet::Date,
    ): DateTimeFormatter {
        return new DateTimeFormatter(
            $fieldSet,
            new IcuLocales(),
            new IcuDates(
                new IcuNumberingSystems(new WordPressFailureReports()),
            ),
            self::coreLocale(),
            new WordPressFailureReports(),
        );
    }

    private static function locale(): \WP_Locale
    {
        $locale = $GLOBALS['wp_locale'] ?? null;
        self::assertInstanceOf(\WP_Locale::class, $locale);

        return $locale;
    }
}
