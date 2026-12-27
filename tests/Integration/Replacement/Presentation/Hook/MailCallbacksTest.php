<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Replacement\Presentation\Hook;

use PHPMailer\PHPMailer\PHPMailer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Application\TranslationPlugin\Plugins;
use Polunich\Zminna\Locale\Application\TranslationPlugin\ShownValues;
use Polunich\Zminna\Replacement\Application\Mail\TextFinisher;
use Polunich\Zminna\Replacement\Application\Replacer\PlaceholderReplacer;
use Polunich\Zminna\Replacement\Application\Replacer\TagResolver;
use Polunich\Zminna\Replacement\Application\Replacer\WrittenCharacterReferences;
use Polunich\Zminna\Replacement\Application\Report\Notification;
use Polunich\Zminna\Replacement\Application\Report\WrongUse;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Replacement\Infrastructure\WordPressFailureReports;
use Polunich\Zminna\Replacement\Infrastructure\WordPressHtmlEscaper;
use Polunich\Zminna\Replacement\Infrastructure\WordPressMails;
use Polunich\Zminna\Replacement\Presentation\Hook\MailCallbacks;
use Polunich\Zminna\Shared\Infrastructure\WordPressSites;
use Polunich\Zminna\Source\Application\Registry\Registry;
use Polunich\Zminna\Tests\Extensions;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;
use Polunich\Zminna\Tests\Integration\Source\Application\InMemorySource;
use Polunich\Zminna\Tests\Unit\Replacement\Application\Report\WrongUseReportsSpy;

/**
 * the texts of the mails that WordPress sends,
 * which the text of a display filter brought its placeholders into
 */
final class MailCallbacksTest extends WordPressTestCase
{
    private PlaceholderReplacer $placeholderReplacer;

    private WrongUseReportsSpy $wrongUseReports;

    protected function setUp(): void
    {
        parent::setUp();

        add_action(
            'zminna_register',
            static function (Registry $registry): void {
                $registry->registerSource(new InMemorySource([
                    'k' => 'Tom & Jerry',
                    'shortcode' => '[gallery]',
                ]));
            },
        );
        $placeholders = self::placeholders();
        $writtenCharacterReferences = new WrittenCharacterReferences();
        $this->wrongUseReports = new WrongUseReportsSpy();
        $this->placeholderReplacer = new PlaceholderReplacer(
            $placeholders,
            self::textSinks(),
            new TagResolver(
                self::reader(),
                new WordPressSites(),
                self::replacementHooks(),
                new WordPressHtmlEscaper(),
                new ShownValues(new Plugins([], Extensions::calls())),
            ),
            new WordPressFailureReports(),
            $writtenCharacterReferences,
        );
        (new MailCallbacks(
            new TextFinisher(
                $this->placeholderReplacer,
                $placeholders,
                $writtenCharacterReferences,
            ),
            new WordPressMails(),
            $this->wrongUseReports,
        ))->addHooks();
        reset_phpmailer_instance();
    }

    #[Test]
    public function putsTheValuesIntoThePlainTextsOfAMail(): void
    {
        wp_mail(
            'a@example.org',
            's ' . self::valuePlaceholder('k'),
            'm ' . self::valuePlaceholder('k'),
        );

        self::assertSame(
            ['s Tom & Jerry', 'm Tom & Jerry'],
            self::sent(),
        );
    }

    /**
     * a mail in HTML and a plain one, with the methods that finish each
     *
     * @return iterable<string, array{string, list<string>}>
     */
    public static function earlyMails(): iterable
    {
        yield 'in HTML' => [
            'Content-Type: text/html',
            ['withHtmlMessage', 'withEveryText'],
        ];
        yield 'as plain text' => ['', ['withEveryText', 'finishMail']];
    }

    /**
     * @param list<string> $methods
     */
    #[Test]
    #[DataProvider('earlyMails')]
    public function givesTheTagsBackInAMailSentBeforeInit(
        string $headers,
        array $methods,
    ): void {
        self::rewindBeforeInit();

        wp_mail(
            'a@example.org',
            's ' . self::valuePlaceholder('k'),
            'm ' . self::valuePlaceholder('k'),
            $headers,
        );

        self::assertSame(
            ['s ' . InMemorySource::tag('k'), 'm ' . InMemorySource::tag('k')],
            self::sent(),
        );
        self::assertSame(
            array_map(
                static fn(string $method): array => [
                    MailCallbacks::class . '::' . $method,
                    WrongUse::EarlyRead,
                    [],
                ],
                $methods,
            ),
            $this->wrongUseReports->wrongUses,
        );
    }

    /**
     * no reader sees the address of a link, which gets no value
     */
    #[Test]
    public function encodesTheValuesOfAMessageOfHtml(): void
    {
        wp_mail(
            'a@example.org',
            's ' . self::valuePlaceholder('k'),
            '<a href="/' . self::valuePlaceholder('k') . '">'
                . self::valuePlaceholder('k') . '</a>',
            'Content-Type: text/html',
        );

        self::assertSame(
            ['s Tom & Jerry', '<a href="/">Tom &amp; Jerry</a>'],
            self::sent(),
        );
    }

    /**
     * the values of a message in HTML are escaped,
     * so a callback that logs the mail may read it as it is sent
     */
    #[Test]
    public function showsTheValuesOfAMessageOfHtmlToTheCallbacksOfTheMail(): void
    {
        $seen = self::messageSeenByACallbackOfTheMail();

        wp_mail(
            'a@example.org',
            's',
            '<p>' . self::valuePlaceholder('k') . '</p>',
            'Content-Type: text/html',
        );

        self::assertSame(['<p>Tom &amp; Jerry</p>'], $seen->getArrayCopy());
    }

    /**
     * a callback may render the plain message, as into a template of HTML,
     * where a value would run as a shortcode
     */
    #[Test]
    public function showsNoValueOfAPlainMessageToTheCallbacksOfTheMail(): void
    {
        $seen = self::messageSeenByACallbackOfTheMail();

        wp_mail(
            'a@example.org',
            's',
            'm ' . self::valuePlaceholder('shortcode'),
        );

        self::assertSame(
            ['m ' . self::valuePlaceholder('shortcode')],
            $seen->getArrayCopy(),
        );
        self::assertSame(['s', 'm [gallery]'], self::sent());
    }

    /**
     * a callback of the mail may render a text into the message
     */
    #[Test]
    public function showsTheValuesOfHtmlToTheCallbacksOfTheMailer(): void
    {
        add_filter(
            'wp_mail',
            static function (array $mail): array {
                $mail['message'] = '<p>' . self::valuePlaceholder('k') . '</p>';

                return $mail;
            },
        );
        $seen = null;
        add_action(
            'phpmailer_init',
            static function (PHPMailer $mailer) use (&$seen): void {
                $seen = $mailer->Body;
            },
        );

        wp_mail('a@example.org', 's', 'm', 'Content-Type: text/html');

        self::assertSame('<p>Tom &amp; Jerry</p>', $seen);
    }

    /**
     * a plugin that sends the mails of the site through a service
     * takes the texts from the filter `pre_wp_mail`,
     * and its mail never comes to the mailer
     *
     * @param array{string, string, string} $mail the subject, the message
     *        and the headers
     * @param array{string, string} $sent the subject and the message
     */
    #[Test]
    #[DataProvider('mailsThatOtherCodeSends')]
    public function finishesTheTextsForCodeThatSendsTheMailItself(
        array $mail,
        array $sent,
    ): void {
        add_filter(
            'wp_mail',
            static function (array $mail): array {
                $message = $mail['message'] ?? '';
                self::assertIsString($message);
                $mail['message'] = strtr($message, [
                    'rendered' => self::valuePlaceholder('k'),
                ]);

                return $mail;
            },
        );
        self::addCallbackThatRemovesItself('wp_mail', PHP_INT_MAX - 1);
        $this->renderedShortcode();
        $given = null;
        add_filter(
            'pre_wp_mail',
            static function (mixed $isSent, array $mail) use (&$given): bool {
                $given = [$mail['subject'] ?? null, $mail['message'] ?? null];

                return true;
            },
            10,
            2,
        );

        wp_mail('a@example.org', ...$mail);

        self::assertSame($sent, $given);
    }

    /**
     * a callback of the mail may give an object in place of a text,
     * which the mailer turns into its text
     */
    #[Test]
    public function finishesTheTextOfAnObjectForCodeThatSendsTheMailItself(
    ): void {
        $subject = new class (self::valuePlaceholder('k')) implements \Stringable {
            public function __construct(private readonly string $text) {}

            public function __toString(): string
            {
                return $this->text;
            }
        };
        add_filter(
            'wp_mail',
            static fn(array $mail): array => ['subject' => $subject] + $mail,
        );
        $given = null;
        add_filter(
            'pre_wp_mail',
            static function (mixed $isSent, array $mail) use (&$given): bool {
                $given = $mail['subject'] ?? null;

                return true;
            },
            10,
            2,
        );

        wp_mail('a@example.org', 's', 'm');

        self::assertSame('Tom & Jerry', $given);
    }

    /**
     * the subject, the message and the headers of a mail,
     * where a callback renders a text in place of `rendered`,
     * then the subject and the message as they are sent
     *
     * @return iterable<string, array{
     *     array{string, string, string},
     *     array{string, string},
     * }>
     */
    public static function mailsThatOtherCodeSends(): iterable
    {
        yield 'a plain message' => [
            ['s &#x5B;gallery&#x5D;', 'm rendered', ''],
            ['s [gallery]', 'm Tom & Jerry'],
        ];
        yield 'a message of HTML' => [
            ['s', '<p>rendered</p>', 'Content-Type: text/html'],
            ['s', '<p>Tom &amp; Jerry</p>'],
        ];
    }

    /**
     * a callback of `wp_mail_content_type` may remove itself at its first call,
     * so that a type asked for earlier would be lost to `wp_mail()`.
     * `wp_staticize_emoji_for_email()` asks for the type as well
     */
    #[Test]
    public function asksForNoTypeOfAMailWithNothingToFinish(): void
    {
        remove_filter('wp_mail', 'wp_staticize_emoji_for_email');
        $callCount = 0;
        add_filter(
            'wp_mail_content_type',
            static function (string $type) use (&$callCount): string {
                ++$callCount;

                return $type;
            },
        );

        wp_mail('a@example.org', 's', 'm');

        self::assertSame(['s', 'm'], self::sent());
        self::assertSame(1, $callCount);
    }

    #[Test]
    public function finishesTheMailAfterACallbackThatRemovedItself(): void
    {
        self::addCallbackThatRemovesItself('phpmailer_init', PHP_INT_MAX - 1);

        wp_mail('a@example.org', 's', 'm ' . self::valuePlaceholder('k'));

        self::assertSame(['s', 'm Tom & Jerry'], self::sent());
    }

    #[Test]
    public function encodesTheValuesOfAPlainMessageThatACallbackPutsIntoHtml(
    ): void {
        add_action(
            'phpmailer_init',
            static function (PHPMailer $mailer): void {
                $mailer->isHTML();
                $mailer->Body = "<p>{$mailer->Body}</p>";
            },
        );

        wp_mail('a@example.org', 's', 'm ' . self::valuePlaceholder('k'));

        self::assertSame(['s', '<p>m Tom &amp; Jerry</p>'], self::sent());
    }

    #[Test]
    public function finishesTheTextsThatACallbackGivesTheMailer(): void
    {
        add_action(
            'phpmailer_init',
            static function (PHPMailer $mailer): void {
                $mailer->Subject = 's ' . self::valuePlaceholder('k');
                $mailer->FromName = 'n ' . self::valuePlaceholder('k');
                $mailer->Body .= ' and ' . self::valuePlaceholder('k');
            },
        );

        wp_mail('a@example.org', 's', 'm');

        self::assertSame(
            ['s Tom & Jerry', 'm and Tom & Jerry'],
            self::sent(),
        );
        self::assertStringContainsString(
            'From: n Tom & Jerry <',
            self::sentHeader(),
        );
    }

    #[Test]
    public function keepsTheHeadersOfAMail(): void
    {
        wp_mail(
            'a@example.org',
            's',
            'm',
            'Reply-To: ' . self::valuePlaceholder('k') . '@example.org',
        );

        self::assertStringContainsString(
            'Reply-To: ' . self::valuePlaceholder('k') . '@example.org',
            self::sentHeader(),
        );
    }

    /**
     * code makes a plain text of the HTML of a title,
     * in which a value holds a bracket as a reference
     */
    #[Test]
    public function decodesTheReferencesOfAPlainText(): void
    {
        $title = $this->renderedShortcode();

        wp_mail('a@example.org', "s {$title}", "m {$title} &lt;b&gt;");
        wp_mail(
            'a@example.org',
            "s {$title}",
            "<p>{$title}</p>",
            'Content-Type: text/html',
        );

        self::assertSame(
            ['s [gallery]', 'm [gallery] &lt;b&gt;'],
            self::sent(),
        );
        self::assertSame(['s [gallery]', "<p>{$title}</p>"], self::sent(1));
    }

    /**
     * a mail about HTML holds the references that its author wrote
     */
    #[Test]
    public function keepsAReferenceThatTheAuthorWrote(): void
    {
        $this->placeholderReplacer->replaceWithValues(
            self::valuePlaceholder('k'),
            TextKind::Html,
            new Notification(),
        );

        wp_mail('a@example.org', 's &#x5B;', 'write &#x5B; for a bracket.');

        self::assertSame(
            ['s &#x5B;', 'write &#x5B; for a bracket.'],
            self::sent(),
        );
    }

    /**
     * a mail that a plugin sends itself never comes to the mailer,
     * and the next mail may hold the same text
     */
    #[Test]
    public function forgetsThePlainMessageOfAMailThatWasNotSent(): void
    {
        add_filter(
            'pre_wp_mail',
            static fn(mixed $sent, array $mail): ?bool
                => $mail['subject'] === 'first' ? true : null,
            10,
            2,
        );
        wp_mail('a@example.org', 'first', 'm ' . self::valuePlaceholder('k'));

        wp_mail(
            'a@example.org',
            'second',
            'm Tom & Jerry',
            'Content-Type: text/html',
        );

        self::assertSame(['second', 'm Tom & Jerry'], self::sent());
    }

    /**
     * the HTML of a value that holds brackets, each as a reference.
     * the plain texts of later mails have the references decoded
     */
    private function renderedShortcode(): string
    {
        $html = $this->placeholderReplacer->replaceWithValues(
            self::valuePlaceholder('shortcode'),
            TextKind::Html,
            new Notification(),
        );
        self::assertSame('&#x5B;gallery&#x5D;', $html);

        return $html;
    }

    /**
     * adds a callback to `wp_mail`, as other code does,
     * and gives the messages that the callback gets
     *
     * @return \ArrayObject<int, mixed>
     */
    private static function messageSeenByACallbackOfTheMail(): \ArrayObject
    {
        /** @var \ArrayObject<int, mixed> $seen */
        $seen = new \ArrayObject();
        add_filter(
            'wp_mail',
            static function (array $mail) use ($seen): array {
                $seen->append($mail['message'] ?? null);

                return $mail;
            },
        );

        return $seen;
    }

    /**
     * the subject and the body of the mail of the index
     * as the mailer sent them, the body without its last line break
     *
     * @return array{mixed, mixed}
     */
    private static function sent(int $index = 0): array
    {
        $mailer = tests_retrieve_phpmailer_instance();
        self::assertInstanceOf(\MockPHPMailer::class, $mailer);
        $mail = $mailer->get_sent($index);
        self::assertIsObject($mail);
        $body = $mail->body ?? null;

        return [
            $mail->subject ?? null,
            is_string($body) ? rtrim($body, "\r\n") : $body,
        ];
    }

    /**
     * the headers of the first mail as the mailer sent them
     */
    private static function sentHeader(): string
    {
        $mailer = tests_retrieve_phpmailer_instance();
        self::assertInstanceOf(\MockPHPMailer::class, $mailer);
        $mail = $mailer->get_sent();
        self::assertIsObject($mail);
        $header = $mail->header ?? null;
        self::assertIsString($header);

        return $header;
    }
}
