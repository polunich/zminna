<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Shared\Application\Report;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Locale\Application\Report\WrongUse as LocaleWrongUse;
use Polunich\Zminna\Replacement\Application\Report\WrongUse as ReplacementWrongUse;
use Polunich\Zminna\Shared\Application\Report\WrongUse;
use Polunich\Zminna\Source\Application\Report\WrongUse as SourceWrongUse;

final class WrongUseTest extends TestCase
{
    /**
     * wrong uses that the routes of the REST API refuse,
     * each by the code that its clients tell it apart by
     *
     * @return iterable<string, array{WrongUse}>
     */
    public static function refusedWrongUses(): iterable
    {
        yield 'early_read' => [LocaleWrongUse::EarlyRead];
        yield 'source_not_registered' => [
            SourceWrongUse::SourceNotRegistered,
        ];
        yield 'no_tag' => [SourceWrongUse::NoTag];
        yield 'defective_tag' => [SourceWrongUse::DefectiveTag];
        yield 'unknown_locale' => [SourceWrongUse::UnknownLocale];
        yield 'invalid_source_name' => [SourceWrongUse::InvalidSourceName];
        yield 'invalid_argument_name' => [SourceWrongUse::InvalidArgumentName];
        yield 'invalid_argument_value' => [
            SourceWrongUse::InvalidArgumentValue,
        ];
        yield 'invalid_formatter_name' => [
            SourceWrongUse::InvalidFormatterName,
        ];
        yield 'invalid_format_argument_name' => [
            SourceWrongUse::InvalidFormatArgumentName,
        ];
        yield 'invalid_format_argument_value' => [
            SourceWrongUse::InvalidFormatArgumentValue,
        ];
        yield 'non_string_request_data_key' => [
            SourceWrongUse::NonStringRequestDataKey,
        ];
        yield 'invalid_text_kinds_entry' => [
            ReplacementWrongUse::InvalidTextKindsEntry,
        ];
        yield 'unsupported_query' => [ReplacementWrongUse::UnsupportedQuery];
        yield 'conflicting_text_kinds' => [ReplacementWrongUse::ConflictingTextKinds];
    }

    #[Test]
    #[DataProvider('refusedWrongUses')]
    public function hasTheCodeThatClientsTellItApartBy(
        WrongUse $wrongUse,
    ): void {
        self::assertSame($this->dataName(), $wrongUse->code());
    }
}
