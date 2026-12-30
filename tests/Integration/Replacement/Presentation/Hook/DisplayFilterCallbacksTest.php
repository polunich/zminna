<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Replacement\Presentation\Hook;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\CompositionRoot;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\SiteLocale;
use Polunich\Zminna\Placeholder\Domain\Meaning;
use Polunich\Zminna\Placeholder\Domain\SiteTag;
use Polunich\Zminna\Replacement\Application\DisplayFilters;
use Polunich\Zminna\Replacement\Domain\DisplayFilter;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Replacement\Infrastructure\WordPressHooks;
use Polunich\Zminna\Replacement\Infrastructure\WordPressPostTitles;
use Polunich\Zminna\Replacement\Infrastructure\WordPressWrongUseReports;
use Polunich\Zminna\Replacement\Presentation\Hook\DisplayFilterCallbacks;
use Polunich\Zminna\Source\Application\Reading\Reader;
use Polunich\Zminna\Source\Application\Registry\Registry;
use Polunich\Zminna\Source\Domain\Description\Search;
use Polunich\Zminna\Source\Domain\Lookup\ArgumentSet;
use Polunich\Zminna\Source\Domain\Lookup\Reason;
use Polunich\Zminna\Tag\Domain\Scanner\Scanner;
use Polunich\Zminna\Tests\Integration\ActionSpy;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;
use Polunich\Zminna\Tests\Integration\Source\Application\ContextSource;
use Polunich\Zminna\Tests\Integration\Source\Application\FormatterSpy;
use Polunich\Zminna\Tests\Integration\Source\Application\InMemorySource;
use Polunich\Zminna\Tests\Integration\Source\Application\ShowingSource;
use Polunich\Zminna\Tests\Integration\Source\Application\SourceSpy;
use Polunich\Zminna\Tests\Integration\Source\Application\TypedSource;

/**
 * the text of the display filters:
 * by default the title, the content and the excerpt of posts,
 * and those that a site adds
 */
final class DisplayFilterCallbacksTest extends WordPressTestCase
{
    private const VALUES = [
        'quantity' => '12',
        'name' => 'rabbit 1',
        'markup' => '<b>cat 1 & "dog 1"</b>',
        'shortcode' => '[zminna_test_shortcode]',
        'tag' => '((zminna source=zminna-test/values key=quantity /))',
        'empty' => '',
        'script' => 'javascript:alert(1)',
        'breakout' => "');alert(1);//",
        'quoted' => '"a" -- b :)',
        'long' => 'a value of a key',
        'a' => 'one',
        'decimal' => '2.345',
        'b' => 'two',
        'c' => 'three',
        "price \"a\" & it's a=5 -- \u{0456} (US)" => 'city',
    ];

    /**
     * the values of the keys `shortcode` and `tag` as HTML holds them,
     * in which neither a shortcode nor a tag is found
     */
    private const SHORTCODE_HTML = '&#x5B;&#x7A;minna_test_shortcode&#x5D;';

    private const TAG_HTML
        = '((&#x7A;minna source=&#x7A;minna-test/values key=quantity /))';

    /**
     * a shortcode that shows whether it ran
     */
    private const SHORTCODE = 'zminna_test_shortcode';

    /**
     * a shortcode that renders its attribute `text` as an address,
     * as the title of the link and as its text,
     * each escaped for where it stands
     */
    private const LINK_SHORTCODE = 'zminna_test_link';

    /**
     * a shortcode that renders its attribute `text` in script,
     * escaped for it, and in the value of an attribute without quotes
     */
    private const SCRIPT_SHORTCODE = 'zminna_test_script';

    /**
     * a dynamic block that renders the text of an extension,
     * which it replaces through `zminna()` as HTML
     */
    private const EXTENSION_BLOCK = 'zminna-test/extension-text';

    /**
     * a dynamic block that renders its attribute `text` as text
     */
    private const TEXT_BLOCK = 'zminna-test/text';

    /**
     * a display filter of HTML and one of a plain text
     */
    private const HTML_FILTER = 'test_html_text';

    private const PLAIN_TEXT_FILTER = 'test_plain_text';

    /**
     * a dynamic block that renders tags through the filter of a plain text
     * and escapes what it returns,
     * as the code that outputs a plain text does
     */
    private const PLAIN_TEXT_BLOCK = 'zminna-test/plain-text';

    private InMemorySource $source;

    private ActionSpy $unresolvedTags;

    protected function setUp(): void
    {
        parent::setUp();

        add_filter(
            'zminna_display_filters',
            static fn(array $displayFilters): array => [
                ...$displayFilters,
                new DisplayFilter(self::HTML_FILTER, 10, TextKind::Html),
                new DisplayFilter(
                    self::PLAIN_TEXT_FILTER,
                    10,
                    TextKind::PlainText,
                ),
            ],
        );
        (new CompositionRoot())->compose();
        $this->source = new InMemorySource(self::VALUES);
        add_action(
            'zminna_register',
            function (Registry $registry): void {
                $registry->registerSource($this->source);
                $registry->registerSource(new TypedSource());
            },
        );
        $this->unresolvedTags = new ActionSpy();
        add_action(
            'zminna_tag_unresolved',
            $this->unresolvedTags->record(...),
            10,
            2,
        );
        add_shortcode(self::SHORTCODE, static fn(): string => 'ran');
        add_shortcode(
            self::LINK_SHORTCODE,
            static fn(array $attributes): string => sprintf(
                '<a href="%s" title="%s">%s</a>',
                esc_url(self::string($attributes['text'] ?? '')),
                esc_attr(self::string($attributes['text'] ?? '')),
                esc_html(self::string($attributes['text'] ?? '')),
            ),
        );
        add_shortcode(
            self::SCRIPT_SHORTCODE,
            static fn(array $attributes): string => sprintf(
                '<b onclick="go(\'%s\')" title=%s>x</b>',
                esc_js(self::string($attributes['text'] ?? '')),
                esc_attr(self::string($attributes['text'] ?? '')),
            ),
        );
        register_block_type(self::EXTENSION_BLOCK, [
            'render_callback' => static fn(): string => zminna()->replace(
                'extension ' . InMemorySource::tag('shortcode'),
                TextKind::Html,
            ),
        ]);
        register_block_type(self::PLAIN_TEXT_BLOCK, [
            'render_callback' => static fn(): string => '<p>' . esc_html(
                self::string(apply_filters(
                    self::PLAIN_TEXT_FILTER,
                    InMemorySource::tag('shortcode') . ' '
                        . InMemorySource::tag('markup'),
                )),
            ) . '</p>',
        ]);
        register_block_type(self::TEXT_BLOCK, [
            'render_callback' => static fn(array $attributes): string
                => '<p>' . esc_html(
                    is_string($attributes['text'] ?? null)
                        ? $attributes['text']
                        : '',
                ) . '</p>',
        ]);
        wp_set_current_user(
            self::factory()->user->create(['role' => 'editor']),
        );
    }

    protected function tearDown(): void
    {
        unregister_block_type(self::TEXT_BLOCK);
        unregister_block_type(self::PLAIN_TEXT_BLOCK);
        unregister_block_type(self::EXTENSION_BLOCK);
        remove_shortcode(self::SCRIPT_SHORTCODE);
        remove_shortcode(self::LINK_SHORTCODE);
        remove_shortcode(self::SHORTCODE);

        parent::tearDown();
    }

    #[Test]
    public function replacesTheTagsOfTheTitleTheContentAndTheExcerpt(): void
    {
        $post = self::publish([
            'post_title' => 't ' . InMemorySource::tag('quantity'),
            'post_content' => 'c ' . InMemorySource::tag('quantity'),
            'post_excerpt' => 'e ' . InMemorySource::tag('quantity'),
        ]);

        $GLOBALS['post'] = $post;
        setup_postdata($post);
        ob_start();
        the_content();
        self::assertSame("<p>c 12</p>\n", ob_get_clean());
        self::assertSame('t 12', get_the_title($post));
        self::assertSame('e 12', get_the_excerpt($post));
        self::assertSame(
            't 12',
            apply_filters('single_post_title', $post->post_title, $post),
        );
        self::assertSame([], $this->unresolvedTags->calls);
    }

    /**
     * a tag with a fallback is read at the priority of the display filter,
     * while it runs, a self-closing one at the end of the filter
     *
     * @return iterable<string, array{\Closure(int): string}>
     */
    public static function tagsOfAShowingSource(): iterable
    {
        yield 'self-closing tag' => [ShowingSource::tag(...)];
        yield 'tag with a fallback' => [
            static fn(int $id): string
                => ShowingSource::withFallback($id, 'none'),
        ];
    }

    /**
     * the title that a source shows goes to the source with its values,
     * and the value of the source is remembered with them
     *
     * @param \Closure(int): string $tagOf
     */
    #[Test]
    #[DataProvider('tagsOfAShowingSource')]
    public function showsTheValuesOfATitleThatASourceShows(
        \Closure $tagOf,
    ): void {
        self::registerSourceOfTitles();
        $titled = self::publish([
            'post_title' => 't ' . InMemorySource::tag('quantity'),
        ]);

        self::assertSame(
            "<p>c t 12</p>\n",
            apply_filters('the_content', 'c ' . $tagOf($titled->ID)),
        );
        self::assertSame(
            "<p>d t 12</p>\n",
            apply_filters('the_content', 'd ' . ShowingSource::tag($titled->ID)),
        );
    }

    /**
     * a source replaces the tags of its text through the service, as HTML
     *
     * @param \Closure(int): string $tagOf
     */
    #[Test]
    #[DataProvider('tagsOfAShowingSource')]
    public function showsTheValuesOfATextThatASourceReplaces(
        \Closure $tagOf,
    ): void {
        add_action(
            'zminna_register',
            static function (Registry $registry): void {
                $registry->registerSource(new ShowingSource(
                    static fn(): string => zminna()->replace(
                        's ' . InMemorySource::tag('quantity'),
                        TextKind::Html,
                    ),
                ));
            },
        );

        self::assertSame(
            "<p>c s 12</p>\n",
            apply_filters('the_content', 'c ' . $tagOf(1)),
        );
    }

    /**
     * code in a filter that keeps a text apart from what it returns
     * replaces its tags as a plain text
     */
    #[Test]
    public function givesAPlainTextTheValuesOfATitleInsideACall(): void
    {
        self::registerSourceOfTitles();
        $titled = self::publish([
            'post_title' => 't ' . InMemorySource::tag('quantity'),
        ]);
        $kept = [];
        add_filter(
            'the_content',
            static function (string $content) use (&$kept, $titled): string {
                $kept[] = zminna()->replace(
                    'k ' . ShowingSource::tag($titled->ID),
                    TextKind::PlainText,
                );

                return $content;
            },
            12,
        );

        apply_filters('the_content', 'c');

        self::assertSame(['k t 12'], $kept);
    }

    /**
     * a callback of the content runs a query and replaces a text:
     * that read takes the tags of the queried posts along,
     * while the call of the content is open
     */
    #[Test]
    public function showsTheValuesOfATitleToAReadOfAQueryInsideACall(): void
    {
        $shown = [];
        self::registerShowingSource(
            static function (int $id) use (&$shown): string {
                $shown[] = get_the_title($id);

                return end($shown);
            },
        );
        $titled = self::publish([
            'post_title' => 't ' . InMemorySource::tag('quantity'),
        ]);
        $listed = self::publish([
            'post_title' => 'l ' . ShowingSource::tag($titled->ID),
        ]);
        add_filter(
            'the_content',
            static function (string $content) use ($listed): string {
                $query = new \WP_Query(['p' => $listed->ID]);
                zminna()->replace(InMemorySource::tag('name'));
                self::assertCount(1, $query->posts);

                return $content;
            },
            8,
        );

        apply_filters('the_content', 'c');

        self::assertSame(['t 12'], $shown);
        self::assertSame('l t 12', get_the_title($listed));
    }

    /**
     * a site logs each tag without a value with the title of a post
     */
    #[Test]
    public function showsAListenerOfATagWithoutAValueATitleWithItsValues(
    ): void {
        $titled = self::publish([
            'post_title' => 't ' . InMemorySource::tag('quantity'),
        ]);
        $titles = [];
        add_action(
            'zminna_tag_unresolved',
            static function () use (&$titles, $titled): void {
                $titles[] = get_the_title($titled);
            },
        );

        apply_filters(
            'the_content',
            'c ' . InMemorySource::withFallback('missing', 'none'),
        );

        self::assertSame(['t 12'], $titles);
    }

    /**
     * the shorter of two placeholders ends the text,
     * where fewer bytes are left than the longer one has
     */
    #[Test]
    public function showsTheValueOfATagAtTheEndOfATextOnce(): void
    {
        $post = self::publish([
            'post_title' => 't ' . InMemorySource::tag('quantity') . ' '
                . InMemorySource::tag('a'),
        ]);

        self::assertSame('t 12 one', get_the_title($post));
    }

    /**
     * the argument `key` of the value `city` in the forms that posts hold
     *
     * @return iterable<string, array{string, string}>
     */
    public static function textsOfAnArgument(): iterable
    {
        $end = " -- \u{0456} (US)";
        $written = "price \"a\" &amp; it's a&#061;5{$end}";
        $saved = "price \"a\" &amp; it's a&amp;#061;5{$end}";
        $inAttribute = "price &quot;a&quot; &amp; it's a&#061;5{$end}";
        $tag = InMemorySource::tag(...);

        yield 'in the HTML of a paragraph' => [
            "<p>c {$tag($written)}</p>",
            '<p>c city</p>',
        ];
        yield 'as a visual editor saves it' => [
            "<p>c {$tag($saved)}</p>",
            '<p>c city</p>',
        ];
        yield 'without tags of paragraphs' => [
            "c {$tag($written)}",
            '<p>c city</p>',
        ];
        yield 'in the value of an attribute' => [
            "<p title=\"{$tag($inAttribute)}\">x</p>",
            '<p title="city">x</p>',
        ];
        yield 'in the attribute of a block' => [
            serialize_block([
                'blockName' => self::TEXT_BLOCK,
                'attrs' => ['text' => "c {$tag($written)}"],
                'innerBlocks' => [],
                'innerHTML' => '',
                'innerContent' => [],
            ]),
            '<p>c city</p>',
        ];
        yield 'of a tag with a fallback' => [
            '<p>c ' . InMemorySource::withFallback($written, 'none') . '</p>',
            '<p>c city</p>',
        ];
    }

    #[Test]
    #[DataProvider('textsOfAnArgument')]
    public function showsTheValueOfATagWhoseArgumentIsAnyText(
        string $text,
        string $content,
    ): void {
        $post = self::publish(['post_content' => $text]);

        self::assertSame($content, trim(self::content($post)));
    }

    #[Test]
    public function escapesAValueAsHtml(): void
    {
        $post = self::publish([
            'post_title' => 't ' . InMemorySource::tag('markup'),
        ]);

        self::assertSame(
            't &lt;b&gt;cat 1 &amp; &quot;dog 1&quot;&lt;/b&gt;',
            get_the_title($post),
        );
    }

    #[Test]
    public function keepsAValueFromTheFiltersThatFollow(): void
    {
        $post = self::publish([
            'post_content' => 'a ' . InMemorySource::tag('shortcode')
                . ' b ' . InMemorySource::tag('tag')
                . ' c ' . InMemorySource::tag('quoted'),
        ]);

        self::assertSame(
            '<p>a ' . self::SHORTCODE_HTML
                . ' b ' . self::TAG_HTML
                . " c &quot;a&quot; -- b :)</p>\n",
            self::content($post),
        );
    }

    #[Test]
    #[DataProvider('roles')]
    public function replacesTheTagsOfEveryWriterAndStoresNothing(
        string $role,
    ): void {
        wp_set_current_user(self::factory()->user->create(['role' => $role]));
        $fields = [
            'post_title' => 't ' . InMemorySource::tag('quantity'),
            'post_content' => 'c ' . InMemorySource::tag('quantity'),
            'post_excerpt' => 'e ' . InMemorySource::tag('quantity'),
        ];
        $post = self::post(self::factory()->post->create(
            array_map(wp_slash(...), $fields + ['post_status' => 'pending']),
        ));

        self::assertSame(
            array_values($fields),
            [$post->post_title, $post->post_content, $post->post_excerpt],
        );
        self::assertSame('t 12', get_the_title($post));
        self::assertSame("<p>c 12</p>\n", self::content($post));
        self::assertSame('e 12', get_the_excerpt($post));
        self::assertSame([], get_post_meta($post->ID));
    }

    /**
     * a role that may not publish and one that may
     *
     * @return iterable<string, array{string}>
     */
    public static function roles(): iterable
    {
        yield 'contributor' => ['contributor'];
        yield 'author' => ['author'];
    }

    #[Test]
    public function replacesATagWithoutAValueWithNothing(): void
    {
        $post = self::publish([
            'post_content' => 'c ' . InMemorySource::tag('missing'),
        ]);

        self::assertSame("<p>c </p>\n", self::content($post));
        self::assertEquals(
            [[InMemorySource::tag('missing'), Reason::ValueNotFound]],
            $this->unresolvedTags->calls,
        );
    }

    /**
     * WordPress keeps the name of a filter whose callback threw
     * among those that it applies,
     * though the page goes on once the error is caught
     */
    #[Test]
    public function showsTheValuesAfterACallThatAnErrorStopped(): void
    {
        $post = self::publish([
            'post_title' => 't ' . InMemorySource::tag('quantity'),
            'post_content' => 'c ' . InMemorySource::tag('quantity'),
        ]);
        self::stopOnce('the_content');

        self::catchStop(
            static fn() => apply_filters('the_content', $post->post_content),
        );

        self::assertSame('t 12', get_the_title($post));
        self::assertSame(
            "<p>c 12</p>\n",
            apply_filters('the_content', $post->post_content),
        );
    }

    /**
     * a callback of the content catches what a title inside it threw
     */
    #[Test]
    public function showsTheValuesOfATextAroundACallThatAnErrorStopped(): void
    {
        $post = self::publish([
            'post_title' => 't ' . InMemorySource::tag('quantity'),
            'post_content' => 'c ' . InMemorySource::tag('quantity'),
        ]);
        self::stopOnce('the_title');
        add_filter(
            'the_content',
            static function (string $content) use ($post): string {
                self::catchStop(static fn() => get_the_title($post));

                return $content . get_the_title($post);
            },
        );

        self::assertSame(
            "<p>c 12</p>\nt 12",
            apply_filters('the_content', $post->post_content),
        );
        self::assertSame('t 12', get_the_title($post));
    }

    /**
     * makes a callback of the filter throw in its next call
     */
    private static function stopOnce(string $filter): void
    {
        $stop = static function () use ($filter, &$stop): never {
            self::assertIsCallable($stop);
            remove_filter($filter, $stop);

            throw new \RuntimeException('stopped.');
        };
        add_filter($filter, $stop);
    }

    /**
     * checks that the callback of `stopOnce()` threw, and goes on
     */
    private static function catchStop(\Closure $call): void
    {
        try {
            $call();
        } catch (\RuntimeException $exception) {
            self::assertSame('stopped.', $exception->getMessage());

            return;
        }

        self::fail('no callback threw.');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function tagsWithoutAValue(): iterable
    {
        yield 'self-closing tag' => [InMemorySource::tag('missing')];
        yield 'tag with a fallback' => [
            InMemorySource::withFallback('missing', 'none'),
        ];
    }

    /**
     * a site that logs the tags without a value names the post by its title
     */
    #[Test]
    #[DataProvider('tagsWithoutAValue')]
    public function announcesATagOnceToAListenerThatShowsIt(string $tag): void
    {
        $post = self::publish(['post_title' => 't ' . $tag]);
        add_action(
            'zminna_tag_unresolved',
            static function () use ($post): void {
                get_the_title($post);
            },
        );

        get_the_title($post);

        self::assertCount(1, $this->unresolvedTags->calls);
    }

    /**
     * hooks that run where a text is set aside:
     * `zminna_keeps_tags` before the read of the tags that a fallback follows,
     * the others in that read
     *
     * @return iterable<string, array{string}>
     */
    public static function hooksWhereATextIsSetAside(): iterable
    {
        yield 'listener of the registration' => ['zminna_register'];
        yield 'callback of the page locale' => ['zminna_page_locale'];
        yield 'filter of a translation plugin' => ['wpml_current_language'];
        yield 'callback of the formatters' => ['zminna_formatters'];
        yield 'callback of the tags to keep' => ['zminna_keeps_tags'];
    }

    /**
     * a text that a callback of one of these hooks shows
     * is made for that callback, with its values,
     * also while the filter of another text runs
     */
    #[Test]
    #[DataProvider('hooksWhereATextIsSetAside')]
    public function showsTheValuesToACallbackOfAHookWhereATextIsSetAside(
        string $hook,
    ): void {
        $post = self::publish(
            ['post_title' => 't ' . InMemorySource::tag('quantity')],
        );
        $titles = [];
        add_filter(
            $hook,
            static function (mixed $given) use ($post, &$titles): mixed {
                $titles[] = get_the_title($post);

                return $given;
            },
        );

        apply_filters(
            'the_content',
            'c ' . InMemorySource::withFallback('quantity', 'none'),
        );

        self::assertSame(['t 12'], array_values(array_unique($titles)));
    }

    /**
     * a source is asked for more than its values:
     * for its name, the request data that it needs, its description
     * and the values that it suggests for an argument.
     * a text that the source shows in any of these answers
     * is made for the source, with its values,
     * also while a display filter runs
     */
    #[Test]
    public function showsTheValuesToASourceInEachAnswerThatItGives(): void
    {
        $post = self::publish(
            ['post_title' => 't ' . InMemorySource::tag('quantity')],
        );
        $source = new SourceSpy(static fn(): string => get_the_title($post));
        add_action(
            'zminna_register',
            static function (Registry $registry) use ($source): void {
                $registry->registerSource($source);
            },
        );
        add_filter(
            'the_content',
            static function (string $content): string {
                zminna()->sources();
                zminna()->suggestions(SourceSpy::NAME, new Search('id', 'o'));

                return $content;
            },
        );

        apply_filters('the_content', 'c ' . SourceSpy::tag());

        self::assertSame(
            [
                'description' => ['t 12'],
                'name' => ['t 12'],
                'requestDataKeys' => ['t 12'],
                'results' => ['t 12'],
                'suggestions' => ['t 12'],
            ],
            $source->distinctTexts(),
        );
    }

    /**
     * a formatter is asked for its name, its types and its description
     * before the text of a value
     */
    #[Test]
    public function showsTheValuesToAFormatterInEachAnswerThatItGives(): void
    {
        $post = self::publish(
            ['post_title' => 't ' . InMemorySource::tag('quantity')],
        );
        $formatter = new FormatterSpy(
            static fn(): string => get_the_title($post),
        );
        add_action(
            'zminna_register',
            static function (
                Registry $registry,
            ) use ($formatter): void {
                $registry->registerFormatter($formatter);
            },
        );

        $content = apply_filters(
            'the_content',
            'c ((zminna source=' . InMemorySource::NAME
                . ' key=name format=' . FormatterSpy::NAME . ' /))',
        );

        self::assertSame("<p>c f</p>\n", $content);
        self::assertSame(
            [
                'description' => ['t 12'],
                'format' => ['t 12'],
                'name' => ['t 12'],
                'types' => ['t 12'],
            ],
            $formatter->distinctTexts(),
        );
    }

    /**
     * a translation plugin is asked for the locales of the site
     * through the filters of WPML, which other plugins answer too
     */
    #[Test]
    public function showsTheValuesToATranslationPluginThatListsItsLocales(
    ): void {
        $post = self::publish(
            ['post_title' => 't ' . InMemorySource::tag('quantity')],
        );
        $titles = [];
        add_filter('wpml_current_language', static fn(): string => 'da');
        add_filter(
            'wpml_active_languages',
            static function () use ($post, &$titles): array {
                $titles[] = get_the_title($post);

                return ['da' => ['default_locale' => 'da_DK']];
            },
        );
        $locales = [];
        add_filter(
            'the_content',
            static function (string $content) use (&$locales): string {
                $locales = zminna()->locales();

                return $content;
            },
        );

        apply_filters('the_content', 'c');

        self::assertEquals(
            [new SiteLocale(
                Locale::fromIdentifier('da-DK'),
                isTranslatedByWordPress: true,
            )],
            $locales,
        );
        self::assertSame(['t 12'], array_values(array_unique($titles)));
    }

    /**
     * the filters through which WordPress asks plugins for its locale
     *
     * @return iterable<string, array{string}>
     */
    public static function filtersOfTheLocaleOfWordPress(): iterable
    {
        yield 'before WordPress determines it' => ['pre_determine_locale'];
        yield 'locale of the site' => ['locale'];
        yield 'after WordPress determines it' => ['determine_locale'];
    }

    /**
     * the read of a tag asks WordPress for its locale,
     * and a callback of a filter of that locale may show the tag too:
     * the read that the callback starts does not ask WordPress again,
     * so the callback never runs inside itself
     */
    #[Test]
    #[DataProvider('filtersOfTheLocaleOfWordPress')]
    public function doesNotAskWordPressAgainInAReadOfACallbackOfItsLocale(
        string $hook,
    ): void {
        $post = self::publish(
            ['post_title' => 't ' . InMemorySource::tag('quantity')],
        );
        $callback = new ShowingFilterSpy(
            static fn(): string => get_the_title($post),
        );
        add_filter($hook, $callback->filter(...));
        $title = null;

        self::triggeredErrors(
            static function () use ($post, &$title): void {
                $title = get_the_title($post);
            },
        );

        self::assertSame('t 12', $title);
        self::assertSame(1, $callback->greatestRunningCount);
    }

    /**
     * the tags whose values fall back to the locale of WordPress
     * in a locale that neither WordPress translates nor ICU holds,
     * each with the title that a post whose title is "t" and the tag shows
     *
     * @return iterable<string, array{string, string}>
     */
    public static function valuesThatFallBackToTheLocaleOfWordPress(): iterable
    {
        yield 'number' => [TypedSource::tag('number'), 't 1,234.5'];
        yield 'date' => [TypedSource::tag('date'), 't March 1, 2026'];
    }

    /**
     * the report of a value that falls back to the locale of WordPress
     * names the locale of the translations that WordPress gives.
     * having WordPress determine its locale there
     * would run the callbacks of its filters inside the read in progress,
     * where one that shows the same tag gets no value.
     * WordPress determines its locale itself for the first text
     * of the plugin that it translates in a request,
     * so the test reads the translations before
     */
    #[Test]
    #[DataProvider('valuesThatFallBackToTheLocaleOfWordPress')]
    public function doesNotAskWordPressForItsLocaleWhereAValueFallsBackToIt(
        string $tag,
        string $shownTitle,
    ): void {
        $post = self::publish(['post_title' => 't ' . $tag]);
        get_translations_for_domain('zminna');
        add_filter('zminna_page_locale', static fn(): string => 'arg');
        $callback = new ShowingFilterSpy(
            static fn(): string => get_the_title($post),
        );
        add_filter('determine_locale', $callback->filter(...));
        $title = null;

        self::triggeredErrors(
            static function () use ($post, &$title): void {
                $title = get_the_title($post);
            },
        );

        self::assertSame($shownTitle, $title);
        self::assertSame(
            [$shownTitle],
            array_values(array_unique($callback->texts)),
        );
        self::assertSame(1, $callback->greatestRunningCount);
    }

    /**
     * inside a filter of a text, WordPress is asked for its locale
     * in the read of a tag that a fallback follows.
     * the title that a callback of a filter of that locale shows meanwhile
     * is made for the callback: it holds the value, and never a placeholder
     */
    #[Test]
    #[DataProvider('filtersOfTheLocaleOfWordPress')]
    public function makesATextForACallbackOfTheLocaleOfWordPressInsideAFilter(
        string $hook,
    ): void {
        $post = self::publish(
            ['post_title' => 't ' . InMemorySource::tag('quantity')],
        );
        $callback = new ShowingFilterSpy(
            static fn(): string => get_the_title($post),
        );
        add_filter($hook, $callback->filter(...));

        self::triggeredErrors(
            static fn(): mixed => apply_filters(
                'the_content',
                'c ' . InMemorySource::withFallback('quantity', 'none'),
            ),
        );

        self::assertSame(
            ['t 12'],
            array_values(array_unique($callback->texts)),
        );
    }

    /**
     * a callback of the page locale that returns no locale is reported
     * while a filter of a text runs, and a plugin that logs the reports
     * writes the title of the post beside each: with its value
     */
    #[Test]
    public function showsTheValuesToAListenerOfAWrongUseReportInsideAFilter(
    ): void {
        $post = self::publish(
            ['post_title' => 't ' . InMemorySource::tag('quantity')],
        );
        add_filter('zminna_page_locale', '__return_null');
        $logged = [];
        add_action(
            'doing_it_wrong_run',
            static function () use ($post, &$logged): void {
                $logged[] = get_the_title($post);
            },
        );

        self::triggeredErrors(
            static fn(): mixed => apply_filters(
                'the_content',
                'c ' . InMemorySource::withFallback('quantity', 'none'),
            ),
        );

        self::assertSame(['t 12'], array_values(array_unique($logged)));
    }

    /**
     * the hooks by which WordPress tells of a mistake, of a switch
     * of its locale and of every hook, each with what makes it run
     *
     * @return iterable<string, array{
     *     0: string,
     *     1: \Closure(): mixed,
     *     2?: string,
     * }>
     */
    public static function hooksApartFromThePage(): iterable
    {
        yield 'a wrong use' => [
            'doing_it_wrong_run',
            static fn() => _doing_it_wrong('test_function', 'm.', '1.0.0'),
        ];
        yield 'a deprecated function' => [
            'deprecated_function_run',
            static fn() => _deprecated_function('test_function', '1.0.0'),
        ];
        yield 'a deprecated argument' => [
            'deprecated_argument_run',
            static fn() => _deprecated_argument('test_function', '1.0.0'),
        ];
        yield 'a deprecated hook' => [
            'deprecated_hook_run',
            static fn() => _deprecated_hook('test_hook', '1.0.0'),
        ];
        yield 'a deprecated file' => [
            'deprecated_file_included',
            static fn() => _deprecated_file('test.php', '1.0.0'),
        ];
        yield 'a deprecated class' => [
            'deprecated_class_run',
            static fn() => _deprecated_class('Test', '1.0.0'),
        ];
        yield 'a deprecated constructor' => [
            'deprecated_constructor_run',
            static fn() => _deprecated_constructor('Test', '1.0.0'),
        ];
        yield 'an error that WordPress triggers' => [
            'wp_trigger_error_run',
            static fn() => wp_trigger_error('test_function', 'm.'),
        ];
        yield 'an error that WordPress triggers or not' => [
            'wp_trigger_error_always_run',
            static fn() => wp_trigger_error('test_function', 'm.'),
            '7.0',
        ];
        $switchLocale = static function (): void {
            switch_to_locale('de_DE');
            restore_previous_locale();
        };

        yield 'a switch of the locale' => ['switch_locale', $switchLocale];
        yield 'a change of the locale' => ['change_locale', $switchLocale];
        yield 'the locale before a switch' => [
            'restore_previous_locale',
            $switchLocale,
        ];
        yield 'every hook' => [
            'all',
            static fn() => do_action('test_other'),
        ];
    }

    /**
     * a plugin that logs the calls of such a hook
     * writes the title of the post beside each,
     * while the filter of the content runs:
     * the log holds the value, never a placeholder
     *
     * @param \Closure(): mixed $run
     * @param string $wordPressVersion the version that has the hook
     */
    #[Test]
    #[DataProvider('hooksApartFromThePage')]
    public function showsTheValuesToACallbackOfAHookApartFromThePage(
        string $hook,
        \Closure $run,
        string $wordPressVersion = '6.5',
    ): void {
        self::skipBeforeWordPress($wordPressVersion);
        $post = self::publish(
            ['post_title' => 't ' . InMemorySource::tag('quantity')],
        );
        /** @var \ArrayObject<int, string> $logged */
        $logged = new \ArrayObject();
        // whether the content runs what the plugin logs
        $isLogged = new \ArrayObject([false]);
        add_filter(
            $hook,
            static function (
                mixed $given = null,
            ) use ($post, $isLogged, $logged): mixed {
                if ($isLogged[0] === true) {
                    // the title has hooks of its own, which `all` runs for
                    $isLogged[0] = false;
                    $logged->append(get_the_title($post));
                    $isLogged[0] = true;
                }

                return $given;
            },
        );
        add_filter(
            'the_content',
            static function (string $content) use ($run, $isLogged): string {
                $isLogged[0] = true;
                $run();
                $isLogged[0] = false;

                return $content;
            },
        );

        $content = null;
        self::triggeredErrors(static function () use (&$content): void {
            $content = apply_filters(
                'the_content',
                'c ' . InMemorySource::tag('quantity'),
            );
        });

        self::assertSame(
            ['t 12'],
            array_values(array_unique($logged->getArrayCopy())),
        );
        self::assertSame("<p>c 12</p>\n", $content);
    }

    /**
     * nothing tells where a text goes that a callback
     * of any other hook renders: it may go on into the page,
     * so it holds a placeholder, which the service replaces for a log
     */
    #[Test]
    public function showsNoValueToACallbackOfAnotherHookInsideAFilter(): void
    {
        $post = self::publish(
            ['post_title' => 't ' . InMemorySource::tag('quantity')],
        );
        $logged = [];
        add_action(
            'test_log',
            static function () use ($post, &$logged): void {
                $title = get_the_title($post);
                $logged[] = $title;
                $logged[] = zminna()->replacePlaceholders(
                    $title,
                    TextKind::PlainText,
                );
            },
        );
        add_filter(
            'the_content',
            static function (string $content): string {
                do_action('test_log');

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

    /**
     * the priorities of the filter of the content
     * right before those at which its tags and its values are put,
     * where WordPress has no callback of its own
     *
     * @return iterable<string, array{int}>
     */
    public static function prioritiesBeforeThoseOfTheReplacement(): iterable
    {
        yield 'before the tags are set aside' => [6];
        yield 'before the end of the call' => [PHP_INT_MAX - 1];
    }

    #[Test]
    #[DataProvider('prioritiesBeforeThoseOfTheReplacement')]
    public function replacesTheTagsAfterACallbackThatRemovedItself(
        int $priority,
    ): void {
        self::addCallbackThatRemovesItself('the_content', $priority);

        self::assertSame(
            "<p>c 12</p>\n",
            apply_filters(
                'the_content',
                'c ' . InMemorySource::tag('quantity'),
            ),
        );
    }

    /**
     * an author may type what only looks like a placeholder:
     * no tag stands behind it, so that a reader sees nothing in its place,
     * and the rest of the text shows as it does without it
     */
    #[Test]
    public function showsNothingOfAStringThatOnlyLooksLikeAPlaceholder(): void
    {
        $content = null;
        $errors = self::triggeredErrors(
            static function () use (&$content): void {
                $content = apply_filters(
                    'the_content',
                    'c ZmInNa0123456789abcdefghijZ and '
                        . InMemorySource::tag('quantity'),
                );
            },
        );

        self::assertSame("<p>c  and 12</p>\n", $content);
        self::assertCount(1, $errors);
    }

    /**
     * a source may give a text that it kept from a display filter,
     * as from a cache of its own
     */
    #[Test]
    public function showsTheValuesOfAKeptTextThatASourceGives(): void
    {
        $kept = 'v ' . self::valuePlaceholder('quantity');
        self::registerShowingSource(static fn(): string => $kept);

        self::assertSame(
            "<p>c v 12</p>\n",
            apply_filters('the_content', 'c ' . ShowingSource::tag(1)),
        );
    }

    /**
     * a value may happen to look like a placeholder,
     * as a code of a product does: no tag stands behind it either
     */
    #[Test]
    public function showsNothingOfAValueThatOnlyLooksLikeAPlaceholder(): void
    {
        self::registerShowingSource(
            static fn(): string => 'v ZmInNa0123456789abcdefghijZ',
        );
        $content = null;

        $errors = self::triggeredErrors(
            static function () use (&$content): void {
                $content = apply_filters(
                    'the_content',
                    'c ' . ShowingSource::tag(1),
                );
            },
        );

        self::assertSame("<p>c v </p>\n", $content);
        self::assertCount(1, $errors);
    }

    /**
     * a callback may bring a text to capitals, as a theme does for a title:
     * the placeholder then no longer tells its tag,
     * but the request that wrote it still recognizes it,
     * so that a reader sees nothing in its place
     */
    #[Test]
    public function showsNothingOfAPlaceholderThatACallbackBringsToCapitals(): void
    {
        add_filter(
            'the_content',
            static fn(mixed $content): string
                => strtoupper(self::string($content)),
            100,
        );
        $content = null;

        $errors = self::triggeredErrors(
            static function () use (&$content): void {
                $content = apply_filters(
                    'the_content',
                    'c ' . InMemorySource::tag('quantity'),
                );
            },
        );

        self::assertSame("<P>C </P>\n", $content);
        self::assertCount(1, $errors);
    }

    /**
     * an author may write a word that starts as a placeholder does:
     * no placeholder stands behind it, whatever its length and its numerals
     */
    #[Test]
    public function showsAWordOfAnAuthorThatStartsAsAPlaceholderInAnotherCase(): void
    {
        $content = null;

        $errors = self::triggeredErrors(
            static function () use (&$content): void {
                $content = apply_filters(
                    'the_content',
                    'c ZMINNA2026BLACKFRIDAY and zminna20261224release.zip '
                        . InMemorySource::tag('quantity'),
                );
            },
        );

        self::assertSame(
            "<p>c ZMINNA2026BLACKFRIDAY and zminna20261224release.zip 12</p>\n",
            $content,
        );
        self::assertSame([], $errors);
    }

    /**
     * a text that a source kept may hold the placeholder of the very tag
     * that the source answers: the read of the tag ends,
     * and the tag has no value inside its own
     */
    #[Test]
    public function endsAReadOfATagWhoseValueHoldsItsOwnPlaceholder(): void
    {
        $own = self::placeholders()->of(Meaning::value(new SiteTag(
            (new Scanner())->tags(ShowingSource::tag(1))[0],
            get_current_blog_id(),
        )));
        self::registerShowingSource(static fn(): string => "v {$own}");
        $content = null;

        $errors = self::triggeredErrors(
            static function () use (&$content): void {
                $content = apply_filters(
                    'the_content',
                    'c ' . ShowingSource::tag(1),
                );
            },
        );

        self::assertSame("<p>c v </p>\n", $content);
        self::assertCount(1, $errors);
        self::assertStringContainsString(
            'led to a read of the same tags',
            $errors[0]['message'],
        );
    }

    /**
     * a callback of a filter of a text may change a value
     * and announce the change, as a counter of views does
     */
    #[Test]
    public function showsTheValuesToAListenerOfAChangeInsideAFilter(): void
    {
        $post = self::publish([
            'post_title' => 't ' . InMemorySource::tag('quantity'),
            'post_content' => 'c ' . InMemorySource::tag('quantity'),
        ]);
        $titles = [];
        add_action(
            'zminna_values_changed',
            static function () use ($post, &$titles): void {
                $titles[] = get_the_title($post);
            },
        );
        add_filter(
            'the_content',
            static function (string $content): string {
                zminna()->announceChange(InMemorySource::NAME);

                return $content;
            },
        );

        self::content($post);

        self::assertSame(['t 12'], $titles);
    }

    /**
     * a page shows one tag without a value in two of its texts
     */
    #[Test]
    public function announcesATagWithoutAValueEachTimeThatItShows(): void
    {
        $post = self::publish(
            ['post_title' => 't ' . InMemorySource::tag('missing')],
        );

        get_the_title($post);
        get_the_title($post);

        self::assertCount(2, $this->unresolvedTags->calls);
    }

    #[Test]
    public function showsTheValueInPlaceOfATagAndItsFallback(): void
    {
        $post = self::publish([
            'post_title' => 't '
                . InMemorySource::withFallback('quantity', 'none'),
            'post_content' => 'c '
                . InMemorySource::withFallback('quantity', '<em>none</em>'),
        ]);

        self::assertSame('t 12', get_the_title($post));
        self::assertSame("<p>c 12</p>\n", self::content($post));
        self::assertSame([], $this->unresolvedTags->calls);
    }

    #[Test]
    public function showsTheFallbackOfATagWithoutAValue(): void
    {
        $post = self::publish([
            'post_title' => 't',
            'post_content' => 'c '
                . InMemorySource::withFallback('missing', '<em>none</em>'),
        ]);

        self::assertSame("<p>c <em>none</em></p>\n", self::content($post));
        self::assertEquals(
            [[InMemorySource::openingTag('missing'), Reason::ValueNotFound]],
            $this->unresolvedTags->calls,
        );
    }

    #[Test]
    #[RequiresPhpExtension('intl')]
    public function formatsATypedValueThroughTheFormatterOfItsType(): void
    {
        $post = self::publish([
            'post_title' => 't ' . TypedSource::tag('number') . ' '
                . TypedSource::tag('money'),
        ]);

        self::assertSame('t 1,234.5 $1,234.50', get_the_title($post));
    }

    /**
     * three formatters take the type of a date
     */
    #[Test]
    public function showsTheDayOfATypedDateUnlessTheTagNamesAFormatter(): void
    {
        $post = self::publish([
            'post_title' => TypedSource::tag('date') . ', '
                . TypedSource::tag('date', 'format=time') . ', '
                . TypedSource::tag('date', 'format=datetime'),
        ]);

        self::assertSame(
            'March 1, 2026, 12:00 pm, March 1, 2026 at 12:00 pm',
            get_the_title($post),
        );
    }

    #[Test]
    public function formatsATextThroughTheFormatterThatTheTagNames(): void
    {
        $post = self::publish([
            'post_title' => 't ((zminna source=' . InMemorySource::NAME
                . ' key=decimal format=number format_decimals=2 /))',
        ]);

        self::assertSame('t 2.35', get_the_title($post));
    }

    #[Test]
    public function showsTheFallbackOfATagWhoseFormatterIsNotRegistered(): void
    {
        $openingTag = '((zminna source=' . InMemorySource::NAME
            . ' key=quantity format=acme/none))';
        $post = self::publish([
            'post_title' => 't ' . $openingTag . 'none((/zminna))',
        ]);

        self::assertSame('t none', get_the_title($post));
        self::assertEquals(
            [[$openingTag, Reason::FormatterNotRegistered]],
            $this->unresolvedTags->calls,
        );
    }

    #[Test]
    public function showsTheFallbackOfATagWhoseTextTheFilterEmpties(): void
    {
        add_filter('zminna_value_text', static fn(): string => '');
        $post = self::publish([
            'post_title' => 't '
                . InMemorySource::withFallback('quantity', 'none'),
        ]);

        self::assertSame('t none', get_the_title($post));
    }

    #[Test]
    public function showsTheFallbackOfATagWithoutAValueInATitle(): void
    {
        $post = self::publish([
            'post_title' => 't '
                . InMemorySource::withFallback('missing', 'none'),
        ]);

        self::assertSame('t none', get_the_title($post));
        self::assertEquals(
            [[InMemorySource::openingTag('missing'), Reason::ValueNotFound]],
            $this->unresolvedTags->calls,
        );
    }

    /**
     * an empty value is a value: its tag is not announced as unresolved
     */
    #[Test]
    public function showsTheFallbackOfATagWhoseValueIsEmpty(): void
    {
        $post = self::publish([
            'post_content' => 'c '
                . InMemorySource::withFallback('empty', 'none') . ' '
                . InMemorySource::tag('empty') . 'x',
        ]);

        self::assertSame("<p>c none x</p>\n", self::content($post));
        self::assertSame([], $this->unresolvedTags->calls);
    }

    /**
     * a tag with an empty fallback shows what the self-closing tag shows
     */
    #[Test]
    public function showsNothingOfAnEmptyFallback(): void
    {
        $post = self::publish([
            'post_content' => 'a '
                . InMemorySource::withFallback('quantity', '')
                . ' b ' . InMemorySource::withFallback('missing', '') . ' c',
        ]);

        self::assertSame("<p>a 12 b  c</p>\n", self::content($post));
        self::assertEquals(
            [[InMemorySource::openingTag('missing'), Reason::ValueNotFound]],
            $this->unresolvedTags->calls,
        );
    }

    #[Test]
    public function replacesTheTagsOfAFallbackThatShows(): void
    {
        $post = self::publish([
            'post_content' => InMemorySource::withFallback(
                'missing',
                'q ' . InMemorySource::tag('quantity') . ' '
                    . InMemorySource::withFallback('name', 'n'),
            ),
        ]);

        self::assertSame("<p>q 12 rabbit 1</p>\n", self::content($post));
    }

    /**
     * a value hides the tags of its fallback, which report nothing
     */
    #[Test]
    public function showsNothingOfAFallbackThatAValueHides(): void
    {
        $post = self::publish([
            'post_content' => InMemorySource::withFallback(
                'quantity',
                InMemorySource::tag('missing')
                    . InMemorySource::withFallback('missing', 'x'),
            ),
        ]);

        self::assertSame("<p>12</p>\n", self::content($post));
        self::assertSame([], $this->unresolvedTags->calls);
    }

    #[Test]
    public function keepsATagWithoutAMatchingOneAsWritten(): void
    {
        $post = self::publish([
            'post_content' => 'a ((/zminna)) b '
                . InMemorySource::openingTag('quantity') . ' c',
        ]);

        self::assertSame(
            '<p>a ((/zminna)) b ' . InMemorySource::openingTag('quantity')
                . " c</p>\n",
            self::content($post),
        );
        self::assertSame([], $this->source->lookups);
    }

    /**
     * a fallback stays in one paragraph of the block editor:
     * the tags of two paragraphs stay as written
     */
    #[Test]
    public function pairsNoTagsOfTwoParagraphs(): void
    {
        $post = self::publish([
            'post_content' => '<!-- wp:paragraph --><p>'
                . InMemorySource::openingTag('quantity')
                . 'a</p><!-- /wp:paragraph -->'
                . '<!-- wp:paragraph --><p>b((/zminna))</p>'
                . '<!-- /wp:paragraph -->',
        ]);

        $content = self::content($post);

        self::assertStringContainsString(
            '>' . InMemorySource::openingTag('quantity') . 'a</p>',
            $content,
        );
        self::assertStringContainsString('>b((/zminna))</p>', $content);
    }

    #[Test]
    public function replacesATagAndItsFallbackInTheAttributeOfABlock(): void
    {
        $post = self::publish([
            'post_content' => self::textBlock(
                InMemorySource::withFallback('quantity', 'none'),
            ) . self::textBlock(
                InMemorySource::withFallback('missing', 'none'),
            ),
        ]);

        self::assertSame('<p>12</p><p>none</p>', self::content($post));
    }

    /**
     * the tags of two strings of the JSON of a block do not match,
     * since the fallback would hold the end of one string
     * and the start of the other
     */
    #[Test]
    public function pairsNoTagsOfTwoAttributesOfABlock(): void
    {
        $post = self::publish([
            'post_content' => '<!-- wp:' . self::TEXT_BLOCK . ' {"text":"'
                . InMemorySource::openingTag('quantity')
                . '","other":"((/zminna))"} /-->',
        ]);

        self::assertSame(
            '<p>' . InMemorySource::openingTag('quantity') . '</p>',
            self::content($post),
        );
    }

    #[Test]
    public function replacesATagAndItsFallbackInAnAttributeOfAnElement(): void
    {
        $post = self::publish([
            'post_content' => '<p title="'
                . InMemorySource::withFallback('quantity', 'none')
                . '" aria-label="'
                . InMemorySource::withFallback('missing', 'quantity')
                . '">x</p>',
        ]);

        $content = self::content($post);

        self::assertStringContainsString(' title="12"', $content);
        self::assertStringContainsString(' aria-label="quantity"', $content);
        self::assertStringNotContainsString('zminna', $content);
    }

    #[Test]
    public function keepsATagInAnAddressOrInCodeAsWritten(): void
    {
        $tag = InMemorySource::tag('script');
        $post = self::publish([
            'post_content' => "<p><a href=\"{$tag}\" title=\"{$tag}\">x</a></p>"
                . "<p style=\"background: url({$tag})\">y</p>",
        ]);

        $content = self::content($post);

        self::assertStringContainsString(" href=\"{$tag}\"", $content);
        self::assertStringContainsString("url({$tag})", $content);
        self::assertSame(1, substr_count($content, 'javascript:alert(1)'));
        self::assertStringContainsString(
            ' title="javascript:alert(1)"',
            $content,
        );
    }

    /**
     * a shortcode escapes the placeholder of a tag in its attribute,
     * not the value that takes its place at the end
     */
    #[Test]
    public function showsAValueThatAShortcodeRendersOnlyWhereItIsText(): void
    {
        $tag = InMemorySource::tag('script');
        $post = self::publish([
            'post_content' => '[' . self::LINK_SHORTCODE . " text=\"{$tag}\"]",
        ]);

        $content = self::content($post);

        self::assertStringContainsString(' href="http://"', $content);
        self::assertStringContainsString(
            ' title="javascript:alert(1)">javascript:alert(1)</a>',
            $content,
        );
    }

    #[Test]
    public function showsNoValueThatAShortcodeRendersInScript(): void
    {
        $tag = InMemorySource::tag('breakout');
        $post = self::publish([
            'post_content' => '[' . self::SCRIPT_SHORTCODE
                . " text=\"{$tag}\"]",
        ]);

        $content = self::content($post);

        self::assertStringContainsString(
            '<b onclick="go(\'\')" title=>x</b>',
            $content,
        );
        self::assertStringNotContainsString('alert', $content);
    }

    #[Test]
    public function reportsNoTagThatShowsNothingForItsPlace(): void
    {
        $tag = InMemorySource::tag('missing');
        $post = self::publish([
            'post_content' => '[' . self::SCRIPT_SHORTCODE
                . " text=\"{$tag}\"]",
        ]);

        self::content($post);

        self::assertSame([], $this->unresolvedTags->calls);
    }

    #[Test]
    public function keepsTheTagsAsWrittenBeforeInit(): void
    {
        $post = self::publish([
            'post_content' => 'c ' . InMemorySource::tag('quantity') . ' '
                . InMemorySource::withFallback('quantity', 'none'),
        ]);
        self::rewindBeforeInit();
        $reports = self::reportsOf('doing_it_wrong_run');

        $content = null;
        $errors = self::triggeredErrors(
            static function () use ($post, &$content): void {
                $content = self::content($post);
            },
        );

        self::assertSame(
            '<p>c ' . InMemorySource::tag('quantity') . ' '
                . InMemorySource::withFallback('quantity', 'none') . "</p>\n",
            $content,
        );
        self::assertSame([E_USER_NOTICE], array_column($errors, 'level'));
        self::assertSame(
            [DisplayFilterCallbacks::class . '::end'],
            array_column($reports->calls, 0),
        );
        self::assertSame([], $this->source->lookups);
    }

    #[Test]
    public function readsNoValueForAQueryBeforeInit(): void
    {
        self::publish(['post_content' => InMemorySource::tag('quantity')]);
        self::rewindBeforeInit();

        $errors = self::triggeredErrors(
            static fn() => new \WP_Query(['post_type' => 'post']),
        );

        self::assertSame([], $errors);
        self::assertSame([], $this->source->lookups);
    }

    /**
     * a callback between the ends of a call
     * reads serialized PHP that holds a tag,
     * since the placeholder of the tag is as long as the tag
     */
    #[Test]
    #[DataProvider('tagsOfSeveralLengths')]
    public function keepsSerializedTextReadableBetweenTheEndsOfACall(
        string $tag,
        string $pattern = '/\AZmInNa[0-9A-Za-z]+\z/',
    ): void {
        $post = self::publish([
            'post_content' => serialize(['label' => $tag]),
        ]);
        $read = null;
        add_filter(
            'the_content',
            static function (mixed $content) use (&$read): mixed {
                $read = unserialize(
                    self::string($content),
                    ['allowed_classes' => false],
                );

                return $content;
            },
            7,
        );

        self::content($post);

        $label = self::string(self::at($read, 'label'));
        self::assertMatchesRegularExpression($pattern, $label);
        self::assertSame(strlen($tag), strlen($label));
    }

    /**
     * @return array<string, array{0: string, 1?: string}>
     */
    public static function tagsOfSeveralLengths(): array
    {
        return [
            'shortest' => ['((zminna source=a/))'],
            'value' => [InMemorySource::tag('quantity')],
            'spaces' => [
                '(( zminna  source=' . InMemorySource::NAME . ' key=name /))',
            ],
            'longer' => [InMemorySource::tag('long')],
            'value that hides its fallback' => [
                InMemorySource::withFallback('quantity', 'none'),
            ],
            'fallback that shows' => [
                InMemorySource::withFallback('missing', 'none'),
                '/\AZmInNa[0-9A-Za-z]+none\z/',
            ],
        ];
    }

    /**
     * where WordPress counts characters and not words,
     * the automatic excerpt may cut the text inside a tag.
     * the tag then shows nothing, like one that the excerpt drops whole,
     * and its source is read only for a tag with a fallback,
     * whose value is read as the text is set aside
     *
     * @param list<string> $readKeys the keys that the source reads
     */
    #[Test]
    #[DataProvider('trimsByCharacters')]
    public function showsNothingOfATagThatATrimByCharactersCuts(
        string $content,
        int $length,
        ?string $more,
        string $excerpt,
        array $readKeys,
    ): void {
        $post = self::publish([
            'post_content' => $content,
            'post_excerpt' => '',
        ]);

        if ($more !== null) {
            add_filter('excerpt_more', static fn(): string => $more);
        }

        self::assertSame($excerpt, self::excerptOfCharacters($post, $length));
        self::assertSame($readKeys, array_merge(...$this->source->lookups));
        self::assertSame([], $this->unresolvedTags->calls);
    }

    /**
     * the tag of the quantity stands from the seventh character to the 57th
     *
     * @return array<string, array{string, int, ?string, string, list<string>}>
     */
    public static function trimsByCharacters(): array
    {
        $text = 'abcde ' . InMemorySource::tag('quantity') . ' fghij';
        $cut = 'abcde  [&hellip;]';

        return [
            'before the tag' => [$text, 6, null, $cut, []],
            'after its first character' => [$text, 7, null, $cut, []],
            'in its middle' => [$text, 23, null, $cut, []],
            'before its last character' => [$text, 56, null, $cut, []],
            'after the tag' => [
                $text,
                57,
                null,
                'abcde 12 [&hellip;]',
                ['quantity'],
            ],
            'whole text' => [$text, 70, null, 'abcde 12 fghij', ['quantity']],
            'second tag' => [
                'abcde ' . InMemorySource::tag('quantity') . ' '
                    . InMemorySource::tag('name') . ' x',
                70,
                null,
                'abcde 12  [&hellip;]',
                ['quantity'],
            ],
            'in a tag with its fallback, read as the text is set aside' => [
                'abcde ' . InMemorySource::withFallback('quantity', 'none')
                    . ' fghij',
                30,
                null,
                $cut,
                ['quantity'],
            ],
            'markup after the cut' => [
                $text,
                23,
                '<a href="#">more</a>',
                'abcde <a href="#">more</a>',
                [],
            ],
            'no tag' => ['abcdefghij', 5, null, 'abcde [&hellip;]', []],
        ];
    }

    #[Test]
    public function readsNoTagThatAFilterDropped(): void
    {
        $post = self::publish([
            'post_content' => str_repeat('word ', 60)
                . InMemorySource::tag('missing'),
            'post_excerpt' => '',
        ]);

        $excerpt = get_the_excerpt($post);

        self::assertStringNotContainsString('ZmInNa', $excerpt);
        self::assertSame([], $this->unresolvedTags->calls);
        self::assertSame([], $this->source->lookups);
    }

    #[Test]
    public function keepsTheTagsOfTheTextThatTheBlocksRender(): void
    {
        $post = self::publish([
            'post_content' => 'c ' . InMemorySource::tag('quantity')
                . "\n\n" . '<!-- wp:latest-comments'
                . ' {"displayExcerpt":true} /-->',
        ]);
        self::factory()->comment->create([
            'comment_post_ID' => $post->ID,
            'comment_content' => 'said ' . InMemorySource::tag('quantity'),
            'comment_approved' => '1',
        ]);

        $content = self::content($post);

        self::assertStringStartsWith("c 12\n", $content);
        self::assertStringContainsString(
            'said ' . InMemorySource::tag('quantity'),
            $content,
        );
    }

    /**
     * both blocks list the pages by their titles.
     * a navigation names a page with children
     * in the `aria-label` of the button of its submenu as well
     *
     * @return iterable<string, array{string}>
     */
    public static function blocksThatListPages(): iterable
    {
        yield 'page list' => ['<!-- wp:page-list /-->'];
        yield 'navigation' => [
            '<!-- wp:navigation --><!-- wp:page-list /--><!-- /wp:navigation -->',
        ];
    }

    #[Test]
    #[DataProvider('blocksThatListPages')]
    public function replacesTheTagsOfTheTitlesThatABlockLists(
        string $block,
    ): void {
        $page = self::publish([
            'post_type' => 'page',
            'post_title' => 'page ' . InMemorySource::tag('quantity'),
        ]);
        self::factory()->post->create([
            'post_type' => 'page',
            'post_title' => 'child ' . InMemorySource::tag('markup'),
            'post_parent' => $page->ID,
        ]);

        $html = do_blocks($block);

        self::assertStringContainsString('>page 12</a>', $html);
        self::assertStringContainsString(
            '>child &lt;b&gt;cat 1 &amp; &quot;dog 1&quot;&lt;/b&gt;</a>',
            $html,
        );
        self::assertStringNotContainsString('((zminna', $html);
        self::assertStringNotContainsString('ZmInNa', $html);
    }

    #[Test]
    public function replacesTheTagsOfTheTitlesInAListToChooseFrom(): void
    {
        self::publish([
            'post_type' => 'page',
            'post_title' => 'page ' . InMemorySource::tag('markup'),
        ]);

        self::assertStringContainsString(
            '>page &lt;b&gt;cat 1 &amp; &quot;dog 1&quot;&lt;/b&gt;</option>',
            wp_dropdown_pages(['echo' => false]),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function filtersThatRunShortcodesAfterBlocks(): iterable
    {
        yield 'content of a post' => ['the_content'];
        yield 'block widget' => ['widget_block_content'];
    }

    /**
     * WordPress runs the shortcodes of these texts after their blocks,
     * which show the titles of posts.
     * neither is a listed display filter here
     */
    #[Test]
    #[DataProvider('filtersThatRunShortcodesAfterBlocks')]
    public function runsNoValueOfATitleAsAShortcodeInTheTextOfAnUnlistedFilter(
        string $filter,
    ): void {
        remove_all_filters('the_title', 9);
        remove_all_filters('the_title', PHP_INT_MAX);
        remove_all_filters('the_content', 7);
        remove_all_filters($filter, PHP_INT_MIN);
        remove_all_filters($filter, PHP_INT_MAX);
        self::addHooksOf([
            new DisplayFilter('the_title', 9, TextKind::Html),
        ]);
        self::publish([
            'post_title' => 't ' . InMemorySource::tag('shortcode'),
        ]);

        $html = self::string(apply_filters(
            $filter,
            '<!-- wp:latest-posts {"postsToShow":1} /-->['
                . self::SHORTCODE . '] ' . InMemorySource::tag('quantity'),
        ));

        self::assertStringContainsString(
            '>t ' . self::SHORTCODE_HTML . '</a>',
            $html,
        );
        self::assertStringContainsString(
            'ran ' . InMemorySource::tag('quantity'),
            $html,
        );
    }

    /**
     * WordPress runs the shortcodes of the content after every callback
     * of a lower priority, also of one below that of the display filter
     */
    #[Test]
    public function runsNoValueOfATitleThatACallbackPutsBeforeTheContent(): void
    {
        $post = self::publish([
            'post_title' => 't ' . InMemorySource::tag('shortcode') . ' '
                . InMemorySource::tag('tag'),
        ]);
        add_filter(
            'the_content',
            static fn(mixed $content): string => get_the_title($post) . ' '
                . self::string($content),
            5,
        );

        self::assertSame(
            '<p>t ' . self::SHORTCODE_HTML . ' ' . self::TAG_HTML
                . " c 12</p>\n",
            apply_filters(
                'the_content',
                'c ' . InMemorySource::tag('quantity'),
            ),
        );
    }

    /**
     * the value of a tag belongs to the site of its text,
     * though the end of the outermost call, on another site, puts it back
     */
    #[Test]
    public function showsTheValuesOfATitleOfAnotherSiteOfANetwork(): void
    {
        self::skipWithoutNetwork();
        $siteId = self::factory()->blog->create();
        $namedId = self::publish(['post_title' => 'here'])->ID;
        $tag = "((zminna source=post id={$namedId} field=post_title /))";
        switch_to_blog($siteId);
        self::factory()->post->create(
            ['import_id' => $namedId, 'post_title' => 'there'],
        );
        $post = self::publish([
            'post_title' => "t {$tag} " . InMemorySource::tag('missing'),
        ]);
        restore_current_blog();
        add_filter(
            'the_content',
            static function (mixed $content) use ($siteId, $post): string {
                switch_to_blog($siteId);
                $title = get_the_title($post->ID);
                restore_current_blog();

                return self::string($content) . $title;
            },
            12,
        );

        self::assertSame(
            "<p>here </p>\nt there ",
            apply_filters('the_content', $tag . ' '),
        );
        self::assertCount(1, $this->unresolvedTags->calls);
    }

    /**
     * a tag whose fallback shows leaves a placeholder that stands for nothing,
     * so that the end of the content reads no tag of the other site
     */
    #[Test]
    public function showsAFallbackInATitleOfAnotherSiteOfANetwork(): void
    {
        self::skipWithoutNetwork();
        $siteId = self::factory()->blog->create();
        switch_to_blog($siteId);
        $post = self::publish([
            'post_title' => 't '
                . InMemorySource::withFallback('missing', 'none'),
        ]);
        restore_current_blog();
        add_filter(
            'the_content',
            static function (mixed $content) use ($siteId, $post): string {
                switch_to_blog($siteId);
                $title = get_the_title($post->ID);
                restore_current_blog();

                return self::string($content) . $title;
            },
            12,
        );

        self::assertSame(
            "<p>c</p>\nt none",
            apply_filters('the_content', 'c'),
        );
    }

    /**
     * a callback of the title may leave its site before the title ends:
     * the tag still takes its value from the site where the title started
     */
    #[Test]
    public function showsTheValueOfATitleOfAnotherSiteAfterASwitch(): void
    {
        self::skipWithoutNetwork();
        $siteId = self::factory()->blog->create();
        $id = self::publish(['post_title' => 'here'])->ID;
        $title = "t ((zminna source=post id={$id} field=post_name /))";
        switch_to_blog($siteId);
        self::factory()->post->create(
            ['import_id' => $id, 'post_name' => 'there', 'post_title' => $title],
        );
        restore_current_blog();
        $leave = static function (mixed $title): mixed {
            restore_current_blog();

            return $title;
        };
        add_filter(
            'the_content',
            static function (mixed $content) use ($siteId, $id, $leave): string {
                switch_to_blog($siteId);
                add_filter('the_title', $leave, 100);

                return self::string($content) . get_the_title($id);
            },
            12,
        );

        $content = apply_filters('the_content', 'c');
        remove_filter('the_title', $leave, 100);

        self::assertSame("<p>c</p>\nt there", $content);
        self::assertNotSame($siteId, get_current_blog_id());
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function prioritiesOfASwitch(): iterable
    {
        yield 'before the tags are set aside' => [5];
        yield 'after the tags are set aside' => [12];
    }

    /**
     * a callback may leave the site switched,
     * and the tags of the text still belong to the site of the text,
     * also one that a fallback follows
     */
    #[Test]
    #[DataProvider('prioritiesOfASwitch')]
    public function showsTheValuesOfTheSiteOfTheTextAfterASwitch(
        int $priority,
    ): void {
        self::skipWithoutNetwork();
        $siteId = self::factory()->blog->create();
        $id = self::publish(['post_title' => 'here'])->ID;
        switch_to_blog($siteId);
        self::factory()->post->create(
            ['import_id' => $id, 'post_title' => 'there'],
        );
        restore_current_blog();
        add_filter(
            'the_content',
            static function (mixed $content) use ($siteId): mixed {
                switch_to_blog($siteId);

                return $content;
            },
            $priority,
        );
        $arguments = "source=post id={$id} field=post_title";

        $content = apply_filters(
            'the_content',
            "((zminna {$arguments} /)) ((zminna {$arguments}))f((/zminna))",
        );
        $endId = get_current_blog_id();
        restore_current_blog();

        self::assertSame("<p>here here</p>\n", $content);
        self::assertSame($siteId, $endId);
    }

    /**
     * code may run the callbacks of a filter through its `WP_Hook`,
     * alone or while WordPress applies the same filter
     */
    #[Test]
    public function replacesTheTagsInACallOfTheHookItself(): void
    {
        $hook = self::at($GLOBALS, 'wp_filter', 'the_content');
        self::assertInstanceOf(\WP_Hook::class, $hook);
        $text = 'a ' . InMemorySource::tag('quantity');
        $inner = clone($hook);
        $contents = [$hook->apply_filters($text, [$text])];
        add_filter(
            'the_content',
            static function (mixed $content) use ($inner, $text): string {
                return self::string($content)
                    . self::string($inner->apply_filters($text, [$text]));
            },
            12,
        );

        $contents[] = apply_filters(
            'the_content',
            'b ' . InMemorySource::tag('name'),
        );

        self::assertSame(
            ["<p>a 12</p>\n", "<p>b rabbit 1</p>\n<p>a 12</p>\n"],
            $contents,
        );
    }

    /**
     * nothing tells the end of such a run,
     * which would leave placeholders in the text
     */
    #[Test]
    public function keepsTheTagsWhereCodeRunsTheCallbacksOneByOne(): void
    {
        $title = 't ' . InMemorySource::tag('quantity');
        $post = self::publish(['post_title' => $title]);

        self::assertSame(
            $title,
            self::runCallbacksOneByOne('the_title', $title, $post->ID),
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function filtersWhoseCallbacksAShortcodeRuns(): iterable
    {
        $tag = InMemorySource::tag('name');

        yield 'title' => ['the_title', "t {$tag}"];
        yield 'content' => ['the_content', "<p>t {$tag}</p>\n"];
    }

    /**
     * the end of the call around such a run still puts its own values back
     */
    #[Test]
    #[DataProvider('filtersWhoseCallbacksAShortcodeRuns')]
    public function keepsTheTagsWhereAShortcodeRunsTheCallbacksOneByOne(
        string $filter,
        string $shown,
    ): void {
        $post = self::publish(['post_title' => 'any']);
        add_shortcode(
            'zminna_test_run',
            static fn(): string => self::runCallbacksOneByOne(
                $filter,
                't ' . InMemorySource::tag('name'),
                $post->ID,
            ),
        );

        $content = apply_filters(
            'the_content',
            InMemorySource::tag('a') . '[zminna_test_run]'
                . InMemorySource::tag('b'),
        );
        remove_shortcode('zminna_test_run');

        self::assertSame("<p>one{$shown}two</p>\n", $content);
    }

    /**
     * a tool that measures or validates callbacks may wrap each of them,
     * as the validation of pages of the plugin AMP does
     */
    #[Test]
    public function showsTheValuesWhereOtherCodeWrapsEveryCallback(): void
    {
        $hook = self::at($GLOBALS, 'wp_filter', 'the_content');
        self::assertInstanceOf(\WP_Hook::class, $hook);

        foreach ($hook->callbacks as $priority => $callbacks) {
            self::assertIsArray($callbacks);

            foreach ($callbacks as $callback) {
                $function = self::at($callback, 'function');
                self::assertIsCallable($function);
                $hook->remove_filter('the_content', $function, $priority);
                $hook->add_filter(
                    'the_content',
                    static fn(mixed $text): mixed
                        => array_map($function, [$text])[0],
                    $priority,
                    1,
                );
            }
        }

        self::assertSame(
            "<p>c 12</p>\n",
            apply_filters(
                'the_content',
                'c ' . InMemorySource::tag('quantity'),
            ),
        );
    }

    /**
     * a plugin of a table of contents builds the `id` of a heading so
     */
    #[Test]
    public function keepsTheIdThatAPluginMakesOfAHeadingAtEachView(): void
    {
        $ids = [];
        add_filter(
            'the_content',
            static function (mixed $content) use (&$ids): mixed {
                $ids[] = sanitize_title(self::string($content));

                return $content;
            },
            100,
        );
        $text = '<h2>price ' . InMemorySource::tag('quantity') . '</h2>';

        $contents = [
            apply_filters('the_content', $text),
            apply_filters('the_content', $text),
        ];

        self::assertStringStartsWith('price-zminna', $ids[0]);
        self::assertSame([$ids[0], $ids[0]], $ids);
        self::assertSame(
            ["<h2>price 12</h2>\n", "<h2>price 12</h2>\n"],
            $contents,
        );
    }

    /**
     * @return iterable<string, array{\Closure(): null}>
     */
    public static function endsOfACallWithoutAText(): iterable
    {
        yield 'null' => [static fn(): null => null];
        yield 'exception' => [
            static fn() => throw new \RuntimeException('stopped.'),
        ];
    }

    /**
     * @param \Closure(): null $end
     */
    #[Test]
    #[DataProvider('endsOfACallWithoutAText')]
    public function keepsTheIdOfAHeadingAfterACallThatGivesNoText(
        \Closure $end,
    ): void {
        $seen = [];
        add_filter(
            'the_content',
            static function (mixed $content) use (&$seen): mixed {
                $seen[] = $content;

                return $content;
            },
            100,
        );
        $text = '<h2>price ' . InMemorySource::tag('quantity') . '</h2>';
        apply_filters('the_content', $text);
        add_filter('the_content', $end, 200);

        try {
            $ended = apply_filters('the_content', $text);
        } catch (\RuntimeException) {
            $ended = null;
        }

        remove_filter('the_content', $end, 200);
        $content = apply_filters('the_content', $text);

        self::assertNull($ended);
        self::assertStringContainsString('ZmInNa', self::string($seen[0]));
        self::assertSame([$seen[0], $seen[0], $seen[0]], $seen);
        self::assertSame("<h2>price 12</h2>\n", $content);
    }

    /**
     * the lightbox of the block Image shows the text of `alt`
     * that WordPress prints for the script of the block,
     * alone and in the label of the enlarged image,
     * which WordPress names `ariaLabel` or `customAriaLabel` by its version
     */
    #[Test]
    public function showsAValueInTheLightboxOfAnImage(): void
    {
        $post = self::publish([
            'post_content' => '<!-- wp:image {"lightbox":{"enabled":true}} -->'
                . '<figure class="wp-block-image"><img'
                . ' src="https://example.org/a.png" alt="photo '
                . InMemorySource::tag('markup') . ', '
                . InMemorySource::tag('missing') . '"/></figure>'
                . '<!-- /wp:image -->',
        ]);

        $content = self::content($post);

        self::assertStringContainsString(
            'alt="photo &lt;b&gt;cat 1 &amp; &quot;dog 1&quot;&lt;/b&gt;, "',
            $content,
        );
        $image = self::lightboxImage($content);
        self::assertSame(
            'photo <b>cat 1 & "dog 1"</b>, ',
            self::at($image, 'alt'),
        );
        self::assertIsArray($image);
        self::assertStringEndsWith(
            ': photo <b>cat 1 & "dog 1"</b>, ',
            self::string($image['customAriaLabel'] ?? $image['ariaLabel']),
        );
        self::assertStringNotContainsString(
            'ZmInNa',
            (string) wp_json_encode($image),
        );
    }

    /**
     * WordPress 6.7 to 6.9 name the label of the enlarged image `ariaLabel`
     * in the state of the store
     */
    #[Test]
    public function showsAValueInTheLabelOfTheLightboxBeforeWordPress70(): void
    {
        self::skipBeforeWordPress('6.7');
        add_filter(
            'the_content',
            static function (mixed $content): mixed {
                wp_interactivity_state('core/image', ['metadata' => [
                    'zminna-test' => [
                        'ariaLabel' => 'enlarge ' . self::string($content),
                    ],
                ]]);

                return $content;
            },
            20,
        );
        remove_filter('the_content', 'wpautop');

        apply_filters('the_content', 'a ' . InMemorySource::tag('quantity'));

        self::assertSame(
            'enlarge a 12',
            self::at(
                self::printedState('core/image'),
                'metadata',
                'zminna-test',
                'ariaLabel',
            ),
        );
    }

    /**
     * WordPress 6.5 and 6.6 keep the texts of the lightbox
     * in an attribute of the figure, as JSON, for the script,
     * beside the classes of the image, where no value shows
     */
    #[Test]
    public function showsAValueInTheContextOfTheLightboxOfAnImage(): void
    {
        $this->source = new InMemorySource(
            [...self::VALUES, 'json' => "\"a\\ 'b' &amp; <c>\n"],
        );
        add_filter(
            'the_content',
            static function (mixed $content): string {
                $context = [
                    'imgClassNames' => $content,
                    'ariaLabel' => 'enlarge ' . self::string($content),
                    'alt' => $content,
                ];
                $processor = new \WP_HTML_Tag_Processor('<figure></figure>');
                $processor->next_tag();
                $processor->set_attribute('data-wp-interactive', 'core/image');
                $processor->set_attribute(
                    'data-wp-context',
                    (string) wp_json_encode($context),
                );

                return $processor->get_updated_html();
            },
            20,
        );
        remove_filter('the_content', 'wpautop');

        $processor = new \WP_HTML_Tag_Processor(self::string(apply_filters(
            'the_content',
            'a ' . InMemorySource::tag('json') . InMemorySource::tag('missing')
                . ' b',
        )));

        $processor->next_tag();
        self::assertSame(
            [
                'imgClassNames' => 'a  b',
                'ariaLabel' => "enlarge a \"a\\ 'b' &amp; <c>\n b",
                'alt' => "a \"a\\ 'b' &amp; <c>\n b",
            ],
            json_decode(
                self::string($processor->get_attribute('data-wp-context')),
                true,
            ),
        );
    }

    /**
     * a quote of a value ends no attribute, whatever quotes it stands in
     */
    #[Test]
    public function keepsAValueInsideTheAttributeOfALightbox(): void
    {
        $this->source = new InMemorySource(
            ['quotes' => "a' onclick='b\" onclick=\"c"],
        );

        self::assertSame(
            '<b data-wp-interactive="core/image" data-wp-context=\''
                . '{"alt":"a\u0027 onclick=\u0027b\u0022 onclick=\u0022c"}\'>'
                . 'x</b>',
            zminna()->replace(
                '<b data-wp-interactive="core/image" data-wp-context=\''
                    . '{"alt":"' . InMemorySource::tag('quotes') . '"}\'>x</b>',
                TextKind::Html,
            ),
        );
    }

    /**
     * the script of the block Playlist takes the texts and the addresses
     * of its tracks from its state; an address shows no value,
     * and a tag in one is reported.
     * the HTML of the block holds neither the album of a track
     * nor the text of an image that the track does not have:
     * only the state shows their values
     */
    #[Test]
    public function showsAValueInAPlaylist(): void
    {
        self::skipBeforeWordPress('7.1');
        $post = self::publish([
            'post_content' => '<!-- wp:playlist -->'
                . '<figure class="wp-block-playlist"><ol>'
                . '<!-- wp:playlist-track '
                . '{"src":"https://example.org/a.mp3?'
                . InMemorySource::tag('quantity') . '","title":"song '
                . InMemorySource::tag('quoted') . '","artist":"a","album":"b"}'
                . ' /--><!-- wp:playlist-track '
                . '{"src":"https://example.org/b.mp3","title":"tune",'
                . '"artist":"band ' . InMemorySource::tag('decimal')
                . '","album":"album ' . InMemorySource::tag('name')
                . '","imageAlt":"cover ' . InMemorySource::tag('markup') . '"}'
                . ' /--></ol></figure><!-- /wp:playlist -->',
        ]);

        self::content($post);
        $state = null;
        $errors = self::triggeredErrors(
            static function () use (&$state): void {
                $state = self::printedState('core/playlist');
            },
        );

        self::assertSame([E_USER_NOTICE], array_column($errors, 'level'));
        $playlist = self::last(self::at($state, 'playlists'));
        $track = self::at($playlist, 'tracks', 'track-0');
        self::assertSame('song "a" -- b :)', self::at($track, 'title'));
        self::assertSame(
            'song "a" -- b :) by a from the album b',
            self::at($track, 'ariaLabel'),
        );
        self::assertSame(
            'https://example.org/a.mp3?',
            self::at($track, 'url'),
        );
        self::assertSame(
            [
                'url' => 'https://example.org/b.mp3',
                'title' => 'tune',
                'artist' => 'band 2.345',
                'album' => 'album rabbit 1',
                'image' => '',
                'imageAlt' => 'cover <b>cat 1 & "dog 1"</b>',
                'ariaLabel' => 'tune by band 2.345'
                    . ' from the album album rabbit 1',
            ],
            self::at($playlist, 'tracks', 'track-1'),
        );
    }

    #[Test]
    public function replacesTheTagsOfAFilterThatAPlaceTurnsOn(): void
    {
        self::assertSame(
            'h &lt;b&gt;cat 1 &amp; &quot;dog 1&quot;&lt;/b&gt;',
            apply_filters(
                self::HTML_FILTER,
                'h ' . InMemorySource::tag('markup'),
            ),
        );
    }

    /**
     * a plain text has no text sinks of HTML:
     * its values show as they are, in what would be an address too,
     * for the code that outputs the text to encode it for where it goes
     */
    #[Test]
    public function showsTheValuesOfAPlainTextAsTheyAre(): void
    {
        self::assertSame(
            'p <b>cat 1 & "dog 1"</b> <a href="12">',
            apply_filters(
                self::PLAIN_TEXT_FILTER,
                'p ' . InMemorySource::tag('markup') . ' <a href="'
                    . InMemorySource::tag('quantity') . '">',
            ),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function addedFilters(): iterable
    {
        yield 'HTML' => [self::HTML_FILTER];
        yield 'plain text' => [self::PLAIN_TEXT_FILTER];
    }

    /**
     * a callback before the priority of the display filter sees the tag,
     * and one after it sees a placeholder of the same length, never the value
     */
    #[Test]
    #[DataProvider('addedFilters')]
    public function keepsTheValuesFromTheCallbacksOfTheFilter(
        string $filter,
    ): void {
        $tag = InMemorySource::tag('quantity');
        $seen = [];
        $record = static function (string $text) use (&$seen): string {
            $seen[] = $text;

            return $text;
        };
        add_filter($filter, $record, 9);
        add_filter($filter, $record, 11);

        $text = apply_filters($filter, $tag);

        self::assertSame('12', $text);
        self::assertCount(2, $seen);
        self::assertSame($tag, $seen[0]);
        self::assertMatchesRegularExpression(
            '/\AZmInNa[0-9A-Za-z]+\z/',
            $seen[1],
        );
        self::assertSame(strlen($tag), strlen($seen[1]));
    }

    /**
     * the plain text that a block renders through its filter
     * becomes part of the content,
     * which puts its values back at its end, escaped as HTML:
     * the shortcodes of the content never run a value
     */
    #[Test]
    public function escapesTheValuesThatAPlainTextHandsToTheContent(
    ): void {
        $page = self::publish([
            'post_type' => 'page',
            'post_content' => '<!-- wp:' . self::PLAIN_TEXT_BLOCK . ' /-->',
        ]);

        $content = self::content($page);

        self::assertStringNotContainsString('ran', $content);
        self::assertStringContainsString(
            '<p>' . self::SHORTCODE_HTML
                . ' &lt;b&gt;cat 1 &amp; &quot;dog 1&quot;&lt;/b&gt;</p>',
            $content,
        );
    }

    /**
     * the HTML that a callback of a plain text renders into it
     * becomes part of the plain text,
     * whose values show as they are at its end,
     * for the code that outputs the plain text to encode it
     */
    #[Test]
    public function putsBackWhatHtmlHandsToAPlainTextAsItIs(): void
    {
        add_filter(
            self::PLAIN_TEXT_FILTER,
            static fn(string $text): string => $text . ' ' . self::string(
                apply_filters(self::HTML_FILTER, InMemorySource::tag('markup')),
            ),
            11,
        );

        self::assertSame(
            '12 <b>cat 1 & "dog 1"</b>',
            apply_filters(
                self::PLAIN_TEXT_FILTER,
                InMemorySource::tag('quantity'),
            ),
        );
    }

    /**
     * the display filter, and the key of the tag in the field
     * that it renders: the title of the post holds `a`,
     * its content `b` and its excerpt `c`
     *
     * @return iterable<string, array{string, string}>
     */
    public static function filtersOfFields(): iterable
    {
        yield 'title' => ['the_title', 'a'];
        yield 'title of a single post' => ['single_post_title', 'a'];
        yield 'content' => ['the_content', 'b'];
        yield 'excerpt' => ['get_the_excerpt', 'c'];
    }

    /**
     * no source runs for a field that no listed display filter renders,
     * since no replaced text shows it
     */
    #[Test]
    #[DataProvider('filtersOfFields')]
    public function readsOnlyTheFieldsOfQueriedPostsThatDisplayFiltersRender(
        string $filter,
        string $key,
    ): void {
        remove_all_filters('the_posts', PHP_INT_MAX);
        $reader = self::addHooksOf(
            [new DisplayFilter($filter, 9, TextKind::Html)],
        );
        $post = self::publish([
            'post_title' => InMemorySource::tag('a'),
            'post_content' => InMemorySource::tag('b'),
            'post_excerpt' => InMemorySource::tag('c'),
        ]);
        $query = new \WP_Query(['p' => $post->ID]);

        $reader->results(
            (new Scanner())->tags(InMemorySource::tag('first')),
        );

        self::assertCount(1, $query->posts);
        self::assertSame([['first', $key]], $this->source->lookups);
    }

    /**
     * a query may serve a page that shows no text of its posts
     */
    #[Test]
    public function readsNoSourceForQueriedPostsWhileNoValueIsShown(): void
    {
        $post = self::publish([
            'post_content' => InMemorySource::tag('a'),
        ]);

        $query = new \WP_Query(['p' => $post->ID]);

        self::assertCount(1, $query->posts);
        self::assertSame([], $this->source->lookups);
    }

    /**
     * a filter of the posts may add an object that is no post
     */
    #[Test]
    public function passesOverAnObjectAmongQueriedPostsThatIsNoPost(): void
    {
        $post = self::publish([
            'post_content' => InMemorySource::tag('a'),
        ]);
        $added = (object) ['post_content' => InMemorySource::tag('b')];
        add_filter(
            'the_posts',
            static fn(array $posts): array => [...$posts, $added],
            PHP_INT_MAX - 1,
        );
        $query = new \WP_Query(['p' => $post->ID]);

        zminna()->replace(InMemorySource::tag('first'));

        self::assertCount(2, $query->posts);
        self::assertSame([['first', 'a']], $this->source->lookups);
    }

    #[Test]
    public function passesOverThePostsOfAQueryThatIsGone(): void
    {
        $post = self::publish([
            'post_content' => InMemorySource::tag('a'),
        ]);
        new \WP_Query(['p' => $post->ID]);

        zminna()->replace(InMemorySource::tag('first'));

        self::assertSame([['first']], $this->source->lookups);
    }

    /**
     * a read is for the current site, whose objects its sources read
     */
    #[Test]
    public function readsTheTagsOfQueriedPostsOnTheirSiteAlone(): void
    {
        self::skipWithoutNetwork();
        $post = self::publish([
            'post_content' => InMemorySource::tag('a'),
        ]);
        $query = new \WP_Query(['p' => $post->ID]);
        switch_to_blog(self::factory()->blog->create());

        zminna()->replace(InMemorySource::tag('first'));
        restore_current_blog();
        zminna()->replace(InMemorySource::tag('second'));

        self::assertCount(1, $query->posts);
        self::assertSame(
            [['first'], ['second', 'a']],
            $this->source->lookups,
        );
    }

    #[Test]
    public function readsTheTagsOfTheQueriedPostsAtOnce(): void
    {
        $ids = array_map(
            static fn(string $path): int => self::publish([
                'post_content' => InMemorySource::tag($path),
            ])->ID,
            ['a', 'b', 'c'],
        );

        $query = new \WP_Query(['post__in' => $ids, 'orderby' => 'post__in']);
        $contents = array_map(
            static fn(\WP_Post $post): string => self::content($post),
            array_filter(
                $query->posts,
                static fn(mixed $post): bool => $post instanceof \WP_Post,
            ),
        );

        self::assertSame(
            ["<p>one</p>\n", "<p>two</p>\n", "<p>three</p>\n"],
            $contents,
        );
        self::assertSame([['a', 'b', 'c']], $this->source->lookups);
    }

    #[Test]
    public function readsTheTagsOfThePostsAfterACallbackThatRemovedItself(
    ): void {
        $ids = array_map(
            static fn(string $path): int => self::publish([
                'post_content' => InMemorySource::tag($path),
            ])->ID,
            ['a', 'b'],
        );
        self::addCallbackThatRemovesItself('the_posts', PHP_INT_MAX - 1);
        $query = new \WP_Query(['post__in' => $ids, 'orderby' => 'post__in']);

        zminna()->replace(InMemorySource::tag('first'));

        self::assertCount(2, $query->posts);
        self::assertSame([['first', 'a', 'b']], $this->source->lookups);
    }

    #[Test]
    public function readsAgainTheValuesThatASourceSaysChanged(): void
    {
        $post = self::publish([
            'post_content' => InMemorySource::tag('quantity'),
        ]);

        self::content($post);
        zminna()->announceChange(
            InMemorySource::NAME,
            [new ArgumentSet(['key' => 'quantity'])],
        );
        self::content($post);

        self::assertSame([['quantity'], ['quantity']], $this->source->lookups);
    }

    /**
     * a listener of the action of changed values reads the new values,
     * whatever its priority
     */
    #[Test]
    public function invalidatesChangedValuesBeforeEveryListener(): void
    {
        $post = self::publish([
            'post_content' => InMemorySource::tag('quantity'),
        ]);

        self::content($post);
        add_action(
            'zminna_values_changed',
            static fn(): string => self::content($post),
            PHP_INT_MIN,
        );
        zminna()->announceChange(
            InMemorySource::NAME,
            [new ArgumentSet(['key' => 'quantity'])],
        );

        self::assertSame([['quantity'], ['quantity']], $this->source->lookups);
    }

    #[Test]
    public function readsTheContentOfAnExcerptInsideTheContentOfAnotherPost(
    ): void {
        $outer = self::publish([
            'post_content' => 'a ' . InMemorySource::tag('quantity'),
        ]);
        $inner = self::publish([
            'post_content' => 'b ' . InMemorySource::tag('name'),
            'post_excerpt' => '',
        ]);
        add_filter(
            'the_content',
            static fn(mixed $content): mixed
                => doing_filter('get_the_excerpt')
                    ? $content
                    : self::string($content) . ' / ' . get_the_excerpt($inner),
            8,
        );

        self::assertSame("<p>a 12 / b rabbit 1</p>\n", self::content($outer));
    }

    /**
     * the rows of a query of a plugin hold the ID as a string
     */
    #[Test]
    public function replacesTheTagsOfATitleWhoseIdIsAString(): void
    {
        $title = 't ' . InMemorySource::tag('quantity');
        $post = self::publish(['post_title' => $title]);

        self::assertSame(
            't 12',
            apply_filters('the_title', $title, (string) $post->ID),
        );
    }

    #[Test]
    public function keepsATitleThatBelongsToNoPostWithATitle(): void
    {
        $GLOBALS['post'] = self::publish([
            'post_title' => 't ' . InMemorySource::tag('quantity'),
        ]);
        $itemId = self::factory()->post->create([
            'post_type' => 'nav_menu_item',
            'post_title' => '',
        ]);
        $title = 'term ' . InMemorySource::tag('quantity');

        self::assertSame($title, apply_filters('the_title', $title, $itemId));
        self::assertSame($title, apply_filters('the_title', $title, 0));
        self::assertSame($title, apply_filters('the_title', $title));
        self::assertSame(
            $title,
            apply_filters('single_post_title', $title, null),
        );
        self::assertSame($title, apply_filters('single_post_title', $title));
    }

    #[Test]
    public function keepsTheValuesOfAPostInsideAQueryLoopFromTheOuterFilters(
    ): void {
        self::publish([
            'post_title' => 't ' . InMemorySource::tag('shortcode'),
            'post_content' => 'c ' . InMemorySource::tag('shortcode'),
        ]);
        $page = self::publish([
            'post_type' => 'page',
            'post_content' => '<!-- wp:query {"queryId":1,"query":'
                . '{"perPage":1,"postType":"post","inherit":false}} -->'
                . '<!-- wp:post-template -->'
                . '<!-- wp:post-title /-->'
                . '<!-- wp:post-content /-->'
                . '<!-- /wp:post-template -->'
                . '<!-- /wp:query -->',
        ]);

        $content = self::content($page);

        self::assertStringNotContainsString('ran', $content);
        self::assertStringContainsString(
            't ' . self::SHORTCODE_HTML,
            $content,
        );
        self::assertStringContainsString(
            'c ' . self::SHORTCODE_HTML,
            $content,
        );
        self::assertStringNotContainsString('ZmInNa', $content);
    }

    #[Test]
    public function keepsTheValuesOfAnExtensionTextFromTheOuterFilters(): void
    {
        $page = self::publish([
            'post_type' => 'page',
            'post_content' => '<!-- wp:' . self::EXTENSION_BLOCK . ' /-->',
        ]);

        $content = self::content($page);

        self::assertStringNotContainsString('ran', $content);
        self::assertStringContainsString(
            'extension ' . self::SHORTCODE_HTML,
            $content,
        );
    }

    #[Test]
    public function keepsTheValuesOfAnExtensionTextInAKeptTitleFromItsFilters(
    ): void {
        foreach (['the_title', 'single_post_title'] as $filter) {
            add_filter(
                $filter,
                static fn(string $title): string
                    => zminna()->replace($title, TextKind::Html),
                9,
            );
        }

        $title = 'term ' . InMemorySource::tag('quoted');

        self::assertSame(
            'term &quot;a&quot; -- b :)',
            apply_filters('the_title', $title, 0),
        );
        self::assertSame(
            'term &quot;a&quot; -- b :)',
            apply_filters('single_post_title', $title, null),
        );
    }

    #[Test]
    public function replacesEveryTagOfAnExtensionText(): void
    {
        self::assertSame(
            'x 12 y ',
            zminna()->replace(
                'x ' . InMemorySource::tag('quantity')
                    . ' y ' . InMemorySource::tag('missing'),
                TextKind::Html,
            ),
        );
        self::assertEquals(
            [[InMemorySource::tag('missing'), Reason::ValueNotFound]],
            $this->unresolvedTags->calls,
        );
    }

    #[Test]
    public function putsBackTheValuesOfACallWhoseEndWasRemovedNoMore(): void
    {
        $post = self::publish([
            'post_title' => 't ' . InMemorySource::tag('quantity'),
        ]);
        add_filter(
            'the_content',
            static function (mixed $content): mixed {
                remove_all_filters('the_content', PHP_INT_MAX);

                return $content;
            },
            8,
        );
        apply_filters('the_content', InMemorySource::tag('quantity'));
        $title = null;
        add_action(
            'zminna_test_render',
            static function () use ($post, &$title): void {
                $title = get_the_title($post);
            },
        );

        do_action('zminna_test_render');

        self::assertSame('t 12', $title);
    }

    #[Test]
    public function putsBackWhatACallHandsToTheCallThatStoppedBeforeIt(): void
    {
        $hook = self::at($GLOBALS, 'wp_filter', 'the_content');
        self::assertInstanceOf(\WP_Hook::class, $hook);
        $ends = self::at($hook->callbacks, PHP_INT_MAX);
        self::assertIsArray($ends);
        add_filter(
            'the_content',
            static function (mixed $content): mixed {
                if ($content === 'stopped') {
                    remove_all_filters('the_content', PHP_INT_MAX);
                }

                return $content;
            },
            8,
        );
        apply_filters('the_content', 'stopped');

        foreach ($ends as $end) {
            $function = self::at($end, 'function');
            self::assertIsCallable($function);
            add_filter(
                'the_content',
                $function,
                PHP_INT_MAX,
                self::int(self::at($end, 'accepted_args')),
            );
        }

        add_filter(
            'the_content',
            static fn(mixed $content): string => self::string($content)
                . zminna()->replace(
                    'r ' . InMemorySource::tag('quantity'),
                    TextKind::Html,
                ),
            5,
        );

        self::assertSame(
            "<p>c r 12</p>\n",
            apply_filters('the_content', 'c '),
        );
    }

    /**
     * a title is replaced only where its post has one:
     * with the stored post, which has none,
     * the title of the autosave would stay as written
     */
    #[Test]
    public function showsTheValuesOfTheAutosaveInAPreview(): void
    {
        $post = self::publish([
            'post_title' => '',
            'post_content' => 'stored ' . InMemorySource::tag('quantity'),
        ]);
        _wp_put_post_revision([
            'post_title' => 'draft ' . InMemorySource::tag('name'),
            'post_content' => 'draft ' . InMemorySource::tag('name'),
        ] + $post->to_array(), true);

        $shown = _set_preview(self::post($post->ID));
        self::assertInstanceOf(\WP_Post::class, $shown);

        self::assertSame("<p>draft rabbit 1</p>\n", self::content($shown));
        self::assertSame('draft rabbit 1', get_the_title());
    }

    /**
     * a page of the site may dispatch a REST request
     * through `rest_do_request()` while it renders;
     * the context `edit` keeps the tags for a user who can edit posts,
     * whoever dispatches the request
     */
    #[Test]
    public function keepsTheTagsInARestRequestThatAPageDispatches(): void
    {
        $post = self::publish([
            'post_title' => 't ' . InMemorySource::tag('quantity'),
            'post_content' => 'c ' . InMemorySource::tag('quantity'),
            'post_excerpt' => 'e ' . InMemorySource::tag('quantity'),
        ]);
        $request = new \WP_REST_Request('GET', '/wp/v2/posts/' . $post->ID);
        $request->set_param('context', 'edit');

        $data = rest_do_request($request)->get_data();

        self::assertIsArray($data);
        self::assertSame(
            [
                'raw' => 't ' . InMemorySource::tag('quantity'),
                'rendered' => 't ' . InMemorySource::tag('quantity'),
            ],
            $data['title'] ?? null,
        );
        self::assertIsArray($data['content'] ?? null);
        self::assertSame(
            "<p>c " . InMemorySource::tag('quantity') . "</p>\n",
            $data['content']['rendered'] ?? null,
        );
        self::assertSame(
            'c ' . InMemorySource::tag('quantity'),
            $data['content']['raw'] ?? null,
        );
        self::assertIsArray($data['excerpt'] ?? null);
        self::assertSame(
            "<p>e " . InMemorySource::tag('quantity') . "</p>\n",
            $data['excerpt']['rendered'] ?? null,
        );
    }

    /**
     * a page of the site may dispatch a REST request
     * with a query of its own;
     * the values depend on the query of the request that the visitor made,
     * and on the locale that WordPress translates the response in
     */
    #[Test]
    public function givesASourceTheVisitorsQueryInARequestThatAPageDispatches(
    ): void {
        $query = $_GET;
        $_GET = ['status' => 'sold'];
        add_action(
            'zminna_register',
            static function (Registry $registry): void {
                $registry->registerSource(new ContextSource());
            },
        );
        add_filter('determine_locale', static fn(): string => 'de_DE');
        $post = self::publish(['post_title' => 't ' . ContextSource::TAG]);
        $request = new \WP_REST_Request('GET', '/wp/v2/posts/' . $post->ID);
        $request->set_query_params(['status' => 'draft']);

        try {
            $data = rest_do_request($request)->get_data();
        } finally {
            $_GET = $query;
        }

        self::assertSame('t sold de-DE', self::at($data, 'title', 'rendered'));
    }

    /**
     * a save in a batch answers in the context `edit`
     */
    #[Test]
    public function keepsTheTagsInABatchThatAPageDispatches(): void
    {
        $post = self::publish(['post_title' => 'old']);
        $request = new \WP_REST_Request('POST', '/batch/v1');
        $request->set_body_params(['requests' => [[
            'method' => 'PUT',
            'path' => '/wp/v2/posts/' . $post->ID,
            'body' => ['title' => 'new ' . InMemorySource::tag('quantity')],
        ]]]);

        $data = rest_do_request($request)->get_data();

        self::assertSame(
            'new ' . InMemorySource::tag('quantity'),
            self::at($data, 'responses', 0, 'body', 'title', 'rendered'),
        );
    }

    #[Test]
    public function showsTheValuesOfAnEmbeddedPost(): void
    {
        $post = self::publish([
            'post_title' => 't ' . InMemorySource::tag('quantity'),
        ]);
        $commentId = self::factory()->comment->create([
            'comment_post_ID' => $post->ID,
            'comment_approved' => '1',
        ]);
        $server = rest_get_server();

        $data = $server->response_to_data(
            rest_do_request(
                new \WP_REST_Request('GET', '/wp/v2/comments/' . $commentId),
            ),
            true,
        );

        self::assertSame(
            't 12',
            self::at($data, '_embedded', 'up', 0, 'title', 'rendered'),
        );
    }

    #[Test]
    public function showsTheValuesOfAPreloadedResponse(): void
    {
        $post = self::publish([
            'post_title' => 't ' . InMemorySource::tag('quantity'),
        ]);
        $path = '/wp/v2/posts/' . $post->ID;

        $preloaded = rest_preload_api_request([], $path);

        self::assertSame(
            't 12',
            self::at($preloaded, $path, 'body', 'title', 'rendered'),
        );
    }

    #[Test]
    public function showsTheValuesInAFeed(): void
    {
        $post = self::publish([
            'post_content' => 'c ' . InMemorySource::tag('quantity'),
        ]);
        $GLOBALS['post'] = $post;
        setup_postdata($post);

        self::assertSame("<p>c 12</p>\n", get_the_content_feed('rss2'));
    }

    #[Test]
    public function keepsTheTagsOfTheNameOfATermInAMenu(): void
    {
        $termIds = wp_insert_term(
            'order ' . InMemorySource::tag('quantity'),
            'category',
        );
        self::assertIsArray($termIds);
        $menuId = wp_create_nav_menu('main');
        self::assertIsInt($menuId);
        wp_update_nav_menu_item($menuId, 0, [
            'menu-item-type' => 'taxonomy',
            'menu-item-object' => 'category',
            'menu-item-object-id' => $termIds['term_id'],
            'menu-item-status' => 'publish',
        ]);

        $html = wp_nav_menu(['menu' => $menuId, 'echo' => false]);

        self::assertIsString($html);
        self::assertStringContainsString(
            '>order ' . InMemorySource::tag('quantity') . '<',
            $html,
        );
    }

    #[Test]
    public function keepsTheTagsOfTheHtmlOfAnEmbed(): void
    {
        add_filter(
            'pre_oembed_result',
            static fn(): string
                => '<p>other ' . InMemorySource::tag('quantity') . '</p>',
        );
        $post = self::publish([
            'post_content' => 'c ' . InMemorySource::tag('quantity')
                . "\n\nhttps://video.example/watch/1\n",
        ]);

        $content = self::content($post);

        self::assertStringContainsString('<p>c 12</p>', $content);
        self::assertStringContainsString(
            'other ' . InMemorySource::tag('quantity'),
            $content,
        );
    }

    /**
     * on a network, kses would decode the attribute
     */
    #[Test]
    public function keepsATagEscapedInTheJsonOfAnAttribute(): void
    {
        kses_remove_filters();
        $post = self::publish([
            'post_content' => '<!-- wp:' . self::TEXT_BLOCK
                . ' {"text":"\\u0028\\u0028zminna source=zminna-test/values'
                . ' key=quantity /))"}'
                . ' /-->',
        ]);

        self::assertSame(
            '<p>' . InMemorySource::tag('quantity') . '</p>',
            self::content($post),
        );
    }

    /**
     * adds the hooks of these display filters alone,
     * and gives the reader that reads the values of their tags
     *
     * @param list<DisplayFilter> $displayFilters
     */
    private static function addHooksOf(array $displayFilters): Reader
    {
        add_filter(
            'zminna_display_filters',
            static fn(): array => $displayFilters,
        );
        $reader = self::reader();
        (new DisplayFilterCallbacks(
            new DisplayFilters(
                new WordPressHooks(),
                new WordPressWrongUseReports(),
            ),
            self::replacer($reader),
            $reader,
            new WordPressPostTitles(),
            new WordPressWrongUseReports(),
        ))->addHooks();

        return $reader;
    }

    /**
     * registers a source that shows the title of the post of its ID
     */
    private static function registerSourceOfTitles(): void
    {
        self::registerShowingSource(get_the_title(...));
    }

    /**
     * registers a source that gives what the closure shows for an ID
     *
     * @param \Closure(int): string $shown
     */
    private static function registerShowingSource(\Closure $shown): void
    {
        add_action(
            'zminna_register',
            static function (Registry $registry) use ($shown): void {
                $registry->registerSource(new ShowingSource($shown));
            },
        );
    }

    /**
     * publishes a post with the fields, which are not slashed,
     * and reads it back
     *
     * @param array<string, string> $fields
     */
    private static function publish(array $fields): \WP_Post
    {
        return self::post(self::factory()->post->create(
            array_map(wp_slash(...), $fields + ['post_status' => 'publish']),
        ));
    }

    private static function post(int $id): \WP_Post
    {
        $post = get_post($id);
        self::assertInstanceOf(\WP_Post::class, $post);

        return $post;
    }

    /**
     * a block of `TEXT_BLOCK` whose attribute `text` holds the text;
     * the text must hold no character that the serializer of a block escapes
     */
    private static function textBlock(string $text): string
    {
        return '<!-- wp:' . self::TEXT_BLOCK . ' {"text":"' . $text . '"} /-->';
    }

    /**
     * the automatic excerpt of the post,
     * trimmed after the number of characters
     * as WordPress trims it in a locale where it does not count words
     */
    private static function excerptOfCharacters(
        \WP_Post $post,
        int $length,
    ): string {
        $locale = $GLOBALS['wp_locale'];
        self::assertInstanceOf(\WP_Locale::class, $locale);
        $type = $locale->word_count_type;
        $locale->word_count_type = 'characters_excluding_spaces';
        $excerptLength = static fn(): int => $length;
        add_filter('excerpt_length', $excerptLength);

        try {
            return get_the_excerpt($post);
        } finally {
            remove_filter('excerpt_length', $excerptLength);
            $locale->word_count_type = $type;
        }
    }

    /**
     * what the callbacks of the filter make of the text
     * when code calls each of them itself
     */
    private static function runCallbacksOneByOne(
        string $filter,
        string $text,
        int $postId,
    ): string {
        $hook = self::at($GLOBALS, 'wp_filter', $filter);
        self::assertInstanceOf(\WP_Hook::class, $hook);

        foreach ($hook->callbacks as $callbacks) {
            self::assertIsArray($callbacks);

            foreach ($callbacks as $callback) {
                $function = self::at($callback, 'function');
                self::assertIsCallable($function);
                $text = $function(...array_slice(
                    [$text, $postId],
                    0,
                    self::int(self::at($callback, 'accepted_args')),
                ));
            }
        }

        return self::string($text);
    }

    /**
     * what the script of the lightbox gets for the block Image
     * of the content: from the state of the store,
     * or before WordPress 6.7 from the context of the figure
     */
    private static function lightboxImage(string $content): mixed
    {
        if (is_wp_version_compatible('6.7')) {
            return self::last(
                self::at(self::printedState('core/image'), 'metadata'),
            );
        }

        $processor = new \WP_HTML_Tag_Processor($content);
        $processor->next_tag(['tag_name' => 'figure']);

        return json_decode(
            self::string($processor->get_attribute('data-wp-context')),
            true,
        );
    }

    /**
     * the state of the store as WordPress prints it for the scripts
     * of blocks since its version 6.7
     */
    private static function printedState(string $store): mixed
    {
        return self::at(
            apply_filters('script_module_data_@wordpress/interactivity', []),
            'state',
            $store,
        );
    }

    /**
     * the content of the post,
     * rendered as `the_content()` renders the content of the global post
     */
    private static function content(\WP_Post $post): string
    {
        $GLOBALS['post'] = $post;
        setup_postdata($post);

        return self::string(apply_filters('the_content', get_the_content()));
    }

    private static function last(mixed $data): mixed
    {
        self::assertIsArray($data);

        return end($data);
    }

    /**
     * the value under the keys, one level each, which must all exist
     */
    private static function at(mixed $data, int|string ...$keys): mixed
    {
        foreach ($keys as $key) {
            self::assertIsArray($data);
            self::assertArrayHasKey($key, $data);
            $data = $data[$key];
        }

        return $data;
    }

    private static function int(mixed $value): int
    {
        self::assertIsInt($value);

        return $value;
    }

    private static function string(mixed $value): string
    {
        self::assertIsString($value);

        return $value;
    }
}
