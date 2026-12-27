<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Application;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Source\Application\InputCheck;
use Polunich\Zminna\Source\Application\Report\Notification;
use Polunich\Zminna\Source\Application\Report\WrongUse;

final class InputCheckTest extends TestCase
{
    #[Test]
    public function givesTheArgumentsThatASourceMayGetAndNotesTheOthers(): void
    {
        $notification = new Notification();

        $accepted = (new InputCheck())->arguments(
            ['id' => '10', 'source' => 'a', 'field' => ' b', 'key' => 5],
            $notification,
        );

        self::assertSame(['id' => '10'], $accepted);
        self::assertSame(
            [
                [WrongUse::InvalidArgumentName, ['source']],
                [WrongUse::InvalidArgumentValue, ['field', ' b']],
                [WrongUse::NonStringArgument, ['key', 'int']],
            ],
            $notification->wrongUses(),
        );
    }

    /**
     * an argument of a formatter may have a name that none of a source may
     */
    #[Test]
    public function givesTheArgumentsThatAFormatterMayGetAndNotesTheOthers(
    ): void {
        $notification = new Notification();

        $accepted = (new InputCheck())->formatArguments(
            ['source' => 'a', 'Mode' => 'b', 'style' => '', 'width' => null],
            $notification,
        );

        self::assertSame(['source' => 'a'], $accepted);
        self::assertSame(
            [
                [WrongUse::InvalidFormatArgumentName, ['Mode']],
                [WrongUse::InvalidFormatArgumentValue, ['style', '']],
                [WrongUse::NonStringFormatArgument, ['width', 'null']],
            ],
            $notification->wrongUses(),
        );
    }

    #[Test]
    public function notesANameThatNoArgumentMayHave(): void
    {
        $notification = new Notification();
        $inputCheck = new InputCheck();

        $inputCheck->checkArgumentName('id', $notification);
        $inputCheck->checkArgumentName('format', $notification);

        self::assertSame(
            [[WrongUse::InvalidArgumentName, ['format']]],
            $notification->wrongUses(),
        );
    }

    /**
     * PHP turns the key `7` into an integer, and leaves `07` a string
     */
    #[Test]
    public function givesTheRequestDataUnderStringKeysAndNotesTheOthers(): void
    {
        $notification = new Notification();

        $accepted = (new InputCheck())->requestData(
            ['page' => '2', '7' => 'a', '07' => 'b'],
            $notification,
        );

        self::assertSame(['page' => '2', '07' => 'b'], $accepted);
        self::assertSame(
            [[WrongUse::NonStringRequestDataKey, ['7']]],
            $notification->wrongUses(),
        );
    }
}
