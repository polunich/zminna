<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\CompositionRoot;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\SiteLocale;
use Polunich\Zminna\Replacement\Domain\Finding\Finding;
use Polunich\Zminna\Replacement\Domain\Finding\FindingKind;
use Polunich\Zminna\Replacement\Domain\Finding\KeptReason;
use Polunich\Zminna\Replacement\Domain\Finding\PositionEncoding;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Source\Application\Registry\Registry;
use Polunich\Zminna\Source\Domain\Description\Choice;
use Polunich\Zminna\Source\Domain\Description\RegisteredFormatter;
use Polunich\Zminna\Source\Domain\Description\RegisteredSource;
use Polunich\Zminna\Source\Domain\Description\Search;
use Polunich\Zminna\Source\Domain\Lookup\ArgumentSet;
use Polunich\Zminna\Source\Domain\Lookup\Result;
use Polunich\Zminna\Tag\Domain\Tag;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;
use Polunich\Zminna\Tests\Integration\Source\Application\ContextSource;
use Polunich\Zminna\Tests\Integration\Source\Application\InMemorySource;
use Polunich\Zminna\Tests\Integration\Source\Application\VenueSource;

/**
 * the service that `zminna()` returns,
 * over the objects that the callbacks of the hooks share
 */
final class FacadeTest extends WordPressTestCase
{
    private InMemorySource $source;

    private ActionSpy $reports;

    protected function setUp(): void
    {
        parent::setUp();

        (new CompositionRoot())->compose();
        $this->source = new InMemorySource([
            'markup' => '<b>cat & dog</b>',
            'quantity' => '12',
        ]);
        add_action(
            'zminna_register',
            function (Registry $registry): void {
                $registry->registerSource($this->source);
                $registry->registerSource(new VenueSource());
            },
        );
        $this->reports = self::reportsOf('doing_it_wrong_run');
    }

    #[Test]
    public function replacesTheTagsOfATextByItsKind(): void
    {
        $text = 'a ' . InMemorySource::tag('markup');

        self::assertSame(
            [
                'html' => 'a &lt;b&gt;cat &amp; dog&lt;/b&gt;',
                'plain text' => 'a <b>cat & dog</b>',
                'verbatim' => $text,
            ],
            [
                'html' => zminna()->replace($text, TextKind::Html),
                'plain text' => zminna()->replace($text, TextKind::PlainText),
                'verbatim' => zminna()->replace($text, TextKind::Verbatim),
            ],
        );
    }

    #[Test]
    public function replacesTheTagsOfATextAsHtmlWhenNoKindIsNamed(): void
    {
        self::assertSame(
            'a &lt;b&gt;cat &amp; dog&lt;/b&gt;',
            zminna()->replace('a ' . InMemorySource::tag('markup')),
        );
    }

    /**
     * a number and null come back as they are
     */
    #[Test]
    public function replacesTheTagsOfEveryStringOfDataAsHtmlWhenNoKindIsNamed(
    ): void {
        $tag = InMemorySource::tag('markup');
        $pet = ['name' => $tag, 'age' => 3, 'owner' => null, 'toys' => [$tag]];

        self::assertSame(
            [
                'name' => '&lt;b&gt;cat &amp; dog&lt;/b&gt;',
                'age' => 3,
                'owner' => null,
                'toys' => ['&lt;b&gt;cat &amp; dog&lt;/b&gt;'],
            ],
            zminna()->replace($pet),
        );
        self::assertSame([], $this->reports->calls);
    }

    /**
     * a string that a query selects takes the kind of the query.
     * an object of PHP keeps its class,
     * and the object of the caller keeps its tags
     */
    #[Test]
    public function replacesTheTagsOfDataByItsKindAndTheKindsOfItsParts(
    ): void {
        $tag = InMemorySource::tag('markup');
        $block = new \stdClass();
        $block->title = $tag;
        $block->url = $tag;

        $replaced = zminna()->replace(
            $block,
            TextKind::PlainText,
            ['$.url' => TextKind::Verbatim],
        );

        self::assertInstanceOf(\stdClass::class, $replaced);
        self::assertSame('<b>cat & dog</b>', $replaced->title);
        self::assertSame($tag, $replaced->url);
        self::assertSame($tag, $block->title);
        self::assertSame([], $this->reports->calls);
    }

    /**
     * a wrong use is reported for the method of the interface
     * that the caller called, not for the class that implements it.
     * the query may have been to keep a string as written,
     * so the data keeps all its tags
     */
    #[Test]
    public function reportsAWrongUseOfTheKindsForItsMethodAndReplacesNothing(
    ): void {
        $data = ['title' => InMemorySource::tag('quantity')];
        $replaced = null;

        $errors = self::triggeredErrors(
            static function () use ($data, &$replaced): void {
                $replaced = zminna()->replace(
                    $data,
                    textKinds: ['$[?@.title]' => TextKind::Verbatim],
                );
            },
        );

        self::assertSame($data, $replaced);
        self::assertSame(
            ['Polunich\Zminna\Zminna::replace'],
            array_column($this->reports->calls, 0),
        );
        self::assertSame([E_USER_NOTICE], array_column($errors, 'level'));
    }

    /**
     * only the strings inside an array and a `stdClass` are replaced
     */
    #[Test]
    public function reportsAndGivesBackAnObjectOfAnotherClass(): void
    {
        $post = self::factory()->post->create_and_get([
            'post_title' => wp_slash(InMemorySource::tag('quantity')),
        ]);
        $replaced = null;

        $errors = self::triggeredErrors(
            static function () use ($post, &$replaced): void {
                $replaced = zminna()->replace($post);
            },
        );

        self::assertInstanceOf(\WP_Post::class, $post);
        self::assertSame($post, $replaced);
        self::assertSame(InMemorySource::tag('quantity'), $post->post_title);
        self::assertSame(
            ['Polunich\Zminna\Zminna::replace'],
            array_column($this->reports->calls, 0),
        );
        self::assertSame([E_USER_NOTICE], array_column($errors, 'level'));
    }

    #[Test]
    public function keepsTheTagsOfATextOnAPageOfTheAdmin(): void
    {
        wp_set_current_user(
            self::factory()->user->create(['role' => 'editor']),
        );
        set_current_screen('edit-post');
        $text = 'a ' . InMemorySource::tag('quantity');

        self::assertSame($text, zminna()->replace($text, TextKind::Html));
    }

    /**
     * a tag that the text holds as written stays:
     * WordPress rendered no value in its place
     */
    #[Test]
    public function replacesThePlaceholdersOfATextByItsKind(): void
    {
        $tag = InMemorySource::tag('quantity');
        $text = 'a ' . self::valuePlaceholder('markup') . ' and ' . $tag;

        self::assertSame(
            [
                'html' => 'a &lt;b&gt;cat &amp; dog&lt;/b&gt; and ' . $tag,
                'plain text' => 'a <b>cat & dog</b> and ' . $tag,
                'verbatim' => $text,
            ],
            [
                'html' => zminna()->replacePlaceholders(
                    $text,
                    TextKind::Html,
                ),
                'plain text' => zminna()->replacePlaceholders(
                    $text,
                    TextKind::PlainText,
                ),
                'verbatim' => zminna()->replacePlaceholders(
                    $text,
                    TextKind::Verbatim,
                ),
            ],
        );
    }

    #[Test]
    public function replacesThePlaceholdersOfATextAsHtmlWhenNoKindIsNamed(
    ): void {
        self::assertSame(
            'a &lt;b&gt;cat &amp; dog&lt;/b&gt;',
            zminna()->replacePlaceholders(
                'a ' . self::valuePlaceholder('markup'),
            ),
        );
    }

    /**
     * a plugin that logs the title of each post that is shown
     * reads it inside the filter of the content,
     * where the title holds a placeholder in place of its tag
     */
    #[Test]
    public function replacesThePlaceholdersOfATextInsideAFilterOfAPlace(
    ): void {
        $id = self::factory()->post->create([
            'post_title' => wp_slash('t ' . InMemorySource::tag('quantity')),
        ]);
        $logged = [];
        add_filter(
            'the_content',
            static function (string $content) use ($id, &$logged): string {
                $title = get_the_title($id);
                $logged[] = $title;
                $logged[] = zminna()->replacePlaceholders(
                    $title,
                    TextKind::PlainText,
                );

                return $content;
            },
        );

        apply_filters('the_content', 'c');

        self::assertCount(2, $logged);
        self::assertMatchesRegularExpression(
            '/\At ZmInNa[0-9A-Za-z]+Z\z/',
            $logged[0],
        );
        self::assertSame('t 12', $logged[1]);
    }

    #[Test]
    public function givesTheTagsOfThePlaceholdersBackOnAPageOfTheAdmin(): void
    {
        wp_set_current_user(
            self::factory()->user->create(['role' => 'editor']),
        );
        set_current_screen('edit-post');

        self::assertSame(
            'a ' . InMemorySource::tag('quantity'),
            zminna()->replacePlaceholders(
                'a ' . self::valuePlaceholder('quantity'),
                TextKind::Html,
            ),
        );
    }

    /**
     * as for the tags of data: a string that a query selects
     * takes the kind of the query, an object of PHP keeps its class,
     * and the object of the caller keeps its placeholders.
     * a tag of a string stays as written
     */
    #[Test]
    public function replacesThePlaceholdersOfDataByItsKindAndTheKindsOfItsParts(
    ): void {
        $placeholder = self::valuePlaceholder('quantity');
        $tag = InMemorySource::tag('quantity');
        $block = new \stdClass();
        $block->title = "{$placeholder} {$tag}";
        $block->url = $placeholder;

        $replaced = zminna()->replacePlaceholders(
            $block,
            TextKind::PlainText,
            ['$.url' => TextKind::Verbatim],
        );

        self::assertInstanceOf(\stdClass::class, $replaced);
        self::assertSame("12 {$tag}", $replaced->title);
        self::assertSame($placeholder, $replaced->url);
        self::assertSame("{$placeholder} {$tag}", $block->title);
        self::assertSame([], $this->reports->calls);
    }

    #[Test]
    public function reportsAWrongUseOfTheKindsOfPlaceholdersForItsMethod(
    ): void {
        $data = ['title' => self::valuePlaceholder('quantity')];

        $errors = self::triggeredErrors(
            static fn() => zminna()->replacePlaceholders(
                $data,
                textKinds: ['$[?@.title]' => TextKind::Verbatim],
            ),
        );

        self::assertSame(
            ['Polunich\Zminna\Zminna::replacePlaceholders'],
            array_column($this->reports->calls, 0),
        );
        self::assertSame([E_USER_NOTICE], array_column($errors, 'level'));
    }

    /**
     * a listener of the action reads the new values, whatever its priority
     */
    #[Test]
    public function invalidatesTheChangedValuesBeforeItTellsTheListeners(): void
    {
        $tag = InMemorySource::tag('quantity');
        zminna()->replace($tag, TextKind::Html);
        $heard = [];
        add_action(
            'zminna_values_changed',
            static function (string $source, ?array $argumentSets) use (
                $tag,
                &$heard,
            ): void {
                $heard[] = [$source, $argumentSets];
                zminna()->replace($tag, TextKind::Html);
            },
            PHP_INT_MIN,
            2,
        );
        $argumentSets = [new ArgumentSet(['key' => 'quantity'])];

        zminna()->announceChange(InMemorySource::NAME, $argumentSets);

        self::assertSame([[InMemorySource::NAME, $argumentSets]], $heard);
        self::assertSame([['quantity'], ['quantity']], $this->source->lookups);
    }

    #[Test]
    public function reportsAWrongChangeForItsMethodAndAnnouncesNothing(): void
    {
        $heard = new ActionSpy();
        add_action('zminna_values_changed', $heard->record(...), 10, 2);

        $errors = self::triggeredErrors(
            static fn() => zminna()->announceChange('Acme/Pets'),
        );

        self::assertSame([], $heard->calls);
        self::assertSame(
            ['Polunich\Zminna\Zminna::announceChange'],
            array_column($this->reports->calls, 0),
        );
        self::assertSame([E_USER_NOTICE], array_column($errors, 'level'));
    }

    /**
     * the parts of a found tag go back as they came,
     * with the change that its author made
     */
    #[Test]
    public function writesAFoundTagAgainWithAnotherArgument(): void
    {
        $tag = zminna()->findTags(
            '((zminna format_decimals=2 key=markup format=number source='
                . InMemorySource::NAME . '))-((/zminna))',
            TextKind::PlainText,
            PositionEncoding::Utf8,
        )[0]->tag();
        self::assertNotNull($tag);

        self::assertSame(
            '((zminna source=' . InMemorySource::NAME
                . ' key=quantity format=number format_decimals=2))',
            zminna()->tagText(
                $tag->source(),
                ['key' => 'quantity'],
                $tag->format(),
                $tag->formatArguments(),
                $tag->opensFallback(),
            ),
        );
    }

    #[Test]
    public function writesASelfClosingTagOfASourceAndItsArguments(): void
    {
        self::assertSame(
            InMemorySource::tag('quantity'),
            zminna()->tagText(InMemorySource::NAME, ['key' => 'quantity']),
        );
        self::assertSame('((zminna source=post /))', zminna()->tagText('post'));
    }

    /**
     * the author of the arguments learns of each mistake
     */
    #[Test]
    public function reportsEachWrongPartOfATagForItsMethod(): void
    {
        $errors = self::triggeredErrors(
            static fn() => self::assertNull(
                zminna()->tagText('post', ['id' => '', 'Field' => 'name']),
            ),
        );

        self::assertSame(
            array_fill(0, 2, 'Polunich\Zminna\Zminna::tagText'),
            array_column($this->reports->calls, 0),
        );
        self::assertSame(
            [E_USER_NOTICE, E_USER_NOTICE],
            array_column($errors, 'level'),
        );
    }

    /**
     * the value is the one a visitor sees, as text that is not escaped,
     * though the request keeps the tags of its own texts
     */
    #[Test]
    public function checksATagOnAPageOfTheAdmin(): void
    {
        wp_set_current_user(
            self::factory()->user->create(['role' => 'editor']),
        );
        set_current_screen('edit-post');

        self::assertEquals(
            Result::withValue('<b>cat & dog</b>'),
            zminna()->tagPreview(InMemorySource::tag('markup'), 'en_US'),
        );
    }

    /**
     * the test data of WordPress translates `de_DE`,
     * whose decimal separator is a comma;
     * the locale of the request comes back
     */
    #[Test]
    public function checksATagInTheLocaleThatATextNames(): void
    {
        $tag = '((zminna source=' . InMemorySource::NAME
            . ' key=quantity format=number format_decimals=2 /))';

        self::assertEquals(
            [
                Result::withLocalizedValue('12,00'),
                Result::withLocalizedValue('12.00'),
            ],
            [
                zminna()->tagPreview($tag, 'de_DE'),
                zminna()->tagPreview($tag, 'en_US'),
            ],
        );
        self::assertSame('en_US', determine_locale());
    }

    /**
     * @return iterable<string, array{SiteLocale|Locale}>
     */
    public static function localesOfAPreview(): iterable
    {
        $locale = Locale::fromIdentifier('de-DE');

        yield 'locale of the site' => [
            new SiteLocale($locale, isTranslatedByWordPress: true),
        ];
        yield 'locale alone' => [$locale];
    }

    #[Test]
    #[DataProvider('localesOfAPreview')]
    public function checksATagInALocaleWithTheRequestData(
        SiteLocale|Locale $locale,
    ): void {
        add_action(
            'zminna_register',
            static function (Registry $registry): void {
                $registry->registerSource(new ContextSource());
            },
        );

        self::assertEquals(
            Result::withValue('available de-DE'),
            zminna()->tagPreview(
                ContextSource::TAG,
                $locale,
                ['status' => 'available'],
            ),
        );
    }

    /**
     * the name that WordPress has for a locale leaves its extension out
     */
    #[Test]
    public function checksATagInALocaleWithAnExtensionByItsNameInWordPress(
    ): void {
        add_action(
            'zminna_register',
            static function (Registry $registry): void {
                $registry->registerSource(new ContextSource());
            },
        );
        add_filter(
            'zminna_locales',
            static fn(array $locales): array => [
                ...$locales,
                new SiteLocale(
                    Locale::fromIdentifier('fr-FR-u-nu-latn'),
                    isTranslatedByWordPress: false,
                ),
            ],
        );

        self::assertEquals(
            Result::withValue('sold fr-FR-u-nu-latn'),
            zminna()->tagPreview(
                ContextSource::TAG,
                'fr_FR',
                ['status' => 'sold'],
            ),
        );
    }

    #[Test]
    public function reportsAWrongCheckForItsMethod(): void
    {
        $errors = self::triggeredErrors(
            static fn() => self::assertNull(
                zminna()->tagPreview('quantity', 'en_US'),
            ),
        );

        self::assertSame(
            ['Polunich\Zminna\Zminna::tagPreview'],
            array_column($this->reports->calls, 0),
        );
        self::assertSame([E_USER_NOTICE], array_column($errors, 'level'));
    }

    /**
     * a tag in a script stands in no text sink of HTML, so the page keeps it
     */
    #[Test]
    public function findsTheTagsOfHtmlWithWhatThePageDoesWithThem(): void
    {
        $tag = InMemorySource::tag('quantity');
        $parsed = new Tag(
            $tag,
            InMemorySource::NAME,
            ['key' => 'quantity'],
            false,
        );
        $end = strlen($tag);

        self::assertEquals(
            [
                new Finding(FindingKind::SelfClosingTag, 3, 3 + $end, tag: $parsed),
                new Finding(
                    FindingKind::SelfClosingTag,
                    $end + 15,
                    2 * $end + 15,
                    tag: $parsed,
                    keptReason: KeptReason::NoTextSink,
                ),
            ],
            zminna()->findTags(
                "<p>{$tag}</p><script>{$tag}</script>",
                TextKind::Html,
                PositionEncoding::Utf16,
            ),
        );
    }

    /**
     * a plugin or the theme may narrow the attributes up to `init`,
     * so the tags of HTML are not found before it,
     * nor the attributes listed
     */
    #[Test]
    public function reportsAnEarlyFindForItsMethod(): void
    {
        self::rewindBeforeInit();

        $errors = self::triggeredErrors(
            static fn() => self::assertSame(
                [[], []],
                [
                    zminna()->findTags(
                        InMemorySource::tag('quantity'),
                        TextKind::Html,
                        PositionEncoding::Utf16,
                    ),
                    zminna()->textAttributes(),
                ],
            ),
        );

        self::assertSame(
            [
                'Polunich\Zminna\Zminna::findTags',
                'Polunich\Zminna\Zminna::textAttributes',
            ],
            array_column($this->reports->calls, 0),
        );
        self::assertSame(
            [E_USER_NOTICE, E_USER_NOTICE],
            array_column($errors, 'level'),
        );
    }

    #[Test]
    public function searchesTheSuggestionsOfASource(): void
    {
        self::assertEquals(
            [new Choice('7', 'Dubai Opera')],
            zminna()->suggestions(
                VenueSource::NAME,
                new Search('id', 'opera'),
            ),
        );
    }

    #[Test]
    public function reportsAWrongSearchForItsMethod(): void
    {
        $errors = self::triggeredErrors(
            static fn() => self::assertSame(
                [],
                zminna()->suggestions('acme/places', new Search('id', 'o')),
            ),
        );

        self::assertSame(
            ['Polunich\Zminna\Zminna::suggestions'],
            array_column($this->reports->calls, 0),
        );
        self::assertSame([E_USER_NOTICE], array_column($errors, 'level'));
    }

    /**
     * the built-in sources first, then the custom ones
     */
    #[Test]
    public function listsTheSources(): void
    {
        $sources = zminna()->sources();

        self::assertSame(
            [
                'post',
                'term',
                'comment',
                'user',
                InMemorySource::NAME,
                VenueSource::NAME,
            ],
            array_map(
                static fn(RegisteredSource $source): string
                    => $source->name(),
                $sources,
            ),
        );
        self::assertSame('post', $sources[0]->description()?->label());
        self::assertTrue($sources[5]->isSearchable());
    }

    #[Test]
    public function listsTheFormatters(): void
    {
        self::assertSame(
            ['number', 'date', 'time', 'datetime', 'currency'],
            array_map(
                static fn(RegisteredFormatter $formatter): string
                    => $formatter->name(),
                zminna()->formatters(),
            ),
        );
    }

    #[Test]
    public function givesTheTextAttributesThatTheSiteNarrowed(): void
    {
        add_filter(
            'zminna_text_attributes',
            static fn(): array => ['title', 'alt'],
        );

        self::assertSame(['title', 'alt'], zminna()->textAttributes());
    }

    /**
     * without a translation plugin, the locale of the site
     * and the installed core translations,
     * as the filter of the locales leaves them
     */
    #[Test]
    public function listsTheLocalesOfTheSite(): void
    {
        self::addLocales();

        self::assertEquals(
            [
                new SiteLocale(
                    Locale::fromIdentifier('en-US'),
                    isTranslatedByWordPress: true,
                ),
                new SiteLocale(
                    Locale::fromIdentifier('uk'),
                    isTranslatedByWordPress: true,
                ),
                new SiteLocale(
                    Locale::fromIdentifier('de-DE'),
                    isTranslatedByWordPress: false,
                ),
            ],
            zminna()->locales(),
        );
    }

    /**
     * the list of a site starts with the locale that its settings name
     */
    #[Test]
    public function listsTheLocalesOfTheCurrentSiteOfANetwork(): void
    {
        self::skipWithoutNetwork();
        add_filter('get_available_languages', static fn(): array => ['de_DE']);
        $siteId = self::factory()->blog->create();
        update_blog_option($siteId, 'WPLANG', 'de_DE');

        $ofTheServingSite = zminna()->locales();
        switch_to_blog($siteId);
        $ofTheOtherSite = zminna()->locales();
        restore_current_blog();

        self::assertEquals(
            [
                new SiteLocale(
                    Locale::fromIdentifier('en-US'),
                    isTranslatedByWordPress: true,
                ),
                new SiteLocale(
                    Locale::fromIdentifier('de-DE'),
                    isTranslatedByWordPress: true,
                ),
            ],
            $ofTheServingSite,
        );
        self::assertEquals(
            array_reverse($ofTheServingSite),
            $ofTheOtherSite,
        );
    }

    /**
     * @return iterable<string, array{\Closure(): array<mixed>, string}>
     */
    public static function earlyLists(): iterable
    {
        yield 'locales' => [
            static fn(): array => zminna()->locales(),
            'locales',
        ];
        yield 'sources' => [
            static fn(): array => zminna()->sources(),
            'sources',
        ];
        yield 'formatters' => [
            static fn(): array => zminna()->formatters(),
            'formatters',
        ];
    }

    /**
     * a translation plugin may load its locales up to `init`,
     * and a plugin registers its sources and its formatters by then
     *
     * @param \Closure(): array<mixed> $list
     */
    #[Test]
    #[DataProvider('earlyLists')]
    public function reportsAnEarlyListForItsMethod(
        \Closure $list,
        string $method,
    ): void {
        self::rewindBeforeInit();

        $errors = self::triggeredErrors(
            static fn() => self::assertSame([], $list()),
        );

        self::assertSame(
            ['Polunich\Zminna\Zminna::' . $method],
            array_column($this->reports->calls, 0),
        );
        self::assertSame([E_USER_NOTICE], array_column($errors, 'level'));
    }

    /**
     * each method that shows values, with the text or the data
     * that it gives back before the end of `init`
     *
     * @return iterable<string, array{\Closure(): mixed, mixed, string}>
     */
    public static function earlyReplacements(): iterable
    {
        $tag = InMemorySource::tag('quantity');

        yield 'of a text' => [
            static fn(): string => zminna()->replace($tag, TextKind::Html),
            $tag,
            'replace',
        ];
        yield 'of data' => [
            static fn(): mixed => zminna()->replace(
                [$tag, $tag],
                TextKind::PlainText,
            ),
            [$tag, $tag],
            'replace',
        ];
        yield 'of the placeholders of a text' => [
            static fn(): string => zminna()->replacePlaceholders(
                self::valuePlaceholder('quantity'),
                TextKind::Html,
            ),
            $tag,
            'replacePlaceholders',
        ];
        yield 'of the placeholders of data' => [
            static fn(): mixed => zminna()->replacePlaceholders(
                array_fill(0, 2, self::valuePlaceholder('quantity')),
                TextKind::PlainText,
            ),
            [$tag, $tag],
            'replacePlaceholders',
        ];
    }

    /**
     * no source may be read before the end of `init`, by which every plugin
     * and the theme have loaded: the text shows its tags,
     * and one report tells of all the strings of the data
     *
     * @param \Closure(): mixed $replace
     */
    #[Test]
    #[DataProvider('earlyReplacements')]
    public function reportsAnEarlyReplacementForItsMethod(
        \Closure $replace,
        mixed $given,
        string $method,
    ): void {
        self::rewindBeforeInit();
        $replaced = null;

        $errors = self::triggeredErrors(
            static function () use ($replace, &$replaced): void {
                $replaced = $replace();
            },
        );

        self::assertSame($given, $replaced);
        self::assertSame(
            ['Polunich\Zminna\Zminna::' . $method],
            array_column($this->reports->calls, 0),
        );
        self::assertSame([E_USER_NOTICE], array_column($errors, 'level'));
        self::assertSame([], $this->source->lookups);
    }

    private static function addLocales(): void
    {
        add_filter('get_available_languages', static fn(): array => ['uk']);
        add_filter(
            'zminna_locales',
            static fn(array $locales): array => [
                ...$locales,
                new SiteLocale(
                    Locale::fromIdentifier('de-DE'),
                    isTranslatedByWordPress: false,
                ),
            ],
        );
    }
}
