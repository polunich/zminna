<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Application\Reading;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Source\Application\Reading\RequestData;
use Polunich\Zminna\Source\Application\Report\WrongUse;
use Polunich\Zminna\Tests\Unit\Source\Application\HooksSpy;
use Polunich\Zminna\Tests\Unit\Source\Application\Report\WrongUseReportsSpy;

final class RequestDataTest extends TestCase
{
    private const FUNCTION_NAME = RequestData::class . '::filtered';

    private HooksSpy $hooks;

    private WrongUseReportsSpy $wrongUseReports;

    private ServedRequestStub $servedRequest;

    protected function setUp(): void
    {
        $this->hooks = new HooksSpy();
        $this->wrongUseReports = new WrongUseReportsSpy();
        $this->servedRequest = new ServedRequestStub();
    }

    #[Test]
    public function readsTheFilterOnceAndOnlyWhenAsked(): void
    {
        $this->hooks->requestData = ['status' => 'available'];
        $requestData = $this->requestData();
        self::assertSame(0, $this->hooks->requestDataCallCount);

        $first = $requestData->values();
        $second = $requestData->values();

        self::assertSame(['status' => 'available'], $first);
        self::assertSame($first, $second);
        self::assertSame(1, $this->hooks->requestDataCallCount);
    }

    #[Test]
    public function givesTheQueryParametersOfTheVisitorByDefault(): void
    {
        $this->servedRequest->queryParameters = ['status' => 'sold', 'page' => '2'];

        $values = $this->requestData()->values();

        self::assertSame(['status' => 'sold', 'page' => '2'], $values);
        self::assertSame(
            [['status' => 'sold', 'page' => '2']],
            $this->hooks->requestDataArguments,
        );
    }

    /**
     * the filter that threw has given no request data,
     * so the next read asks it again
     */
    #[Test]
    public function appliesTheFilterAgainAfterItThrew(): void
    {
        $this->servedRequest->queryParameters = ['status' => 'sold'];
        $requestData = $this->requestData();
        $this->hooks->requestData = static function (): never {
            throw new \RuntimeException('no database.');
        };

        try {
            $requestData->values();
            self::fail('the filter did not throw.');
        } catch (\RuntimeException) {
        }

        $this->hooks->requestData = ['status' => 'available'];

        self::assertSame(['status' => 'available'], $requestData->values());
    }

    /**
     * a callback of the filter may show a tag whose source needs request data,
     * such as in the title of a post
     */
    #[Test]
    public function givesTheQueryParametersToACallbackOfTheFilter(): void
    {
        $this->servedRequest->queryParameters = ['status' => 'sold'];
        $requestData = $this->requestData();
        $inside = null;
        $this->hooks->requestData = static function (
            array $queryParameters,
        ) use ($requestData, &$inside): array {
            $inside = $requestData->values();

            return $queryParameters + ['currency' => 'UAH'];
        };

        $values = $requestData->values();

        self::assertSame(['status' => 'sold'], $inside);
        self::assertSame(['status' => 'sold', 'currency' => 'UAH'], $values);
        self::assertSame($values, $requestData->values());
        self::assertSame(1, $this->hooks->requestDataCallCount);
    }

    #[Test]
    public function takesWhatTheFilterMakesOfTheQueryParameters(): void
    {
        $this->servedRequest->queryParameters = ['status' => 'sold'];
        $this->hooks->requestData = ['status' => 'sold', 'currency' => 'UAH'];

        $values = $this->requestData()->values();

        self::assertSame(['status' => 'sold', 'currency' => 'UAH'], $values);
    }

    #[Test]
    public function keepsScalarsOfEveryTypeUnderStringKeys(): void
    {
        $this->hooks->requestData = [
            'string' => 'available',
            'integer' => 1,
            'float' => 1.5,
            'boolean' => false,
        ];

        $values = $this->requestData()->values();

        self::assertSame($this->hooks->requestData, $values);
        self::assertSame([], $this->wrongUseReports->wrongUses);
    }

    #[Test]
    public function dropsAResultThatIsNoArray(): void
    {
        $this->hooks->requestData = 'available';

        $values = $this->requestData()->values();

        self::assertSame([], $values);
        self::assertSame(
            [[self::FUNCTION_NAME, WrongUse::NonArrayRequestData, ['string']]],
            $this->wrongUseReports->wrongUses,
        );
    }

    #[Test]
    public function dropsAnIteratorInPlaceOfAnArray(): void
    {
        $this->hooks->requestData = new \ArrayIterator(['status' => 'available']);

        $values = $this->requestData()->values();

        self::assertSame([], $values);
        self::assertCount(1, $this->wrongUseReports->wrongUses);
    }

    #[Test]
    public function dropsEachEntryOfTheWrongType(): void
    {
        $this->hooks->requestData = [
            'status' => 'available',
            '5' => 'numeric key',
            'list' => ['a'],
            'none' => null,
            'object' => new \stdClass(),
        ];

        $values = $this->requestData()->values();

        self::assertSame(['status' => 'available'], $values);
        self::assertSame(
            [
                [
                    self::FUNCTION_NAME,
                    WrongUse::InvalidRequestDataEntry,
                    ['string', 'int', '5'],
                ],
                [
                    self::FUNCTION_NAME,
                    WrongUse::InvalidRequestDataEntry,
                    ['array', 'string', '"list"'],
                ],
                [
                    self::FUNCTION_NAME,
                    WrongUse::InvalidRequestDataEntry,
                    ['null', 'string', '"none"'],
                ],
                [
                    self::FUNCTION_NAME,
                    WrongUse::InvalidRequestDataEntry,
                    ['stdClass', 'string', '"object"'],
                ],
            ],
            $this->wrongUseReports->wrongUses,
        );
    }

    private function requestData(): RequestData
    {
        return new RequestData(
            $this->servedRequest,
            $this->hooks,
            $this->wrongUseReports,
        );
    }
}
