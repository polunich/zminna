<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Replacement\Application\Replacer;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Application\TranslationPlugin\Plugins;
use Polunich\Zminna\Locale\Application\TranslationPlugin\ShownValues;
use Polunich\Zminna\Placeholder\Application\Placeholders;
use Polunich\Zminna\Replacement\Application\HookCall\FilterCallback;
use Polunich\Zminna\Replacement\Application\Replacer\Replacer;
use Polunich\Zminna\Replacement\Application\Report\Notification;
use Polunich\Zminna\Replacement\Application\Report\WrongUse;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Source\Application\Registry\Registry;
use Polunich\Zminna\Source\Domain\Lookup\Reason;
use Polunich\Zminna\Tag\Domain\Scanner\Scanner;
use Polunich\Zminna\Tests\Extensions;
use Polunich\Zminna\Tests\Integration\ActionSpy;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;
use Polunich\Zminna\Tests\Integration\Source\Application\InMemorySource;
use Polunich\Zminna\Tests\Unit\Locale\Application\TranslationPlugin\TranslationPluginSpy;
use Polunich\Zminna\Tests\Unit\Placeholder\Application\SigningKeyStub;
use Polunich\Zminna\Tests\Unit\Replacement\Application\TagDisplay\ServedRequestStub;
use Polunich\Zminna\Tests\Unit\Shared\Application\RuntimeCacheStub;

/**
 * the texts that a replacer sets aside in a call of a filter,
 * and those that it replaces at once
 */
final class ReplacerTest extends WordPressTestCase
{
    /**
     * a shortcode that gives a text that code kept with its placeholder
     */
    private const KEPT_SHORTCODE = 'zminna_test_kept';

    /**
     * a shortcode that a test adds with a callback of its own
     */
    private const OUTER_SHORTCODE = 'zminna_test_outer';

    protected function tearDown(): void
    {
        remove_shortcode(self::KEPT_SHORTCODE);
        remove_shortcode(self::OUTER_SHORTCODE);

        parent::tearDown();
    }

    #[Test]
    public function hidesAValueFromTheCallbacksOfTheCall(): void
    {
        self::register(['k' => 'v']);
        self::addDisplayFilter(self::replacer(self::reader()), 'test_call');
        $seen = null;
        add_filter(
            'test_call',
            static function (string $text) use (&$seen): string {
                $seen = $text;

                return $text;
            },
        );

        $shown = apply_filters(
            'test_call',
            't ' . InMemorySource::tag('k') . '.',
        );

        self::assertSame('t v.', $shown);
        self::assertIsString($seen);
        self::assertMatchesRegularExpression(
            '/\At ZmInNa[0-9A-Za-z]+Z\.\z/',
            $seen,
        );
    }

    /**
     * a call of a filter may run inside another,
     * as the block `core/post-content` applies `the_content`
     * inside the `the_content` that renders the block:
     * the callbacks of the outer call see no value of the inner one
     */
    #[Test]
    public function leavesThePlaceholdersOfACallToTheCallAroundIt(): void
    {
        self::register(['a' => 'one', 'c' => 'two']);
        $replacer = self::replacer(self::reader());
        self::addDisplayFilter($replacer, 'test_inner');
        self::addDisplayFilter($replacer, 'test_outer');
        $inner = null;
        add_filter(
            'test_outer',
            static function (string $outer) use (&$inner): string {
                $inner = apply_filters('test_inner', InMemorySource::tag('c'));
                self::assertIsString($inner);

                return $outer . ' ' . $inner;
            },
        );

        $shown = apply_filters('test_outer', InMemorySource::tag('a'));

        self::assertSame('one two', $shown);
        self::assertIsString($inner);
        self::assertStringStartsWith('ZmInNa', $inner);
    }

    /**
     * a text of HTML that an extension replaces inside a call of a filter
     * goes into the text of the call,
     * so the callbacks that follow see no value of it either
     */
    #[Test]
    public function leavesTheValuesOfAnExtensionTextToTheCall(): void
    {
        self::register(['k' => 'v']);
        $replacer = self::replacer(self::reader());
        self::addDisplayFilter($replacer, 'test_call');
        $extensionText = null;
        add_filter(
            'test_call',
            static function (string $text) use (
                $replacer,
                &$extensionText,
            ): string {
                $extensionText = $replacer->replace(
                    InMemorySource::tag('k'),
                    TextKind::Html,
                    new Notification(),
                );

                return $text . $extensionText;
            },
        );

        $shown = apply_filters('test_call', 't ');

        self::assertSame('t v', $shown);
        self::assertIsString($extensionText);
        self::assertStringStartsWith('ZmInNa', $extensionText);
    }

    /**
     * the end of a call reads a placeholder also where the text before it
     * ends as a placeholder starts
     */
    #[Test]
    public function showsAValueThatFollowsThePrefixOfAPlaceholder(): void
    {
        self::register(['k' => 'v']);
        self::addDisplayFilter(self::replacer(self::reader()), 'test_call');
        $shown = null;

        $errors = self::triggeredErrors(
            static function () use (&$shown): void {
                $shown = apply_filters(
                    'test_call',
                    'ZmInNa' . InMemorySource::tag('k'),
                );
            },
        );

        self::assertSame('v', $shown);
        self::assertSame([E_USER_WARNING], array_column($errors, 'level'));
    }

    #[Test]
    public function showsTheValuesOfAPlainTextAsTheyAre(): void
    {
        self::register(['k' => '<b>Tom & Jerry</b>']);

        self::assertSame(
            't <b>Tom & Jerry</b>.',
            self::replacer(self::reader())->replace(
                't ' . InMemorySource::tag('k') . '.',
                TextKind::PlainText,
                new Notification(),
            ),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function valuesThatJsonReadsOtherwise(): iterable
    {
        yield 'markup as escapes of JSON' => [
            '\u003cimg src=x onerror=alert(1)\u003e',
        ];
        yield 'the end of a string as an escape' => ['a\u0022,\u0022b'];
        yield 'a backslash at the end' => ['C:\temp\\'];
        yield 'two lines' => ["One\r\nTwo\tthree"];
        yield 'quotes and markup' => ['"<b>Tom & Jerry</b>" -->'];
        yield 'two hyphens' => ['a -- b'];
        yield 'letters outside ASCII' => ["Zo\u{EB} \u{1F415}"];
    }

    /**
     * a block reads the value from the JSON of its delimiter escaped for HTML,
     * as the HTML between its delimiters holds it
     */
    #[Test]
    #[DataProvider('valuesThatJsonReadsOtherwise')]
    public function encodesAValueForTheDelimiterOfABlock(string $value): void
    {
        self::register(['k' => $value]);
        $tag = InMemorySource::tag('k');

        $text = self::replacer(self::reader())->replace(
            '<!-- wp:acme/pet {"name":"' . $tag . '","age":3} --><b>' . $tag
                . '</b><!-- /wp:acme/pet -->',
            TextKind::Html,
            new Notification(),
        );

        $block = parse_blocks($text)[0] ?? null;
        self::assertIsArray($block);
        self::assertSame(
            ['name' => esc_html($value), 'age' => 3],
            $block['attrs'] ?? null,
        );
        self::assertSame(
            '<b>' . esc_html($value) . '</b>',
            $block['innerHTML'] ?? null,
        );
    }

    /**
     * any other comment holds text, as an element does
     */
    #[Test]
    public function encodesAValueOfAnotherCommentForHtml(): void
    {
        self::register(['k' => 'C:\temp "a" -->']);

        self::assertSame(
            '<!-- C:\temp &quot;a&quot; --&gt; -->',
            self::replacer(self::reader())->replace(
                '<!-- ' . InMemorySource::tag('k') . ' -->',
                TextKind::Html,
                new Notification(),
            ),
        );
    }

    /**
     * a value that a plain text shows may end up in the HTML of the response,
     * so it is recorded as it is and escaped, as a value of HTML is;
     * a tag without a value records nothing
     */
    #[Test]
    #[DataProvider('kinds')]
    public function recordsEachValueShownInBothForms(TextKind $textKind): void
    {
        self::register(['k' => 'Tom & Jerry']);
        $shownValues = new ShownValues(
            new Plugins([new TranslationPluginSpy()], Extensions::calls()),
        );

        self::replacer(self::reader(), shownValues: $shownValues)->replace(
            't ' . InMemorySource::tag('k') . ' '
                . InMemorySource::tag('missing') . '.',
            $textKind,
            new Notification(),
        );

        self::assertSame(
            ['Tom & Jerry', 'Tom &amp; Jerry'],
            $shownValues->texts(),
        );
    }

    /**
     * @return iterable<string, array{TextKind}>
     */
    public static function kinds(): iterable
    {
        yield 'HTML' => [TextKind::Html];
        yield 'plain text' => [TextKind::PlainText];
    }

    /**
     * a plain text has no text sinks of HTML:
     * a tag in what would be an address shows its value
     */
    #[Test]
    public function replacesEveryTagOfAPlainText(): void
    {
        self::register(['k' => 'v']);

        self::assertSame(
            '<a href="v">v</a>',
            self::replacer(self::reader())->replace(
                '<a href="' . InMemorySource::tag('k') . '">'
                    . InMemorySource::tag('k') . '</a>',
                TextKind::PlainText,
                new Notification(),
            ),
        );
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function fallbacksOfAPlainText(): iterable
    {
        yield 'value that hides the fallback' => [['k' => 'v'], 't v.'];
        yield 'fallback that shows' => [[], 't f "quoted".'];
    }

    /**
     * @param array<string, string> $values
     */
    #[Test]
    #[DataProvider('fallbacksOfAPlainText')]
    public function decidesTheFallbacksOfAPlainText(
        array $values,
        string $replaced,
    ): void {
        self::register($values);

        self::assertSame(
            $replaced,
            self::replacer(self::reader())->replace(
                't ' . InMemorySource::withFallback('k', 'f "quoted"') . '.',
                TextKind::PlainText,
                new Notification(),
            ),
        );
    }

    #[Test]
    public function announcesTheTagsOfAPlainTextWithoutAValue(): void
    {
        self::register([]);
        $unresolved = new ActionSpy();
        add_action('zminna_tag_unresolved', $unresolved->record(...), 10, 2);

        $replaced = self::replacer(self::reader())->replace(
            InMemorySource::tag('a') . InMemorySource::withFallback('b', 'f'),
            TextKind::PlainText,
            new Notification(),
        );

        self::assertSame('f', $replaced);
        self::assertEqualsCanonicalizing(
            [
                [InMemorySource::tag('a'), Reason::ValueNotFound],
                [InMemorySource::openingTag('b'), Reason::ValueNotFound],
            ],
            $unresolved->calls,
        );
    }

    /**
     * a plain text that code replaces inside a call of a filter
     * shows its values at once, since it goes wherever that code sends it
     */
    #[Test]
    public function replacesAPlainTextAtOnceInsideACall(): void
    {
        self::register(['k' => 'v']);
        $replacer = self::replacer(self::reader());
        self::addDisplayFilter($replacer, 'test_call');
        $replaced = null;
        add_filter(
            'test_call',
            static function (string $text) use ($replacer, &$replaced): string {
                $replaced = $replacer->replace(
                    InMemorySource::tag('k'),
                    TextKind::PlainText,
                    new Notification(),
                );

                return $text;
            },
        );

        apply_filters('test_call', InMemorySource::tag('k'));

        self::assertSame('v', $replaced);
    }

    #[Test]
    public function keepsTheTagsOfAVerbatimText(): void
    {
        self::register(['k' => 'v']);
        $text = 't ' . InMemorySource::tag('k');

        self::assertSame(
            $text,
            self::replacer(self::reader())
                ->replace($text, TextKind::Verbatim, new Notification()),
        );
    }

    #[Test]
    public function keepsTheTagsOfAPlainTextInARequestThatKeepsThem(): void
    {
        $source = self::register(['k' => 'v']);
        add_filter('zminna_keeps_tags', '__return_true');
        $text = 't ' . InMemorySource::tag('k')
            . InMemorySource::withFallback('k', 'f');

        self::assertSame(
            $text,
            self::replacer(self::reader())
                ->replace($text, TextKind::PlainText, new Notification()),
        );
        self::assertSame([], $source->lookups);
    }

    /**
     * a plugin file runs before WordPress has the key of the placeholders,
     * and code may keep the text for a later request,
     * which puts the values into it
     */
    #[Test]
    #[DataProvider('kinds')]
    public function keepsTheTextUntilPlaceholdersAreAvailable(
        TextKind $textKind,
    ): void {
        $source = self::register(['k' => 'v']);
        self::rewindBeforeInit();
        $replacer = self::replacer(
            self::reader(),
            placeholders: new Placeholders(
                new SigningKeyStub(isAvailable: false),
                new RuntimeCacheStub(),
            ),
        );
        $tags = 't ' . InMemorySource::tag('k')
            . InMemorySource::withFallback('k', 'f');
        $kept = 't ' . self::valuePlaceholder('k');
        $ofTags = new Notification();
        $ofKept = new Notification();

        $replaced = [
            $replacer->replace($tags, $textKind, $ofTags),
            $replacer->replacePlaceholders($kept, $textKind, $ofKept),
        ];

        self::assertSame([$tags, $kept], $replaced);
        self::assertSame([[WrongUse::EarlyRead, []]], $ofTags->wrongUses());
        self::assertSame([[WrongUse::EarlyRead, []]], $ofKept->wrongUses());
        self::assertSame([], $source->lookups);
    }

    /**
     * no value is asked for where none would show: in a text without a tag,
     * for a tag in an address, and in a request for the admin
     */
    #[Test]
    public function reportsNoTextWithoutATagUntilPlaceholdersAreAvailable(
    ): void {
        self::rewindBeforeInit();
        $servedRequest = new ServedRequestStub();
        $replacer = self::replacer(
            self::reader(),
            servedRequest: $servedRequest,
            placeholders: new Placeholders(
                new SigningKeyStub(isAvailable: false),
                new RuntimeCacheStub(),
            ),
        );
        $tagInAnAddress = '<a href="' . InMemorySource::tag('k') . '">t</a>';
        $notification = new Notification();

        $replacer->replace('t', TextKind::Html, $notification);
        $replacer->replace($tagInAnAddress, TextKind::Html, $notification);
        $replacer->replacePlaceholders('t', TextKind::Html, $notification);
        $servedRequest->isForTheAdmin = true;
        $replacer->replace(
            InMemorySource::tag('k'),
            TextKind::Html,
            $notification,
        );

        self::assertSame([], $notification->wrongUses());
    }

    /**
     * other code may take the first callback of a filter away,
     * so that nothing opens the call: nothing would finish its text
     */
    #[Test]
    public function keepsTheTagsOfACallThatNothingOpened(): void
    {
        $source = self::register(['k' => 'v']);
        $replacer = self::replacer(self::reader());
        add_filter('test_call', new FilterCallback(
            'test_call',
            TextKind::Html,
            static fn(FilterCallback $callback, mixed $text): string
                => $replacer->setAside($callback, self::string($text)),
        ));

        self::assertSame(
            InMemorySource::tag('k'),
            apply_filters('test_call', InMemorySource::tag('k')),
        );
        self::assertSame([], $source->lookups);
    }

    /**
     * in the tag of an element nothing tells what is around the text
     */
    #[Test]
    public function showsNoValueInATextThatGoesIntoTheTagOfAnElement(): void
    {
        self::register(['k' => 'v']);
        self::finishShortcodes(self::replacer(self::reader()));

        self::assertSame(
            '<a title="t ">t v</a>',
            do_shortcode(
                '<a title="[' . self::KEPT_SHORTCODE . ']">['
                    . self::KEPT_SHORTCODE . ']</a>',
            ),
        );
    }

    /**
     * the text of the call answers for what a shortcode renders inside it
     */
    #[Test]
    public function leavesTheTextOfAShortcodeToTheCallAroundIt(): void
    {
        self::register(['k' => 'v']);
        $replacer = self::replacer(self::reader());
        self::finishShortcodes($replacer);
        self::addDisplayFilter($replacer, 'test_call');
        $rendered = null;
        add_filter(
            'test_call',
            static function (string $text) use (&$rendered): string {
                $rendered = do_shortcode($text);

                return $rendered;
            },
        );

        $shown = apply_filters('test_call', '[' . self::KEPT_SHORTCODE . ']');

        self::assertSame('t v', $shown);
        self::assertSame('t ' . self::valuePlaceholder('k'), $rendered);
    }

    #[Test]
    public function leavesTheTextOfADisplayFilterToTheEndOfItsCall(): void
    {
        self::register(['k' => 'v']);
        $replacer = self::replacer(self::reader());
        self::addDisplayFilter($replacer, 'test_call');
        $finished = null;
        add_filter('test_call', new FilterCallback(
            'test_call',
            TextKind::Html,
            static function (
                FilterCallback $callback,
                mixed $text,
            ) use ($replacer, &$finished): string {
                $finished = $replacer->finish(
                    $callback,
                    self::string($text),
                    new Notification(),
                );

                return $finished;
            },
        ));

        $shown = apply_filters('test_call', 't ' . self::valuePlaceholder('k'));

        self::assertSame('t v', $shown);
        self::assertSame('t ' . self::valuePlaceholder('k'), $finished);
    }

    /**
     * the outermost shortcode outside every call answers for the text
     * of a shortcode that it renders
     */
    #[Test]
    public function leavesTheTextOfAShortcodeToTheShortcodeAroundIt(): void
    {
        self::register(['k' => 'v']);
        self::finishShortcodes(self::replacer(self::reader()));
        $rendered = null;
        add_shortcode(
            self::OUTER_SHORTCODE,
            static function (mixed $attributes, string $content) use (
                &$rendered,
            ): string {
                $rendered = do_shortcode($content);

                return "<b>{$rendered}</b>";
            },
        );

        $shown = do_shortcode(
            '[' . self::OUTER_SHORTCODE . '][' . self::KEPT_SHORTCODE . '][/'
                . self::OUTER_SHORTCODE . ']',
        );

        self::assertSame('<b>t v</b>', $shown);
        self::assertSame('t ' . self::valuePlaceholder('k'), $rendered);
    }

    /**
     * a page of the admin shows the tags of a text
     * that a shortcode outside every call replaces
     */
    #[Test]
    public function givesTheTagsOfATextOfAShortcodeBackInTheAdmin(): void
    {
        $source = self::register(['k' => 'v']);
        $servedRequest = new ServedRequestStub();
        $servedRequest->isForTheAdmin = true;
        $replacer = self::replacer(
            self::reader(),
            servedRequest: $servedRequest,
        );
        self::finishShortcodes($replacer);
        add_shortcode(
            self::OUTER_SHORTCODE,
            static fn(): string => $replacer->replace(
                't ' . InMemorySource::tag('k'),
                TextKind::Html,
                new Notification(),
            ),
        );

        self::assertSame(
            't ' . InMemorySource::tag('k'),
            do_shortcode('[' . self::OUTER_SHORTCODE . ']'),
        );
        self::assertSame([], $source->lookups);
    }

    /**
     * a callback of the filter may switch to another site of the network:
     * the text belongs to the site on which the filter was applied
     */
    #[Test]
    public function setsTheTagsOfACallAsideForTheSiteWhereItStarted(): void
    {
        self::skipWithoutNetwork();
        self::register(['k' => 'v']);
        $siteId = self::factory()->blog->create();
        $firstId = get_current_blog_id();
        self::addDisplayFilter(self::replacer(self::reader()), 'test_call');
        add_filter(
            'test_call',
            static function (string $text) use ($siteId): string {
                switch_to_blog($siteId);

                return $text;
            },
            0,
        );
        add_filter(
            'test_call',
            static function (string $text): string {
                restore_current_blog();

                return $text;
            },
            2,
        );
        $readOn = [];
        add_filter(
            'zminna_value_text',
            static function (string $text) use (&$readOn): string {
                $readOn[] = get_current_blog_id();

                return $text;
            },
        );

        apply_filters('test_call', InMemorySource::tag('k'));

        self::assertSame([$firstId], $readOn);
    }

    #[Test]
    public function finishesNoTextWithoutAPlaceholder(): void
    {
        $source = self::register(['k' => 'v']);
        $replacer = self::replacer(self::reader());
        self::finishShortcodes($replacer, 't ' . InMemorySource::tag('k'));

        self::assertSame(
            't ' . InMemorySource::tag('k'),
            do_shortcode('[' . self::KEPT_SHORTCODE . ']'),
        );
        self::assertSame([], $source->lookups);
    }

    /**
     * a page of the admin shows the tags of a text that code kept
     */
    #[Test]
    public function givesTheTagsOfAShortcodeBackInARequestForTheAdmin(): void
    {
        $source = self::register(['k' => 'v']);
        $servedRequest = new ServedRequestStub();
        $servedRequest->isForTheAdmin = true;
        self::finishShortcodes(
            self::replacer(self::reader(), servedRequest: $servedRequest),
        );

        self::assertSame(
            't ' . InMemorySource::tag('k'),
            do_shortcode('[' . self::KEPT_SHORTCODE . ']'),
        );
        self::assertSame([], $source->lookups);
    }

    /**
     * code that the filter tells to keep the tags gets them at once,
     * also where its text becomes a part of another one
     */
    #[Test]
    public function givesTheTagsOfAShortcodeBackWhereTheFilterKeepsThem(): void
    {
        self::register(['k' => 'v']);
        add_filter('zminna_keeps_tags', '__return_true');
        $replacer = self::replacer(self::reader());
        self::finishShortcodes($replacer);
        self::addDisplayFilter($replacer, 'test_call');
        $rendered = null;
        add_filter(
            'test_call',
            static function (string $text) use (&$rendered): string {
                $rendered = do_shortcode($text);

                return $rendered;
            },
        );

        apply_filters('test_call', '[' . self::KEPT_SHORTCODE . ']');

        self::assertSame('t ' . InMemorySource::tag('k'), $rendered);
    }

    /**
     * the callbacks of a call whose text a page of the admin shows
     * work on the tags as written; those of a call inside it,
     * whose text code may keep for the pages of the site,
     * work on placeholders that leave each fallback undecided
     */
    #[Test]
    public function readsNoValueForTheCallsOfARequestForTheAdmin(): void
    {
        $source = self::register(['k' => 'v']);
        $servedRequest = new ServedRequestStub();
        $servedRequest->isForTheAdmin = true;
        $replacer = self::replacer(
            self::reader(),
            servedRequest: $servedRequest,
        );
        self::addDisplayFilter($replacer, 'test_inner');
        self::addDisplayFilter($replacer, 'test_outer');
        $text = InMemorySource::tag('k') . InMemorySource::withFallback('k', 'f');
        $seen = [];
        add_filter(
            'test_inner',
            static function (string $inner) use (&$seen): string {
                $seen['inner'] = $inner;

                return $inner;
            },
        );
        add_filter(
            'test_outer',
            static function (string $outer) use ($text, &$seen): string {
                $seen['outer'] = $outer;

                return $outer . ' ' . self::string(
                    apply_filters('test_inner', $text),
                );
            },
        );

        $shown = apply_filters('test_outer', $text);

        self::assertSame("{$text} {$text}", $shown);
        self::assertSame($text, $seen['outer'] ?? null);
        self::assertMatchesRegularExpression(
            '/\A(ZmInNa[0-9A-Za-z]+Z){2}fZmInNa[0-9A-Za-z]+Z\z/',
            $seen['inner'] ?? '',
        );
        self::assertSame([], $source->lookups);
    }

    /**
     * code may keep a text of the admin for the pages of the site,
     * as in a cache, so its tags stay undecided until the text is finished
     */
    #[Test]
    public function setsTheTagsOfATextAsideThatBecomesAPartOfAnotherInTheAdmin(
    ): void {
        $source = self::register(['k' => 'v']);
        $servedRequest = new ServedRequestStub();
        $servedRequest->isForTheAdmin = true;
        $replacer = self::replacer(
            self::reader(),
            servedRequest: $servedRequest,
        );
        self::addDisplayFilter($replacer, 'test_call');
        $parts = [];
        add_filter(
            'test_call',
            static function (string $text) use ($replacer, &$parts): string {
                $parts = [
                    $replacer->replace(
                        InMemorySource::withFallback('k', 'f'),
                        TextKind::Html,
                        new Notification(),
                    ),
                    $replacer->replace(
                        InMemorySource::tag('k'),
                        TextKind::PlainText,
                        new Notification(),
                    ),
                ];

                return $text . implode(' ', $parts);
            },
        );

        $shown = apply_filters('test_call', 't ');

        self::assertSame(
            't ' . InMemorySource::withFallback('k', 'f') . ' '
                . InMemorySource::tag('k'),
            $shown,
        );
        self::assertMatchesRegularExpression(
            '/\AZmInNa[0-9A-Za-z]+ZfZmInNa[0-9A-Za-z]+Z\z/',
            $parts[0] ?? '',
        );
        self::assertMatchesRegularExpression(
            '/\AZmInNa[0-9A-Za-z]+Z\z/',
            $parts[1] ?? '',
        );
        self::assertSame([], $source->lookups);
    }

    /**
     * code escapes the placeholder that it puts into an attribute,
     * not the tag that takes its place at the end of the call
     */
    #[Test]
    public function givesATagWithQuotesBackInsideTheAttributeThatCodeWrote(
    ): void {
        $servedRequest = new ServedRequestStub();
        $servedRequest->isForTheAdmin = true;
        $replacer = self::replacer(
            self::reader(),
            servedRequest: $servedRequest,
        );
        self::addDisplayFilter($replacer, 'test_call');
        add_filter(
            'test_call',
            static fn(): string => '<b title="'
                . esc_attr($replacer->replace(
                    InMemorySource::tag('a" onfocus="alert(1)'),
                    TextKind::PlainText,
                    new Notification(),
                ))
                . '">x</b>',
        );

        $processor = new \WP_HTML_Tag_Processor(
            self::string(apply_filters('test_call', '')),
        );

        self::assertTrue($processor->next_tag());
        self::assertSame(
            ['title'],
            $processor->get_attribute_names_with_prefix(''),
        );
        self::assertSame(
            ['key' => 'a"', 'onfocus' => '"alert(1)'],
            (new Scanner())
                ->tags(self::string($processor->get_attribute('title')))[0]
                ->arguments(),
        );
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function undecidedFallbacks(): iterable
    {
        yield 'value that hides the fallback' => [['k' => 'v'], 't v'];
        yield 'fallback that shows' => [[], 't f'];
    }

    /**
     * a site may show the values on a page of the admin
     *
     * @param array<string, string> $values
     */
    #[Test]
    #[DataProvider('undecidedFallbacks')]
    public function decidesAnUndecidedFallbackWhereItsTextShowsValues(
        array $values,
        string $shown,
    ): void {
        self::register($values);
        $servedRequest = new ServedRequestStub();
        $servedRequest->isForTheAdmin = true;
        add_filter('zminna_keeps_tags', '__return_false');
        $replacer = self::replacer(
            self::reader(),
            servedRequest: $servedRequest,
        );
        self::addDisplayFilter($replacer, 'test_call');
        add_filter(
            'test_call',
            static fn(string $text): string => $text . $replacer->replace(
                InMemorySource::withFallback('k', 'f'),
                TextKind::Html,
                new Notification(),
            ),
        );

        self::assertSame($shown, apply_filters('test_call', 't '));
    }

    /**
     * whether a request for the admin is served,
     * what the filter of the tags returns, or null without a callback,
     * and whether a text of HTML shows values
     *
     * @return iterable<string, array{bool, ?bool, bool}>
     */
    public static function requests(): iterable
    {
        yield 'a page of the site' => [false, null, true];
        yield 'a page of the admin' => [true, null, false];
        yield 'a site that keeps its tags' => [false, true, false];
        yield 'an admin that shows values' => [true, false, true];
    }

    #[Test]
    #[DataProvider('requests')]
    public function tellsWhetherATextShowsValues(
        bool $isForTheAdmin,
        ?bool $keepsTags,
        bool $showsValues,
    ): void {
        $servedRequest = new ServedRequestStub();
        $servedRequest->isForTheAdmin = $isForTheAdmin;

        if ($keepsTags !== null) {
            add_filter('zminna_keeps_tags', static fn(): bool => $keepsTags);
        }

        self::assertSame(
            $showsValues,
            self::replacer(self::reader(), servedRequest: $servedRequest)
                ->showsValues(TextKind::Html),
        );
    }

    /**
     * a text of the admin that becomes a part of another one
     * is undecided: it shows no value yet
     */
    #[Test]
    public function tellsThatAnUndecidedTextShowsNoValues(): void
    {
        $servedRequest = new ServedRequestStub();
        $servedRequest->isForTheAdmin = true;
        add_filter('zminna_keeps_tags', '__return_false');
        $replacer = self::replacer(
            self::reader(),
            servedRequest: $servedRequest,
        );
        self::addDisplayFilter($replacer, 'test_call');
        $showsValues = null;
        add_filter(
            'test_call',
            static function (string $text) use (
                $replacer,
                &$showsValues,
            ): string {
                $showsValues = $replacer->showsValues(TextKind::Html);

                return $text;
            },
        );

        apply_filters('test_call', 't');

        self::assertFalse($showsValues);
    }

    /**
     * code that keeps a text, or that sends it somewhere by itself,
     * takes the values at once; a tag that it wrote itself stays
     */
    #[Test]
    public function replacesThePlaceholdersOfATextAtOnceInsideACall(): void
    {
        self::register(['k' => 'Tom & Jerry']);
        $replacer = self::replacer(self::reader());
        self::addDisplayFilter($replacer, 'test_call');
        $kept = '<p>' . self::valuePlaceholder('k') . InMemorySource::tag('k')
            . '</p>';
        $replaced = [];
        add_filter(
            'test_call',
            static function (string $text) use (
                $replacer,
                $kept,
                &$replaced,
            ): string {
                $replaced = array_map(
                    static fn(TextKind $kind): string
                        => $replacer->replacePlaceholders(
                            $kept,
                            $kind,
                            new Notification(),
                        ),
                    [TextKind::Html, TextKind::PlainText, TextKind::Verbatim],
                );

                return $text;
            },
        );

        apply_filters('test_call', 't');

        self::assertSame(
            [
                '<p>Tom &amp; Jerry' . InMemorySource::tag('k') . '</p>',
                '<p>Tom & Jerry' . InMemorySource::tag('k') . '</p>',
                $kept,
            ],
            $replaced,
        );
    }

    /**
     * code that finishes a text by itself in a request for the admin
     * gets the tags, also while a filter of a text runs
     */
    #[Test]
    public function givesTheTagsOfThePlaceholdersBackInARequestForTheAdmin(
    ): void {
        $source = self::register(['k' => 'v']);
        $servedRequest = new ServedRequestStub();
        $servedRequest->isForTheAdmin = true;
        $replacer = self::replacer(
            self::reader(),
            servedRequest: $servedRequest,
        );
        self::addDisplayFilter($replacer, 'test_call');
        $replaced = [];
        add_filter(
            'test_call',
            static function (string $text) use ($replacer, &$replaced): string {
                $replaced = [
                    $replacer->replacePlaceholders(
                        't ' . self::valuePlaceholder('k'),
                        TextKind::Html,
                        new Notification(),
                    ),
                    ...$replacer->replacePlaceholdersInTexts([
                        ['/' . self::valuePlaceholder('k'), false],
                    ], new Notification()),
                ];

                return $text;
            },
        );

        apply_filters('test_call', 't');

        self::assertSame(
            ['t ' . InMemorySource::tag('k'), '/' . InMemorySource::tag('k')],
            $replaced,
        );
        self::assertSame([], $source->lookups);
    }

    /**
     * the state of an interactive block holds a text that a script shows
     * beside strings that it uses otherwise, such as an address
     */
    #[Test]
    public function replacesThePlaceholdersOfThePlainTextsThatAReaderSees(
    ): void {
        self::register(['k' => 'v']);

        self::assertSame(
            ['t v', 'https://example.org/'],
            self::replacer(self::reader())->replacePlaceholdersInTexts([
                ['t ' . self::valuePlaceholder('k'), true],
                ['https://example.org/' . self::valuePlaceholder('k'), false],
            ], new Notification()),
        );
    }

    /**
     * finishes the HTML of every shortcode at the filter `do_shortcode_tag`,
     * and adds a shortcode that gives the text
     *
     * @param string|null $kept the text that the shortcode gives:
     *        `t` and the placeholder of the key `k` when null
     */
    private static function finishShortcodes(
        Replacer $replacer,
        ?string $kept = null,
    ): void {
        $kept ??= 't ' . self::valuePlaceholder('k');
        add_shortcode(self::KEPT_SHORTCODE, static fn(): string => $kept);
        add_filter('do_shortcode_tag', new FilterCallback(
            'do_shortcode_tag',
            TextKind::Html,
            static fn(FilterCallback $callback, mixed $html): string
                => $replacer->finish(
                    $callback,
                    self::string($html),
                    new Notification(),
                ),
        ));
    }

    private static function string(mixed $value): string
    {
        self::assertIsString($value);

        return $value;
    }

    /**
     * registers a source of the values on the action of the registration
     *
     * @param array<string, string> $values
     */
    private static function register(array $values): InMemorySource
    {
        $source = new InMemorySource($values);
        add_action(
            'zminna_register',
            static function (Registry $registry) use ($source): void {
                $registry->registerSource($source);
            },
        );

        return $source;
    }
}
