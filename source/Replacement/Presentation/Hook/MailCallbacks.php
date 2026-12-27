<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Presentation\Hook;

use Polunich\Zminna\Replacement\Application\Mail\Mails;
use Polunich\Zminna\Replacement\Application\Mail\TextFinisher;
use Polunich\Zminna\Replacement\Application\Report\Notification;
use Polunich\Zminna\Replacement\Application\Report\WrongUseReports;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Shared\Presentation\Hook\GuardedCallback;

/**
 * has the texts of a mail finished on its way from `wp_mail()`
 * through the mailer (`TextFinisher`).
 * the headers stay as they are, but for the name of the sender:
 * a value in one could change who sends the mail or who gets it
 *
 * @internal
 */
final class MailCallbacks
{
    /**
     * the plain message of the last mail that waits for the mailer,
     * with its placeholders, by its finished text
     *
     * @var array<string, string>
     */
    private array $plainMessage = [];

    public function __construct(
        private readonly TextFinisher $textFinisher,
        private readonly Mails $mails,
        private readonly WrongUseReports $wrongUseReports,
    ) {}

    /**
     * a message in HTML has its values, which are escaped,
     * before the callbacks that log the mail;
     * a plain text has them after the last one, since a callback may render it.
     * the same holds for the callbacks that get the mailer:
     * one may put a plain message into HTML
     */
    public function addHooks(): void
    {
        GuardedCallback::add(
            'wp_mail',
            $this->withHtmlMessage(...),
            PHP_INT_MIN,
        );
        GuardedCallback::add(
            'wp_mail',
            $this->withEveryText(...),
            PHP_INT_MAX,
        );
        GuardedCallback::add(
            'phpmailer_init',
            $this->setMessageAside(...),
            PHP_INT_MIN,
        );
        GuardedCallback::add(
            'phpmailer_init',
            $this->finishMail(...),
            PHP_INT_MAX,
        );
    }

    /**
     * the mail with the values in its message where that is HTML
     *
     * @param mixed $mail the arguments of `wp_mail()`
     */
    private function withHtmlMessage(mixed $mail): mixed
    {
        if (!is_array($mail)) {
            return $mail;
        }

        $message = $this->unfinishedText($mail['message'] ?? null);

        if (
            $message !== null
            && $this->messageKind($mail) === TextKind::Html
        ) {
            $notification = new Notification();
            $mail['message'] = $this->textFinisher
                ->finished($message, TextKind::Html, $notification);
            $notification->reportThrough($this->wrongUseReports, __METHOD__);
        }

        return $mail;
    }

    /**
     * the mail with its subject and its message finished
     *
     * @param mixed $mail the arguments of `wp_mail()`
     */
    private function withEveryText(mixed $mail): mixed
    {
        if (!is_array($mail)) {
            return $mail;
        }

        $notification = new Notification();
        $subject = $this->unfinishedText($mail['subject'] ?? null);

        if ($subject !== null) {
            $mail['subject'] = $this->textFinisher
                ->finished($subject, TextKind::PlainText, $notification);
        }

        $this->plainMessage = [];
        $message = $this->unfinishedText($mail['message'] ?? null);

        if ($message !== null) {
            $textKind = $this->messageKind($mail);
            $finished = $this->textFinisher
                ->finished($message, $textKind, $notification);
            $mail['message'] = $finished;

            if ($textKind === TextKind::PlainText) {
                $this->plainMessage = [$finished => $message];
            }
        }

        $notification->reportThrough($this->wrongUseReports, __METHOD__);

        return $mail;
    }

    /**
     * gives the mailer the plain message with its placeholders again
     */
    private function setMessageAside(mixed $mailer): void
    {
        if ($this->plainMessage !== []) {
            $this->mails->replaceTexts(
                $mailer,
                fn(string $text): string
                    => $this->plainMessage[$text] ?? $text,
            );
        }
    }

    /**
     * finishes the mail that WordPress is about to send,
     * with what other code has put into it
     */
    private function finishMail(mixed $mailer): void
    {
        $notification = new Notification();
        $this->mails->replaceTexts(
            $mailer,
            fn(string $text, TextKind $textKind): string
                => $this->textFinisher
                    ->finished($text, $textKind, $notification),
        );
        $this->plainMessage = [];
        $notification->reportThrough($this->wrongUseReports, __METHOD__);
    }

    /**
     * the part of a mail as a text to finish, or null for any other part:
     * code gives numbers, null and objects in place of texts as well
     */
    private function unfinishedText(mixed $part): ?string
    {
        if (!is_string($part) && !$part instanceof \Stringable) {
            return null;
        }

        $text = (string) $part;

        return $this->textFinisher->appliesTo($text) ? $text : null;
    }

    /**
     * @param array<mixed> $mail the arguments of `wp_mail()`
     */
    private function messageKind(array $mail): TextKind
    {
        return $this->mails->messageKind($mail['headers'] ?? null);
    }
}
