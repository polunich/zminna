<?php

declare(strict_types=1);

namespace Polunich\Zminna\Shared\Presentation\RestApi;

use Polunich\WpJsonApi\Codec\Pointer;
use Polunich\WpJsonApi\Error\ErrorDescription;
use Polunich\WpJsonApi\Error\JsonApiException;
use Polunich\Zminna\Shared\Application\Report\Notification;
use Polunich\Zminna\Shared\Application\Report\WrongUse;
use Polunich\Zminna\Shared\Application\Report\WrongUseReports;

/**
 * refuses a request of the REST API whose use case noted a wrong use,
 * with one error object for each:
 * its code, the message that the service reports, as plain text,
 * and the input that caused it, where the caller names one for its case
 *
 * @internal
 *
 * @template W of WrongUse
 */
final readonly class Refusals
{
    /**
     * the status of a read before the end of the action `init`,
     * which is a fault of the code that dispatched the request,
     * not of its client
     */
    private const SERVER_FAULT = 500;

    /**
     * @param WrongUseReports<W> $wrongUseReports
     */
    public function __construct(
        private WrongUseReports $wrongUseReports,
    ) {}

    /**
     * refuses the request where the notification holds a wrong use,
     * each at the member of the input that the map names for its case:
     * with 400, or with 500 for a read before the end of the action `init`
     *
     * @param Notification<W> $notification
     * @param array<string, string> $members by the name of a case,
     *        each in brackets, as `[source]`,
     *        and a format of `sprintf()` for the arguments of the wrong use,
     *        as `[arguments][%s]` where the first of them is a name
     *
     * @throws JsonApiException
     */
    public function refuseWrongQuery(
        Notification $notification,
        array $members,
    ): void {
        $parameters = array_map(
            static fn(string $member): string
                => Inputs::QUERY_PARAMETER . $member,
            $members,
        );
        self::refuse(
            $this->errors($notification, parameters: $parameters),
            $notification->hasEarlyRead() ? self::SERVER_FAULT : 400,
        );
    }

    /**
     * refuses the request where the notification holds a wrong use,
     * each at the member of the body that the map names for its case:
     * with 422, or with 500 for a read before the end of the action `init`
     *
     * @param Notification<W> $notification
     * @param array<string, string> $pointers JSON pointers into the body,
     *        by the name of a case,
     *        each a format as the members of `refuseWrongQuery()` are,
     *        whose arguments are escaped as RFC 6901 asks
     *
     * @throws JsonApiException
     */
    public function refuseWrongBody(
        Notification $notification,
        array $pointers,
    ): void {
        self::refuse(
            $this->errors($notification, pointers: $pointers),
            $notification->hasEarlyRead() ? self::SERVER_FAULT : 422,
        );
    }

    /**
     * refuses the request with 422
     * where one of the entries of a list in the body holds a wrong use,
     * with the errors of all of them
     *
     * @param string $listPointer the JSON pointer to the list
     * @param list<Notification<W>> $notifications one for each entry
     * @param array<string, string> $pointers those of `refuseWrongBody()`,
     *        each from the entry on
     *
     * @throws JsonApiException
     */
    public function refuseWrongBodyEntries(
        string $listPointer,
        array $notifications,
        array $pointers,
    ): void {
        $errors = [];

        foreach ($notifications as $index => $notification) {
            $entryPointers = array_map(
                static fn(string $pointer): string
                    => "{$listPointer}/{$index}{$pointer}",
                $pointers,
            );
            array_push(
                $errors,
                ...$this->errors($notification, pointers: $entryPointers),
            );
        }

        self::refuse($errors, 422);
    }

    /**
     * the error of each wrong use, in the order found
     *
     * @param Notification<W> $notification
     * @param array<string, string> $parameters by the name of a case
     * @param array<string, string> $pointers by the name of a case
     *
     * @return list<ErrorDescription>
     */
    private function errors(
        Notification $notification,
        array $parameters = [],
        array $pointers = [],
    ): array {
        $errors = [];

        foreach ($notification->wrongUses() as [$wrongUse, $arguments]) {
            $errors[] = new ErrorDescription(
                $wrongUse->code(),
                pointer: self::filled(
                    $pointers[$wrongUse->name] ?? null,
                    array_map(self::pointerToken(...), $arguments),
                ),
                parameter: self::filled(
                    $parameters[$wrongUse->name] ?? null,
                    $arguments,
                ),
                detail: $this->wrongUseReports->text(
                    $wrongUse,
                    ...$arguments,
                ),
            );
        }

        return $errors;
    }

    /**
     * the format of `vsprintf()` with the arguments in it, or null for none
     *
     * @param list<string> $arguments
     */
    private static function filled(?string $format, array $arguments): ?string
    {
        return $format === null ? null : vsprintf($format, $arguments);
    }

    /**
     * the text as a token of a JSON pointer writes it
     */
    private static function pointerToken(string $text): string
    {
        return substr(Pointer::root()->descend($text)->toString(), 1);
    }

    /**
     * @param list<ErrorDescription> $errors
     *
     * @throws JsonApiException where there is an error
     */
    private static function refuse(array $errors, int $status): void
    {
        if ($errors !== []) {
            // the errors go into a JSON response, not HTML
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw JsonApiException::ofStatus($status, $errors);
        }
    }
}
