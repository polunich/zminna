<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Locale\Infrastructure\TranslationPlugin;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Infrastructure\TranslationPlugin\ReadFilterValues;
use Polunich\Zminna\Shared\Presentation\Hook\GuardedHookCallbacks;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

final class ReadFilterValuesTest extends WordPressTestCase
{
    /**
     * a plugin may add its own value to the filter at any priority
     */
    #[Test]
    public function givesTheFiltersTheirValuesDuringARead(): void
    {
        $values = self::valuesWithHooks();
        add_filter('acme_fields', static fn(): array => ['name'], PHP_INT_MAX - 1);

        self::assertSame(
            ['fields' => [], 'keepsIds' => true],
            $values->during(self::filteredValues(...)),
        );
    }

    #[Test]
    public function leavesTheFiltersAloneOutsideARead(): void
    {
        $values = self::valuesWithHooks();

        self::assertSame(
            ['fields' => ['title'], 'keepsIds' => false],
            self::filteredValues(),
        );

        $values->during(static fn(): null => null);

        self::assertSame(
            ['fields' => ['title'], 'keepsIds' => false],
            self::filteredValues(),
        );
    }

    #[Test]
    public function goesOnWithAReadAfterAnotherOneInsideIt(): void
    {
        $values = self::valuesWithHooks();

        self::assertSame(
            ['fields' => [], 'keepsIds' => true],
            $values->during(static function () use ($values): array {
                $values->during(static fn(): null => null);

                return self::filteredValues();
            }),
        );
    }

    #[Test]
    public function endsAReadThatThrows(): void
    {
        $values = self::valuesWithHooks();
        $exception = new \RuntimeException('no term');
        $caught = null;

        try {
            $values->during(static fn(): never => throw $exception);
        } catch (\RuntimeException $caught) {
        }

        self::assertSame($exception, $caught);
        self::assertSame(
            ['fields' => ['title'], 'keepsIds' => false],
            self::filteredValues(),
        );
    }

    /**
     * the values of the filters as a plugin asks for them
     *
     * @return array{fields: mixed, keepsIds: mixed}
     */
    private static function filteredValues(): array
    {
        return [
            'fields' => apply_filters('acme_fields', ['title']),
            'keepsIds' => apply_filters('acme_keeps_ids', false),
        ];
    }

    private static function valuesWithHooks(): ReadFilterValues
    {
        $values = new ReadFilterValues(
            new GuardedHookCallbacks(),
            ['acme_fields' => [], 'acme_keeps_ids' => true],
        );
        $values->addHooks();

        return $values;
    }
}
