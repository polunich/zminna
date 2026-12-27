<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Replacement\Application\Data;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Application\TranslationPlugin\Plugins;
use Polunich\Zminna\Locale\Application\TranslationPlugin\ShownValues;
use Polunich\Zminna\Replacement\Application\Data\DataTexts;
use Polunich\Zminna\Replacement\Application\Data\ReplacePlaceholders;
use Polunich\Zminna\Replacement\Application\Report\Notification;
use Polunich\Zminna\Replacement\Application\Report\WrongUse;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Source\Application\Registry\Registry;
use Polunich\Zminna\Tests\Extensions;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;
use Polunich\Zminna\Tests\Integration\Source\Application\InMemorySource;
use Polunich\Zminna\Tests\Unit\Replacement\Application\TagDisplay\ServedRequestStub;

/**
 * the texts of data that WordPress rendered inside a display filter
 * and that go somewhere together, as the rows of a file
 */
final class ReplacePlaceholdersTest extends WordPressTestCase
{
    private const VALUES = ['k' => '<b>Tom & Jerry</b>', 'n' => '5'];

    private InMemorySource $source;

    private ServedRequestStub $servedRequest;

    private Notification $notification;

    protected function setUp(): void
    {
        parent::setUp();

        $this->source = new InMemorySource(self::VALUES);
        add_action(
            'zminna_register',
            function (Registry $registry): void {
                $registry->registerSource($this->source);
            },
        );
        $this->servedRequest = new ServedRequestStub();
        $this->notification = new Notification();
    }

    /**
     * a string that a query selects takes the kind of the query,
     * and every other string the kind of the data
     */
    #[Test]
    public function replacesThePlaceholdersOfTheStringsByTheirKinds(): void
    {
        $placeholder = self::valuePlaceholder('k');
        $data = [
            'content' => $placeholder,
            'subject' => $placeholder,
            'url' => $placeholder,
        ];

        $replaced = $this->replace($data, TextKind::Html, [
            '$.subject' => TextKind::PlainText,
            '$.url' => TextKind::Verbatim,
        ]);

        self::assertSame(
            [
                'content' => '&lt;b&gt;Tom &amp; Jerry&lt;/b&gt;',
                'subject' => '<b>Tom & Jerry</b>',
                'url' => $placeholder,
            ],
            $replaced,
        );
        self::assertSame([], $this->notification->wrongUses());
    }

    /**
     * a tag that the text holds as written was no part of what
     * WordPress rendered: the author of the text may have typed it
     */
    #[Test]
    public function keepsTheTagsOfTheStringsAsWritten(): void
    {
        $text = 't ' . self::valuePlaceholder('n')
            . ' ' . InMemorySource::tag('k');

        $replaced = $this->replace(
            ['text' => $text, 'tag' => InMemorySource::tag('k')],
            TextKind::PlainText,
            [],
        );

        self::assertSame(
            [
                'text' => 't 5 ' . InMemorySource::tag('k'),
                'tag' => InMemorySource::tag('k'),
            ],
            $replaced,
        );
        self::assertSame([['n']], $this->source->lookups);
    }

    #[Test]
    public function readsEachSourceOnceForTheWholeData(): void
    {
        $replaced = $this->replace(
            [
                ['title' => self::valuePlaceholder('k')],
                ['title' => self::valuePlaceholder('n')],
            ],
            TextKind::PlainText,
            [],
        );

        self::assertSame(
            [['title' => '<b>Tom & Jerry</b>'], ['title' => '5']],
            $replaced,
        );
        self::assertSame([['k', 'n']], $this->source->lookups);
    }

    /**
     * the author sees the tags of a text in the admin, not its values
     */
    #[Test]
    public function givesTheTagsBackInARequestForTheAdmin(): void
    {
        $this->servedRequest->isForTheAdmin = true;

        $replaced = $this->replace(
            ['title' => 't ' . self::valuePlaceholder('n')],
            TextKind::PlainText,
            [],
        );

        self::assertSame(
            ['title' => 't ' . InMemorySource::tag('n')],
            $replaced,
        );
        self::assertSame([], $this->source->lookups);
    }

    #[Test]
    public function replacesNothingAndNotesAWrongUseOfTheKinds(): void
    {
        $placeholder = self::valuePlaceholder('n');
        $data = ['title' => $placeholder, 'note' => $placeholder];

        $replaced = $this->replace($data, TextKind::PlainText, [
            '$[?@.title]' => TextKind::Verbatim,
        ]);

        self::assertSame($data, $replaced);
        self::assertSame(
            [[WrongUse::UnsupportedQuery, ['$[?@.title]']]],
            $this->notification->wrongUses(),
        );
    }

    /**
     * the data with its placeholders replaced by its kind and the kinds,
     * its wrong uses noted in the notification of the test
     *
     * @param array<mixed> $textKinds
     */
    private function replace(
        mixed $data,
        TextKind $textKind,
        array $textKinds,
    ): mixed {
        $reader = self::reader();
        $replacer = self::replacer(
            $reader,
            null,
            new ShownValues(new Plugins([], Extensions::calls())),
            $this->servedRequest,
        );

        return (new ReplacePlaceholders(
            new DataTexts($replacer, $reader),
            $replacer,
            self::placeholders(),
        ))($data, $this->notification, $textKind, $textKinds);
    }
}
