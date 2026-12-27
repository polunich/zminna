<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Shared\Presentation\RestApi;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\WpJsonApi\Error\ErrorCode;
use Polunich\WpJsonApi\Error\ErrorDescription;
use Polunich\WpJsonApi\Error\JsonApiException;
use Polunich\Zminna\Shared\Presentation\RestApi\Refusals;
use Polunich\Zminna\Source\Application\Report\Notification;
use Polunich\Zminna\Source\Application\Report\WrongUse;
use Polunich\Zminna\Tests\Unit\Shared\Application\LifecycleStub;
use Polunich\Zminna\Tests\Unit\Source\Application\Report\WrongUseReportsSpy;

final class RefusalsTest extends TestCase
{
    #[Test]
    public function letsARequestWithoutAWrongUseThrough(): void
    {
        $this->expectNotToPerformAssertions();

        (new Refusals(new WrongUseReportsSpy()))->refuseWrongQuery(
            new Notification(),
            [],
        );
    }

    /**
     * each wrong use is an error object of its own,
     * at the member that the map names for its case, or at none
     */
    #[Test]
    public function refusesAQueryWithAnErrorForEachWrongUse(): void
    {
        $notification = new Notification();
        $notification->add(WrongUse::SourceNotRegistered, 'acme/places');
        $notification->add(WrongUse::NoTag, 'quantity');

        $exception = self::refusal(
            static fn(Refusals $refusals) => $refusals->refuseWrongQuery(
                $notification,
                [WrongUse::SourceNotRegistered->name => '[source]'],
            ),
        );

        self::assertSame(400, $exception->status());
        self::assertSame(
            [
                [
                    'source_not_registered',
                    'operationInput[source]',
                    null,
                    'SourceNotRegistered acme/places',
                ],
                ['no_tag', null, null, 'NoTag quantity'],
            ],
            self::errors($exception),
        );
    }

    /**
     * the error names the entry of a map, not the map
     */
    #[Test]
    public function refusesAQueryAtTheWrongEntryOfAMap(): void
    {
        $notification = new Notification();
        $notification->add(WrongUse::InvalidArgumentValue, 'field', ' a');

        $exception = self::refusal(
            static fn(Refusals $refusals) => $refusals->refuseWrongQuery(
                $notification,
                [WrongUse::InvalidArgumentValue->name => '[arguments][%s]'],
            ),
        );

        self::assertSame(
            [[
                'invalid_argument_value',
                'operationInput[arguments][field]',
                null,
                'InvalidArgumentValue field  a',
            ]],
            self::errors($exception),
        );
    }

    #[Test]
    public function refusesABodyAtTheMemberOfEachWrongUse(): void
    {
        $notification = new Notification();
        $notification->add(WrongUse::InvalidSourceName, 'post');

        $exception = self::refusal(
            static fn(Refusals $refusals) => $refusals->refuseWrongBody(
                $notification,
                [WrongUse::InvalidSourceName->name => '/meta/source'],
            ),
        );

        self::assertSame(422, $exception->status());
        self::assertSame(
            [[
                'invalid_source_name',
                null,
                '/meta/source',
                'InvalidSourceName post',
            ]],
            self::errors($exception),
        );
    }

    /**
     * a pointer names the entry as a query parameter does
     */
    #[Test]
    public function refusesABodyAtTheWrongEntryOfAMap(): void
    {
        $notification = new Notification();
        $notification->add(WrongUse::InvalidArgumentValue, 'field', ' a');

        $exception = self::refusal(
            static fn(Refusals $refusals) => $refusals->refuseWrongBody(
                $notification,
                [WrongUse::InvalidArgumentValue->name => '/meta/arguments/%s'],
            ),
        );

        self::assertSame(
            [[
                'invalid_argument_value',
                null,
                '/meta/arguments/field',
                'InvalidArgumentValue field  a',
            ]],
            self::errors($exception),
        );
    }

    /**
     * RFC 6901 writes `~` and `/` of a name in two characters each
     */
    #[Test]
    public function escapesTheNameOfAnEntryInAPointer(): void
    {
        $notification = new Notification();
        $notification->add(WrongUse::InvalidArgumentName, 'a/b~c');

        $exception = self::refusal(
            static fn(Refusals $refusals) => $refusals->refuseWrongBody(
                $notification,
                [WrongUse::InvalidArgumentName->name => '/meta/arguments/%s'],
            ),
        );

        self::assertSame(
            ['/meta/arguments/a~1b~0c'],
            array_column(self::errors($exception), 2),
        );
    }

    #[Test]
    public function refusesABodyAtEachWrongEntryOfAList(): void
    {
        $first = new Notification();
        $first->add(WrongUse::InvalidArgumentName, 'Id');
        $first->add(WrongUse::NoTag, 'quantity');
        $third = new Notification();
        $third->add(WrongUse::InvalidArgumentName, 'a/b');

        $exception = self::refusal(
            static fn(Refusals $refusals) => $refusals->refuseWrongBodyEntries(
                '/meta/argumentSets',
                [$first, new Notification(), $third],
                [WrongUse::InvalidArgumentName->name => '/%s'],
            ),
        );

        self::assertSame(422, $exception->status());
        self::assertSame(
            [
                [
                    'invalid_argument_name',
                    null,
                    '/meta/argumentSets/0/Id',
                    'InvalidArgumentName Id',
                ],
                ['no_tag', null, null, 'NoTag quantity'],
                [
                    'invalid_argument_name',
                    null,
                    '/meta/argumentSets/2/a~1b',
                    'InvalidArgumentName a/b',
                ],
            ],
            self::errors($exception),
        );
    }

    #[Test]
    public function letsAListWithoutAWrongEntryThrough(): void
    {
        $this->expectNotToPerformAssertions();

        (new Refusals(new WrongUseReportsSpy()))->refuseWrongBodyEntries(
            '/meta/argumentSets',
            [new Notification()],
            [],
        );
    }

    /**
     * a read before the end of `init` is a fault of the code
     * that dispatched the request, whatever else its client got wrong
     */
    #[Test]
    public function refusesAnEarlyReadAsAFaultOfTheServer(): void
    {
        $notification = new Notification();
        $notification->add(WrongUse::NoTag, 'quantity');
        $lifecycle = new LifecycleStub();
        $lifecycle->hasCompletedInit = false;
        $notification->requireInit($lifecycle);

        $exception = self::refusal(
            static fn(Refusals $refusals) => $refusals->refuseWrongQuery(
                $notification,
                [],
            ),
        );

        self::assertSame(500, $exception->status());
        self::assertSame(
            ['no_tag', 'early_read'],
            array_column(self::errors($exception), 0),
        );
    }

    /**
     * @param \Closure(Refusals<WrongUse>): void $call
     */
    private static function refusal(\Closure $call): JsonApiException
    {
        try {
            $call(new Refusals(new WrongUseReportsSpy()));
        } catch (JsonApiException $exception) {
            return $exception;
        }

        self::fail('the request was not refused.');
    }

    /**
     * the code, the parameter, the pointer and the detail of each error
     *
     * @return list<array{string|ErrorCode, ?string, ?string, ?string}>
     */
    private static function errors(JsonApiException $exception): array
    {
        return array_map(
            static fn(ErrorDescription $description): array => [
                $description->code,
                $description->parameter,
                $description->pointer,
                $description->detail,
            ],
            $exception->descriptions(),
        );
    }
}
