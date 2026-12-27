<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Infrastructure;

use PHPMailer\PHPMailer\PHPMailer;
use Polunich\Zminna\Replacement\Application\Mail\Mails;
use Polunich\Zminna\Replacement\Domain\TextKind;

/**
 * reads the type of a message as `wp_mail()` determines it,
 * and replaces the texts in the object of PHPMailer
 * that `wp_mail()` sends a mail with
 *
 * @internal
 */
final readonly class WordPressMails implements Mails
{
    private const PLAIN_TEXT = 'text/plain';

    private const TYPE_HEADER = 'content-type';

    /**
     * the white space that may stand around the parts of a header
     */
    private const WHITE_SPACE = " \t\n\v\f\r";

    public function messageKind(mixed $headers): TextKind
    {
        /** This filter is documented in wp-includes/pluggable.php */
        return self::textKind(apply_filters(
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
            'wp_mail_content_type',
            self::contentType($headers) ?? self::PLAIN_TEXT,
        ));
    }

    public function replaceTexts(mixed $mailer, \Closure $replaced): void
    {
        if (!$mailer instanceof PHPMailer) {
            return;
        }

        $mailer->FromName = self::replacedText(
            $mailer->FromName,
            TextKind::PlainText,
            $replaced,
        );
        $mailer->Subject = self::replacedText(
            $mailer->Subject,
            TextKind::PlainText,
            $replaced,
        );
        $mailer->Body = self::replacedText(
            $mailer->Body,
            self::textKind($mailer->ContentType),
            $replaced,
        );
        $mailer->AltBody = self::replacedText(
            $mailer->AltBody,
            TextKind::PlainText,
            $replaced,
        );
    }

    /**
     * the text replaced, or what other code gave in place of a text,
     * such as null, as it is
     *
     * @template T
     *
     * @param T $text
     * @param \Closure(string, TextKind): string $replaced
     *
     * @return T|string
     */
    private static function replacedText(
        mixed $text,
        TextKind $textKind,
        \Closure $replaced,
    ): mixed {
        return is_string($text) || $text instanceof \Stringable
            ? $replaced((string) $text, $textKind)
            : $text;
    }

    /**
     * the type decides without its parameters, in any letter case
     */
    private static function textKind(mixed $contentType): TextKind
    {
        $type = is_string($contentType) ? explode(';', $contentType)[0] : '';

        return strtolower(trim($type)) === self::PLAIN_TEXT
            ? TextKind::PlainText
            : TextKind::Html;
    }

    /**
     * the type that the last header of the type gives, without its parameters,
     * or null when none does
     */
    private static function contentType(mixed $headers): ?string
    {
        $contentType = null;
        $lines = is_string($headers) ? explode("\n", $headers) : $headers;

        foreach (is_array($lines) ? $lines : [] as $line) {
            $contentType = (is_string($line) ? self::typeOf($line) : null)
                ?? $contentType;
        }

        return $contentType;
    }

    /**
     * the type that the line gives where it is a header of the type,
     * without its parameters, or null. no regular expression reads it:
     * a search that the engine gives up would make a plain message
     * of an HTML one
     */
    private static function typeOf(string $line): ?string
    {
        $header = ltrim($line, self::WHITE_SPACE);
        $nameLength = strlen(self::TYPE_HEADER);

        if (strncasecmp($header, self::TYPE_HEADER, $nameLength) !== 0) {
            return null;
        }

        $afterName = ltrim(substr($header, $nameLength), self::WHITE_SPACE);

        if (!str_starts_with($afterName, ':')) {
            return null;
        }

        $value = ltrim(substr($afterName, 1), self::WHITE_SPACE);
        $type = substr($value, 0, strcspn($value, ';'));

        return $type === '' ? null : trim($type);
    }
}
