<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Tag\Domain;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Tag\Domain\Scanner\Scanner;
use Polunich\Zminna\Tag\Domain\Scanner\TagKind;
use Polunich\Zminna\Tag\Domain\Tag;
use Polunich\Zminna\Tag\Domain\Writer\Writer;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

/**
 * what WordPress does to the text of tags that authors save,
 * on which the grammar rests: it keeps a tag of plain words
 * and one that `Writer` wrote,
 * and rewrites the sequences that the grammar refuses
 */
final class GrammarTest extends WordPressTestCase
{
    /**
     * tags that the grammar accepts, self-closing and opening ones
     */
    private const TAGS = [
        '((zminna source=post id=616 meta=quantity /))',
        '((zminna source=post id=616 field=post_title /))',
        '((zminna source=comment id=5 field=comment_author_IP /))',
        '((zminna source=post id=616 meta=_ship_date /))',
        '((zminna meta=quantity id=616 source=post/))',
        '(( zminna source=post id=616 meta=quantity ))',
        '((zminna source=petstore/pet id=10 field=name /))',
        '((zminna source=my-plugin/pet-photo id=10/))',
        '((zminna source=shop2/item3 id=42 key=a.b-c_d /))',
        '((zminna&nbsp;source=post&nbsp;id=616&nbsp;meta=quantity&nbsp;/))',
        '((zminna source=post id=616 meta=ship date /))',
        '((zminna source=post id=616 format=date format_pattern=j F Y, H:i/))',
        "((zminna source=shop/office city=\u{041A}\u{0438}\u{0457}\u{0432} /))",
        '((zminna source=shop/office city=New York (US) id=1/2=3 /))',
    ];

    /**
     * values with the characters and the sequences
     * that WordPress or a browser takes for more than text
     */
    private const VALUES = [
        'quotes' => 'it\'s "a" `b`',
        'markup' => 'a <b>c</b> < d > e <!-- f',
        'ampersands' => 'AT&T & b',
        'shortcode' => '[gallery ids="1"] [[b]]',
        'backslashes' => 'j \d\e F \\\\ \\\'',
        'hyphens and dots' => 'a--b---c - d...',
        'product and trademark' => '1234x5678 (tm)',
        'the name of WordPress' => 'Wordpress and Wordpress',
        'percent-encoding' => 'a%2Fb%20c',
        'smileys' => 'a :) b ;-) 8O :smile:',
        'addresses' => 'a https://b.org/?c=d&e=f www.b.org c@b.org',
        'parentheses' => '((a)) b) (c /))',
        'equals signs' => 'a id=1 b=2 = c',
        'emoji' => "a \u{1F600}",
    ];

    /**
     * the closing tag without its optional spaces and with both
     */
    private const CLOSING_TAGS = ['((/zminna))', '(( /zminna ))'];

    /**
     * a block that renders its attribute `text` as text,
     * as a dynamic block of a plugin renders what an author gave it
     */
    private const BLOCK = 'zminna-test/text';

    /**
     * the roles whose posts WordPress filters differently:
     * kses filters what an author saves,
     * and what an editor saves only on a network,
     * where a super admin alone may post unfiltered HTML
     *
     * @return iterable<string, array{string}>
     */
    public static function roles(): iterable
    {
        yield 'author' => ['author'];
        yield 'editor' => ['editor'];
    }

    protected function setUp(): void
    {
        parent::setUp();
        register_block_type(self::BLOCK, [
            'attributes' => ['text' => ['type' => 'string']],
            'render_callback' => static fn(array $attributes): string
                => '<p>' . esc_html(
                    is_string($attributes['text'] ?? null)
                        ? $attributes['text']
                        : '',
                ) . '</p>',
        ]);
    }

    protected function tearDown(): void
    {
        unregister_block_type(self::BLOCK);
        parent::tearDown();
    }

    #[Test]
    #[DataProvider('roles')]
    public function keepsTheTagsThatItAcceptsInWhatAWriterSaves(
        string $role,
    ): void {
        self::assertAccepted();
        $text = implode(' and ', [...self::TAGS, ...self::CLOSING_TAGS]);

        $values = self::publishAs($role, [
            'title' => $text,
            'content' => $text,
            'excerpt' => $text,
        ]);

        foreach ([...self::TAGS, ...self::CLOSING_TAGS] as $tag) {
            foreach ($values as $place => $value) {
                self::assertStringContainsString($tag, $value, $place);
            }
        }
    }

    #[Test]
    #[DataProvider('roles')]
    public function keepsTheTagsThatItAcceptsInTheAttributeOfABlock(
        string $role,
    ): void {
        $texts = [...self::TAGS, ...self::CLOSING_TAGS];

        $values = self::publishAs($role, [
            'content' => implode('', array_map(self::block(...), $texts)),
        ]);

        self::assertSame(
            $texts,
            array_map(
                static fn(array $block): mixed => is_array($block['attrs'])
                    ? $block['attrs']['text'] ?? null
                    : null,
                parse_blocks($values['stored content']),
            ),
        );

        foreach ($texts as $text) {
            self::assertStringContainsString(
                self::stored($text),
                $values['stored content'],
            );
            self::assertStringContainsString(
                $text,
                $values['rendered content'],
            );
        }

        self::assertSame(
            array_map(self::stored(...), self::TAGS),
            array_map(
                static fn(Tag $tag): string => $tag->text(),
                (new Scanner())->tags($values['stored content']),
            ),
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function writtenValues(): iterable
    {
        foreach (self::roles() as $name => [$role]) {
            foreach (self::VALUES as $kind => $value) {
                yield "{$kind}, {$name}" => [$role, $value];
            }
        }
    }

    /**
     * code reads a tag also after the filters of WordPress,
     * as in a text that it keeps
     */
    #[Test]
    #[DataProvider('writtenValues')]
    public function readsAValueThatTheWriterWroteInEveryPlace(
        string $role,
        string $value,
    ): void {
        $tag = Writer::selfClosingTag('a', ['b' => $value, 'c' => '1']);

        $places = self::publishAs($role, [
            'title' => $tag,
            'content' => $tag . self::block($tag),
            'excerpt' => $tag,
        ]);

        foreach ($places as $place => $text) {
            self::assertSame(
                array_fill(
                    0,
                    str_ends_with($place, 'content') ? 2 : 1,
                    ['b' => $value, 'c' => '1'],
                ),
                self::argumentsIn($text),
                "{$place}: {$text}",
            );
        }
    }

    /**
     * each value as an author types it in the HTML of a post
     *
     * @return iterable<string, array{string, string, string}>
     */
    public static function typedValues(): iterable
    {
        $typedValues = [
            'quotes' => ['it\'s "a" `b`', 'it\'s "a" `b`'],
            'ampersands' => ['AT&T &amp; b', 'AT&T & b'],
            'signs of markup' => ['a &lt; b &gt; c > d', 'a < b > c > d'],
            'references' => ['&#091;a&#93; b&#061;c', '[a] b=c'],
            'hyphens, dots and a product' => ['a--b - c... 1x2', null],
            'smiley and an address' => ['a :) https://b.org/?c=d', null],
            'parentheses' => ['New York (US)', null],
        ];

        foreach (self::roles() as $name => [$role]) {
            foreach ($typedValues as $kind => [$typed, $value]) {
                yield "{$kind}, {$name}" => [$role, $typed, $value ?? $typed];
            }
        }
    }

    /**
     * the tags of a text are read before the filters of WordPress
     * that change its quotes, hyphens and dots
     */
    #[Test]
    #[DataProvider('typedValues')]
    public function readsAValueThatAnAuthorTypedInWhatWordPressStores(
        string $role,
        string $typed,
        string $value,
    ): void {
        $tag = "((zminna source=a b={$typed} c=1 /))";

        $places = self::publishAs($role, [
            'title' => $tag,
            'content' => $tag . self::block($tag),
            'excerpt' => $tag,
        ]);

        foreach (['title' => 1, 'content' => 2, 'excerpt' => 1] as $field => $count) {
            self::assertSame(
                array_fill(0, $count, ['b' => $value, 'c' => '1']),
                self::argumentsIn($places["stored {$field}"]),
                $places["stored {$field}"],
            );
        }
    }

    /**
     * each sequence that the grammar refuses, in a tag,
     * with what WordPress renders in its place
     * and fields in which it does
     *
     * @return iterable<string, array{string, string, list<string>}>
     */
    public static function refusedSequences(): iterable
    {
        $allPlaces = [
            'rendered title',
            'rendered content',
            'rendered excerpt',
        ];
        yield 'a product of numbers' => [
            '((zminna source=petstore/1234x5678 id=616 /))',
            '1234&#215;5678',
            $allPlaces,
        ];
        yield 'two hyphens' => [
            '((zminna source=petstore/ship--date id=616 /))',
            'ship&#8211;date',
            $allPlaces,
        ];
        yield 'Wordpress' => [
            '((zminna source=post id=616 meta=a Wordpress /))',
            'meta=a WordPress',
            ['rendered title'],
        ];
    }

    /**
     * @param list<string> $places
     */
    #[Test]
    #[DataProvider('refusedSequences')]
    public function rewritesTheSequencesThatItRefuses(
        string $tag,
        string $rendered,
        array $places,
    ): void {
        self::assertSame([], (new Scanner())->tags($tag));

        $values = self::publishAs('editor', [
            'title' => $tag,
            'content' => $tag,
            'excerpt' => $tag,
        ]);

        foreach ($places as $place) {
            self::assertStringContainsString(
                $rendered,
                $values[$place],
                $place,
            );
        }
    }

    #[Test]
    #[DataProvider('roles')]
    public function rewritesTwoHyphensInTheAttributeOfABlock(string $role): void
    {
        $tag = '((zminna source=petstore/pet--photo id=1 /))';

        $values = self::publishAs($role, ['content' => self::block($tag)]);

        self::assertStringContainsString(
            'petstore/pet\\u002d\\u002dphoto id=1',
            $values['stored content'],
        );
        self::assertStringNotContainsString($tag, $values['rendered content']);
        self::assertStringContainsString(
            'petstore/pet&#8211;photo id=1',
            $values['rendered content'],
        );
    }

    /**
     * each tag, a closing tag included, is one that the scanner finds whole
     */
    private static function assertAccepted(): void
    {
        $scanner = new Scanner();

        foreach (self::TAGS as $tag) {
            self::assertSame(
                [$tag],
                array_map(
                    static fn(Tag $found): string => $found->text(),
                    $scanner->tags($tag),
                ),
            );
        }

        foreach (self::CLOSING_TAGS as $closingTag) {
            self::assertSame(
                [TagKind::ClosingTag],
                $scanner->tokens($closingTag)->kinds,
            );
        }
    }

    /**
     * the arguments of each tag in the text
     *
     * @return list<array<string, string>>
     */
    private static function argumentsIn(string $text): array
    {
        return array_map(
            static fn(Tag $tag): array => $tag->arguments(),
            (new Scanner())->tags($text),
        );
    }

    /**
     * the text as the serializer of a block writes it in an attribute
     */
    private static function stored(string $text): string
    {
        return str_replace('&nbsp;', '\u0026nbsp;', $text);
    }

    /**
     * a block whose attribute `text` holds the text,
     * written as the block editor writes it
     */
    private static function block(string $text): string
    {
        return serialize_block([
            'blockName' => self::BLOCK,
            'attrs' => ['text' => $text],
            'innerBlocks' => [],
            'innerHTML' => '',
            'innerContent' => [],
        ]);
    }

    /**
     * publishes a post with the fields through the REST API
     * as a new user of the role,
     * and gives each field as stored and as rendered
     *
     * @param array<string, string> $fields
     *
     * @return array<string, string>
     */
    private static function publishAs(string $role, array $fields): array
    {
        wp_set_current_user(self::factory()->user->create(['role' => $role]));
        $request = new \WP_REST_Request('POST', '/wp/v2/posts');
        $request->set_body_params([...$fields, 'status' => 'publish']);
        $created = rest_do_request($request);
        self::assertSame(201, $created->get_status());
        $data = $created->get_data();
        self::assertIsArray($data);
        self::assertIsInt($data['id'] ?? null);
        $stored = get_post($data['id']);
        self::assertInstanceOf(\WP_Post::class, $stored);

        $read = rest_do_request("/wp/v2/posts/{$data['id']}")->get_data();
        self::assertIsArray($read);
        $values = [];

        foreach (['title', 'content', 'excerpt'] as $field) {
            $value = $stored->{"post_{$field}"};
            self::assertIsString($value);
            $values["stored {$field}"] = $value;
            $place = $read[$field] ?? null;
            self::assertIsArray($place);
            $rendered = $place['rendered'] ?? null;
            self::assertIsString($rendered);
            $values["rendered {$field}"] = $rendered;
        }

        return $values;
    }
}
