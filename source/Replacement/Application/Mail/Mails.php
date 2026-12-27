<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\Mail;

use Polunich\Zminna\Replacement\Domain\TextKind;

/**
 * what WordPress knows of a mail that it is about to send
 *
 * @internal
 */
interface Mails
{
    /**
     * the kind of the message of a mail, by the type that its headers
     * and WordPress give it: a message of any other type than plain text
     * may hold HTML, as one of several parts that its code has joined
     *
     * @param mixed $headers those that `wp_mail()` got
     */
    public function messageKind(mixed $headers): TextKind;

    /**
     * replaces the texts of the mail that the mailer holds, each by its kind.
     * a mailer that is no `PHPMailer`,
     * as a plugin may put in place of that of WordPress, stays as it is
     *
     * @param \Closure(string, TextKind): string $replaced
     */
    public function replaceTexts(mixed $mailer, \Closure $replaced): void;
}
