<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Replacement\Infrastructure;

use PHPMailer\PHPMailer\PHPMailer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Replacement\Infrastructure\WordPressMails;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

final class WordPressMailsTest extends WordPressTestCase
{
    /**
     * the headers that `wp_mail()` gets and the kind of its message
     *
     * @return iterable<string, array{mixed, TextKind}>
     */
    public static function headers(): iterable
    {
        yield 'no headers' => [null, TextKind::PlainText];
        yield 'no header of the type' => [
            ['From: a@example.org'],
            TextKind::PlainText,
        ];
        yield 'plain text with a parameter' => [
            'Content-Type: text/plain; charset=UTF-8',
            TextKind::PlainText,
        ];
        yield 'plain text with a space before its parameter' => [
            'Content-Type: text/plain ; charset=UTF-8',
            TextKind::PlainText,
        ];
        yield 'HTML in a string of headers' => [
            "From: a@example.org\nContent-Type: text/html",
            TextKind::Html,
        ];
        yield 'HTML in a list of headers' => [
            ['From: a@example.org', 'content-type: TEXT/HTML; charset=UTF-8'],
            TextKind::Html,
        ];
        yield 'several parts' => [
            'Content-Type: multipart/alternative; boundary=b',
            TextKind::Html,
        ];
        yield 'the last header of the type' => [
            ['Content-Type: text/html', 'Content-Type: text/plain'],
            TextKind::PlainText,
        ];
        yield 'white space around the name of the header' => [
            " \tContent-Type \t: \ttext/html",
            TextKind::Html,
        ];
        yield 'another header whose name starts as that of the type' => [
            'Content-Type-Options: text/html',
            TextKind::PlainText,
        ];
        yield 'a line without a colon' => [
            'Content-Type text/html',
            TextKind::PlainText,
        ];
        yield 'a header of the type that gives no type' => [
            'Content-Type: ; charset=UTF-8',
            TextKind::PlainText,
        ];
        yield 'a header of the type that is empty' => [
            "Content-Type: \t",
            TextKind::PlainText,
        ];
    }

    #[Test]
    #[DataProvider('headers')]
    public function tellsTheKindOfAMessageByTheTypeOfItsHeaders(
        mixed $headers,
        TextKind $textKind,
    ): void {
        self::assertSame(
            $textKind,
            (new WordPressMails())->messageKind($headers),
        );
    }

    /**
     * a site sends every mail as HTML through the filter of WordPress,
     * which gets the type of the headers
     */
    #[Test]
    public function letsTheFilterOfWordPressDecideTheTypeOfAMessage(): void
    {
        $given = [];
        add_filter(
            'wp_mail_content_type',
            static function (string $type) use (&$given): string {
                $given[] = $type;

                return 'text/html';
            },
        );
        $mails = new WordPressMails();

        $kinds = [
            $mails->messageKind(null),
            $mails->messageKind('Content-Type: text/calendar ; method=a'),
        ];

        self::assertSame([TextKind::Html, TextKind::Html], $kinds);
        self::assertSame(['text/plain', 'text/calendar'], $given);
    }

    #[Test]
    public function takesAMessageWhoseTypeIsNoStringForHtml(): void
    {
        add_filter('wp_mail_content_type', '__return_null');

        self::assertSame(
            TextKind::Html,
            (new WordPressMails())->messageKind(null),
        );
    }

    /**
     * the type of the mail and the kind of its body
     *
     * @return iterable<string, array{string, TextKind}>
     */
    public static function contentTypes(): iterable
    {
        yield 'HTML' => ['text/html', TextKind::Html];
        yield 'plain text' => ['text/plain', TextKind::PlainText];
        yield 'plain text in capitals with a parameter' => [
            'TEXT/PLAIN; charset=UTF-8',
            TextKind::PlainText,
        ];
        yield 'plain text with spaces around it' => [
            ' text/plain ; charset=UTF-8',
            TextKind::PlainText,
        ];
    }

    /**
     * the addresses stay: a value in one could change
     * who sends the mail or who gets it
     */
    #[Test]
    #[DataProvider('contentTypes')]
    public function replacesEachTextOfTheMailerByItsKind(
        string $contentType,
        TextKind $bodyKind,
    ): void {
        $mailer = new PHPMailer();
        $mailer->From = 'from@example.org';
        $mailer->Sender = 'sender@example.org';
        $mailer->FromName = 'n';
        $mailer->Subject = 's';
        $mailer->Body = 'b';
        $mailer->AltBody = 'a';
        $mailer->ContentType = $contentType;

        (new WordPressMails())->replaceTexts(
            $mailer,
            static fn(string $text, TextKind $textKind): string
                => "{$text} as {$textKind->value}",
        );

        self::assertSame(
            [
                'from@example.org',
                'sender@example.org',
                'n as plain_text',
                's as plain_text',
                "b as {$bodyKind->value}",
                'a as plain_text',
            ],
            [
                $mailer->From,
                $mailer->Sender,
                $mailer->FromName,
                $mailer->Subject,
                $mailer->Body,
                $mailer->AltBody,
            ],
        );
    }

    #[Test]
    public function replacesAnObjectThatIsAText(): void
    {
        $mailer = new PHPMailer();
        // @phpstan-ignore assign.propertyType (other code gives no string)
        $mailer->Subject = new class implements \Stringable {
            public function __toString(): string
            {
                return 's';
            }
        };

        (new WordPressMails())->replaceTexts(
            $mailer,
            static fn(string $text): string => "{$text}!",
        );

        self::assertSame('s!', $mailer->Subject);
    }

    #[Test]
    public function keepsWhatOtherCodeGaveTheMailerInPlaceOfAText(): void
    {
        $mailer = new PHPMailer();
        // @phpstan-ignore assign.propertyType (other code gives no string)
        $mailer->Subject = null;

        (new WordPressMails())->replaceTexts(
            $mailer,
            static fn(string $text): string => "{$text}!",
        );

        self::assertNull($mailer->Subject);
    }

    /**
     * a plugin may put a mailer of its own in place of that of WordPress
     */
    #[Test]
    public function keepsAMailerOfAnotherClass(): void
    {
        $mailer = new \stdClass();
        $mailer->Body = 'b';

        (new WordPressMails())->replaceTexts(
            $mailer,
            static fn(string $text): string => "{$text}!",
        );

        self::assertSame('b', $mailer->Body);
    }
}
