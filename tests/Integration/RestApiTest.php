<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use Polunich\WpJsonApi\Testing\JsonApiAssertions;
use Polunich\Zminna\CompositionRoot;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\SiteLocale;
use Polunich\Zminna\RestApi;
use Polunich\Zminna\Source\Application\Registry\Registry;
use Polunich\Zminna\Source\Domain\Lookup\ArgumentSet;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;
use Polunich\Zminna\Tests\Integration\Source\Application\InMemorySource;
use Polunich\Zminna\Tests\Integration\Source\Application\PetSource;
use Polunich\Zminna\Tests\Integration\Source\Application\VenueSource;

/**
 * the routes of the REST API over the objects
 * that the callbacks of the hooks share,
 * each request served as WordPress serves it
 * and its response checked against the committed contract
 */
final class RestApiTest extends WordPressTestCase
{
    use JsonApiAssertions;

    private const CONTRACT = __DIR__ . '/../../documentation/openapi.json';

    private const MEDIA_TYPE = 'application/vnd.api+json';

    /**
     * the entries of `$_SERVER` and the body that a request sets,
     * with their values before the test, or null where unset
     *
     * @var array<string, mixed>
     */
    private array $before = [];

    private InMemorySource $source;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['REQUEST_METHOD', 'HTTP_ACCEPT', 'CONTENT_TYPE'] as $key) {
            $this->before[$key] = $_SERVER[$key] ?? null;
        }

        $this->before['HTTP_RAW_POST_DATA']
            = $GLOBALS['HTTP_RAW_POST_DATA'] ?? null;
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
                $registry->registerSource(new PetSource());
            },
        );
        add_filter(
            'wp_rest_server_class',
            static fn(): string => RecordingServer::class,
        );
        wp_set_current_user(
            self::factory()->user->create(['role' => 'editor']),
        );
    }

    protected function tearDown(): void
    {
        $GLOBALS['HTTP_RAW_POST_DATA'] = $this->before['HTTP_RAW_POST_DATA'];
        unset($this->before['HTTP_RAW_POST_DATA']);

        foreach ($this->before as $key => $value) {
            if ($value === null) {
                unset($_SERVER[$key]);
            } else {
                $_SERVER[$key] = $value;
            }
        }

        parent::tearDown();
    }

    #[Test]
    public function carriesTheVersionOfThePlugin(): void
    {
        $contract = json_decode(
            RestApi::define()->build()->openApiJson(),
            true,
        );
        self::assertIsArray($contract);
        self::assertIsArray($contract['info']);

        self::assertSame(
            get_file_data(
                dirname(__DIR__, 2) . '/zminna.php',
                ['version' => 'Version'],
            )['version'],
            $contract['info']['version'],
        );
    }

    /**
     * the built-in sources first, then the custom ones
     */
    #[Test]
    public function listsTheSources(): void
    {
        $meta = $this->meta($this->served('GET', '/sources'));

        self::assertSame(
            [
                'post',
                'term',
                'comment',
                'user',
                InMemorySource::NAME,
                VenueSource::NAME,
                PetSource::NAME,
            ],
            array_column(self::listOf($meta['sources']), 'name'),
        );
    }

    /**
     * an editor builds the form of a tag from what the entry says
     */
    #[Test]
    public function describesASourceInFull(): void
    {
        $meta = $this->meta($this->served('GET', '/sources'));

        self::assertSame(
            [
                'name' => PetSource::NAME,
                'description' => [
                    'label' => 'pet',
                    'parameters' => [
                        [
                            'name' => 'id',
                            'label' => 'pet ID',
                            'choices' => null,
                        ],
                        [
                            'name' => 'field',
                            'label' => 'field of the pet',
                            'choices' => [
                                [
                                    'value' => 'name',
                                    'label' => 'name of the pet',
                                ],
                                [
                                    'value' => 'price',
                                    'label' => 'price in the shop',
                                ],
                            ],
                        ],
                    ],
                    'parameterSets' => [
                        ['required' => ['id'], 'optional' => ['field']],
                    ],
                ],
                'requestDataKeys' => ['status'],
                'isSearchable' => true,
            ],
            self::entry($meta['sources'], PetSource::NAME),
        );
    }

    #[Test]
    public function givesNullForTheDescriptionOfASourceWithoutOne(): void
    {
        $meta = $this->meta($this->served('GET', '/sources'));

        self::assertSame(
            [
                'name' => InMemorySource::NAME,
                'description' => null,
                'requestDataKeys' => [],
                'isSearchable' => false,
            ],
            self::entry($meta['sources'], InMemorySource::NAME),
        );
    }

    #[Test]
    public function listsTheFormatters(): void
    {
        $meta = $this->meta($this->served('GET', '/formatters'));

        self::assertSame(
            ['number', 'date', 'time', 'datetime', 'currency'],
            array_column(self::listOf($meta['formatters']), 'name'),
        );
        self::assertSame(
            [
                'name' => 'number',
                'description' => [
                    'label' => 'number',
                    'parameters' => [
                        [
                            'name' => 'decimals',
                            'label' => 'digits after the decimal separator',
                            'choices' => null,
                        ],
                        [
                            'name' => 'rounding_mode',
                            'label' => 'rounding of a half',
                            'choices' => [
                                [
                                    'value' => 'half_away_from_zero',
                                    'label' => 'away from zero',
                                ],
                                [
                                    'value' => 'half_towards_zero',
                                    'label' => 'toward zero',
                                ],
                                [
                                    'value' => 'half_even',
                                    'label' => 'to an even digit',
                                ],
                                [
                                    'value' => 'half_odd',
                                    'label' => 'to an odd digit',
                                ],
                            ],
                        ],
                    ],
                    'parameterSets' => [],
                ],
            ],
            self::entry($meta['formatters'], 'number'),
        );
    }

    /**
     * without a translation plugin, the locale of the site
     * and the installed core translations,
     * as the filter of the locales leaves them
     */
    #[Test]
    public function listsTheLocalesOfTheSite(): void
    {
        add_filter('get_available_languages', static fn(): array => ['uk']);
        add_filter(
            'zminna_locales',
            static fn(array $locales): array => [
                ...$locales,
                new SiteLocale(
                    Locale::fromIdentifier('pt-PT-ao1990'),
                    isTranslatedByWordPress: false,
                ),
            ],
        );

        self::assertSame(
            ['locales' => [
                [
                    'identifiers' => [
                        'bcp47' => 'en-US',
                        'cldr' => 'en_US',
                        'wordpress' => 'en_US',
                    ],
                    'isTranslatedByWordPress' => true,
                ],
                [
                    'identifiers' => [
                        'bcp47' => 'uk',
                        'cldr' => 'uk',
                        'wordpress' => 'uk',
                    ],
                    'isTranslatedByWordPress' => true,
                ],
                [
                    'identifiers' => [
                        'bcp47' => 'pt-PT-ao1990',
                        'cldr' => 'pt_PT_ao1990',
                        'wordpress' => 'pt_PT_ao90',
                    ],
                    'isTranslatedByWordPress' => false,
                ],
            ]],
            $this->meta($this->served('GET', '/locales')),
        );
    }

    #[Test]
    public function givesTheTextAttributesThatTheSiteNarrowed(): void
    {
        add_filter(
            'zminna_text_attributes',
            static fn(): array => ['title', 'alt'],
        );

        self::assertSame(
            ['textAttributes' => ['title', 'alt']],
            $this->meta($this->served('GET', '/text-attributes')),
        );
    }

    #[Test]
    public function searchesTheSuggestionsOfASource(): void
    {
        $response = $this->served('GET', '/suggestions', ['operationInput' => [
            'source' => VenueSource::NAME,
            'parameter' => 'id',
            'text' => 'opera',
        ]]);

        self::assertSame(
            ['suggestions' => [['value' => '7', 'label' => 'Dubai Opera']]],
            $this->meta($response),
        );
    }

    #[Test]
    public function searchesAsManySuggestionsAsTheCount(): void
    {
        $response = $this->served('GET', '/suggestions', ['operationInput' => [
            'source' => PetSource::NAME,
            'parameter' => 'id',
            'text' => 'cat',
            'count' => '2',
        ]]);

        self::assertSame(
            ['suggestions' => [
                ['value' => '1', 'label' => 'cat 1'],
                ['value' => '2', 'label' => 'cat 2'],
            ]],
            $this->meta($response),
        );
    }

    #[Test]
    public function refusesASearchOfASourceThatIsNotRegistered(): void
    {
        $response = $this->served('GET', '/suggestions', ['operationInput' => [
            'source' => 'acme/places',
            'parameter' => 'id',
            'text' => 'opera',
        ]]);

        self::assertSame(
            [
                400,
                'source_not_registered',
                ['parameter' => 'operationInput[source]'],
            ],
            self::firstError($response),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function reservedNames(): iterable
    {
        yield 'name of the source' => ['source'];
        yield 'name of the formatter' => ['format'];
        yield 'argument of a formatter' => ['format_pattern'];
    }

    #[Test]
    #[DataProvider('reservedNames')]
    public function refusesASearchOfAParameterOfAReservedName(
        string $parameter,
    ): void {
        $response = $this->served('GET', '/suggestions', ['operationInput' => [
            'source' => VenueSource::NAME,
            'parameter' => $parameter,
            'text' => 'opera',
        ]]);

        self::assertSame(
            [
                400,
                'invalid_argument_name',
                ['parameter' => 'operationInput[parameter]'],
            ],
            self::firstError($response),
        );
    }

    #[Test]
    public function writesATagOfItsParts(): void
    {
        $response = $this->served('GET', '/tag-texts', ['operationInput' => [
            'source' => PetSource::NAME,
            'arguments' => ['id' => 'a b=1', 'field' => 'name'],
            'format' => 'date',
            'formatArguments' => ['pattern' => 'j F Y'],
            'opensFallback' => 'true',
        ]]);

        self::assertSame(
            ['tagText' => '((zminna source=' . PetSource::NAME
                . ' id=a b&amp;#061;1 field=name format=date'
                . ' format_pattern=j F Y))'],
            $this->meta($response),
        );
    }

    #[Test]
    public function writesASelfClosingTagOfASourceAlone(): void
    {
        $tagText = '((zminna source=post /))';

        foreach ([[], ['opensFallback' => 'false']] as $input) {
            self::assertSame(
                ['tagText' => $tagText],
                $this->meta($this->served(
                    'GET',
                    '/tag-texts',
                    ['operationInput' => ['source' => 'post'] + $input],
                )),
            );
        }
    }

    /**
     * a form shows each mistake at its field,
     * so each error names the entry of the map and not the map
     */
    #[Test]
    public function refusesATagAtEachWrongPart(): void
    {
        $response = $this->served('GET', '/tag-texts', ['operationInput' => [
            'source' => 'a b',
            'arguments' => ['id' => '', '7' => 'a'],
            'format' => 'c d',
            'formatArguments' => ['decimals' => ' 2', 'Mode' => 'a'],
        ]]);
        $errors = self::listOf($response['document']['errors'] ?? null);

        self::assertSame(400, $response['status']);
        self::assertSame(
            [
                ['invalid_source_name', 'operationInput[source]'],
                ['invalid_argument_value', 'operationInput[arguments][id]'],
                ['invalid_argument_name', 'operationInput[arguments][7]'],
                ['invalid_formatter_name', 'operationInput[format]'],
                [
                    'invalid_format_argument_value',
                    'operationInput[formatArguments][decimals]',
                ],
                [
                    'invalid_format_argument_name',
                    'operationInput[formatArguments][Mode]',
                ],
            ],
            array_map(
                static fn(array $error): array => [
                    $error['code'],
                    self::parameterOf($error),
                ],
                $errors,
            ),
        );
    }

    /**
     * the test data of WordPress translates `de_DE`,
     * whose decimal separator is a comma
     */
    #[Test]
    public function checksATagInTheLocale(): void
    {
        $response = $this->served('GET', '/tag-previews', ['operationInput' => [
            'tagText' => '((zminna source=' . InMemorySource::NAME
                . ' key=quantity format=number format_decimals=2 /))',
            'locale' => 'de_DE',
        ]]);

        self::assertSame(
            ['result' => ['value' => '12,00', 'reason' => null]],
            $this->meta($response),
        );
    }

    /**
     * the name that WordPress has for a locale leaves its extension out.
     * the decimal separator of French is a comma
     */
    #[Test]
    #[RequiresPhpExtension('intl')]
    public function checksATagInALocaleWithAnExtensionByItsNameInWordPress(
    ): void {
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

        $response = $this->served('GET', '/tag-previews', ['operationInput' => [
            'tagText' => '((zminna source=' . InMemorySource::NAME
                . ' key=quantity format=number format_decimals=2 /))',
            'locale' => 'fr_FR',
        ]]);

        self::assertSame(
            ['result' => ['value' => '12,00', 'reason' => null]],
            $this->meta($response),
        );
    }

    #[Test]
    public function checksATagWithTheRequestData(): void
    {
        $response = $this->served('GET', '/tag-previews', ['operationInput' => [
            'tagText' => '((zminna source=' . PetSource::NAME . ' id=1 /))',
            'locale' => 'en_US',
            'requestData' => ['status' => 'available'],
        ]]);

        self::assertSame(
            ['result' => ['value' => 'pet 1 is available', 'reason' => null]],
            $this->meta($response),
        );
    }

    #[Test]
    public function givesTheReasonOfATagWithoutAValue(): void
    {
        $response = $this->served('GET', '/tag-previews', ['operationInput' => [
            'tagText' => InMemorySource::tag('missing'),
            'locale' => 'en_US',
        ]]);

        self::assertSame(
            ['result' => ['value' => null, 'reason' => 'value_not_found']],
            $this->meta($response),
        );
    }

    #[Test]
    public function refusesACheckOfATextThatIsNoTag(): void
    {
        $response = $this->served('GET', '/tag-previews', ['operationInput' => [
            'tagText' => 'quantity',
            'locale' => 'en_US',
        ]]);

        self::assertSame(
            [400, 'no_tag', ['parameter' => 'operationInput[tagText]']],
            self::firstError($response),
        );
    }

    #[Test]
    public function refusesACheckOfADefectiveTag(): void
    {
        $response = $this->served('GET', '/tag-previews', ['operationInput' => [
            'tagText' => '((zminna source=' . InMemorySource::NAME
                . ' key=a key=b /))',
            'locale' => 'en_US',
        ]]);

        self::assertSame(
            [400, 'defective_tag', ['parameter' => 'operationInput[tagText]']],
            self::firstError($response),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function localesOutsideTheSite(): iterable
    {
        yield 'locale that the site does not show its pages in' => ['fr_FR'];
        yield 'text that names no locale' => ['en US'];
    }

    #[Test]
    #[DataProvider('localesOutsideTheSite')]
    public function refusesACheckInALocaleOutsideTheSite(string $locale): void
    {
        $response = $this->served('GET', '/tag-previews', ['operationInput' => [
            'tagText' => InMemorySource::tag('quantity'),
            'locale' => $locale,
        ]]);

        self::assertSame(
            [
                400,
                'unknown_locale',
                ['parameter' => 'operationInput[locale]'],
            ],
            self::firstError($response),
        );
    }

    /**
     * PHP keeps a key such as `7` as an integer,
     * and a preview takes no request data under it
     */
    #[Test]
    public function refusesRequestDataUnderAKeyOfDigits(): void
    {
        $response = $this->served('GET', '/tag-previews', ['operationInput' => [
            'tagText' => InMemorySource::tag('quantity'),
            'locale' => 'en_US',
            'requestData' => ['7' => 'a'],
        ]]);

        self::assertSame(
            [
                400,
                'non_string_request_data_key',
                ['parameter' => 'operationInput[requestData][7]'],
            ],
            self::firstError($response),
        );
    }

    #[Test]
    public function findsTheTagsOfATextInTheUnitsOfTheEncoding(): void
    {
        $tag = InMemorySource::tag('quantity');

        $response = $this->served('POST', '/findings', body: [
            'text' => "\u{1F600} {$tag}",
            'textKind' => 'html',
            'positionEncoding' => 'utf-16',
        ]);

        $findings = self::listOf($this->meta($response)['findings']);
        self::assertCount(1, $findings);
        $parsed = $findings[0]['tag'];
        self::assertIsArray($parsed);
        self::assertSame(
            [
                'kind' => 'self_closing_tag',
                'start' => 3,
                'end' => 3 + strlen($tag),
                'source' => InMemorySource::NAME,
                'arguments' => ['key' => 'quantity'],
            ],
            [
                'kind' => $findings[0]['kind'],
                'start' => $findings[0]['start'],
                'end' => $findings[0]['end'],
                'source' => $parsed['source'] ?? null,
                'arguments' => $parsed['arguments'] ?? null,
            ],
        );
    }

    /**
     * a tag in a verbatim text says why it stays as written,
     * and a text that starts as a tag has a defect in place of a tag
     */
    #[Test]
    public function findsADefectAndATagThatStaysAsWritten(): void
    {
        $response = $this->served('POST', '/findings', body: [
            'text' => '((zminna x ' . InMemorySource::openingTag('a'),
            'textKind' => 'verbatim',
            'positionEncoding' => 'utf-8',
        ]);

        self::assertSame(
            ['findings' => [
                [
                    'kind' => 'defect',
                    'start' => 0,
                    'end' => 9,
                    'tag' => null,
                    'defect' => 'missing_equals_sign',
                    'matchingTagIndex' => null,
                    'keptReason' => null,
                ],
                [
                    'kind' => 'opening_tag',
                    'start' => 11,
                    'end' => 11 + strlen(InMemorySource::openingTag('a')),
                    'tag' => [
                        'text' => InMemorySource::openingTag('a'),
                        'source' => InMemorySource::NAME,
                        'arguments' => ['key' => 'a'],
                        'opensFallback' => true,
                        'format' => null,
                        'formatArguments' => [],
                    ],
                    'defect' => null,
                    'matchingTagIndex' => null,
                    'keptReason' => 'verbatim',
                ],
            ]],
            $this->meta($response),
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function valuesByTextKinds(): iterable
    {
        yield 'HTML' => ['html', '&lt;b&gt;cat &amp; dog&lt;/b&gt;'];
        yield 'plain text' => ['plain_text', '<b>cat & dog</b>'];
    }

    /**
     * the text around a tag stays as written
     */
    #[Test]
    #[DataProvider('valuesByTextKinds')]
    public function replacesTheTagsOfATextByItsKind(
        string $textKind,
        string $value,
    ): void {
        $response = $this->served('POST', '/replacements', body: [
            'data' => 'a ' . InMemorySource::tag('markup') . ' & b',
            'textKind' => $textKind,
        ]);

        self::assertSame(['data' => "a {$value} & b"], $this->meta($response));
    }

    #[Test]
    public function replacesTheTagsAsHtmlWhenNoTextKindIsNamed(): void
    {
        $response = $this->served('POST', '/replacements', body: [
            'data' => InMemorySource::tag('markup'),
        ]);

        self::assertSame(
            ['data' => '&lt;b&gt;cat &amp; dog&lt;/b&gt;'],
            $this->meta($response),
        );
    }

    /**
     * a string that a query selects takes the kind of the query,
     * and a number comes back as it is
     */
    #[Test]
    public function replacesTheTagsOfEveryStringOfDataByItsKindAndThoseOfItsParts(
    ): void {
        $tag = InMemorySource::tag('quantity');

        $response = $this->served('POST', '/replacements', body: [
            'data' => [
                'title' => $tag,
                'url' => $tag,
                'count' => 5,
                'tags' => [['name' => $tag]],
            ],
            'textKind' => 'plain_text',
            'textKinds' => ['$.url' => 'verbatim'],
        ]);

        self::assertSame(
            ['data' => [
                'title' => '12',
                'url' => $tag,
                'count' => 5,
                'tags' => [['name' => '12']],
            ]],
            $this->meta($response),
        );
    }

    #[Test]
    public function replacesTheTagsOfDataThatIsAList(): void
    {
        $tag = InMemorySource::tag('quantity');

        $response = $this->served('POST', '/replacements', body: [
            'data' => [$tag, $tag],
            'textKind' => 'plain_text',
            'textKinds' => ['$[1]' => 'verbatim'],
        ]);

        self::assertSame(['data' => ['12', $tag]], $this->meta($response));
    }

    #[Test]
    public function replacesTheTagsInsideAValueButThoseOfANameAtAnyDepth(): void
    {
        $tag = InMemorySource::tag('quantity');

        $response = $this->served('POST', '/replacements', body: [
            'data' => ['card' => ['text' => $tag, 'link' => ['url' => $tag]]],
            'textKind' => 'verbatim',
            'textKinds' => ['$.card' => 'plain_text', '$..url' => 'verbatim'],
        ]);

        self::assertSame(
            ['data' => ['card' => ['text' => '12', 'link' => ['url' => $tag]]]],
            $this->meta($response),
        );
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function dataWithoutStrings(): iterable
    {
        yield 'number' => [5];
        yield 'boolean' => [true];
        yield 'null' => [null];
        yield 'list of numbers' => [[1, 2]];
    }

    #[Test]
    #[DataProvider('dataWithoutStrings')]
    public function givesBackDataThatHoldsNoString(mixed $data): void
    {
        $response = $this->served('POST', '/replacements', body: [
            'data' => $data,
        ]);

        self::assertSame(['data' => $data], $this->meta($response));
    }

    /**
     * the text kinds that the routes refuse, each with the code of its error
     *
     * @return iterable<string, array{array<int|string, string>, string}>
     */
    public static function refusedTextKinds(): iterable
    {
        yield 'an unsupported query' => [
            ['$[?@.title]' => 'verbatim'],
            'unsupported_query',
        ];
        yield 'the key 7, which PHP keeps as an integer' => [
            ['7' => 'plain_text'],
            'invalid_text_kinds_entry',
        ];
        yield 'two kinds of one string' => [
            ['$.title' => 'plain_text', "$['title']" => 'html'],
            'conflicting_text_kinds',
        ];
    }

    /**
     * @param array<int|string, string> $textKinds
     */
    #[Test]
    #[DataProvider('refusedTextKinds')]
    public function refusesTheWrongTextKindsOfTags(
        array $textKinds,
        string $code,
    ): void {
        $response = $this->served('POST', '/replacements', body: [
            'data' => ['title' => InMemorySource::tag('quantity')],
            'textKinds' => $textKinds,
        ]);

        self::assertSame(
            [422, $code, ['pointer' => '/meta/textKinds']],
            self::firstError($response),
        );
    }

    /**
     * a tag that the text holds as written stays
     */
    #[Test]
    #[DataProvider('valuesByTextKinds')]
    public function replacesThePlaceholdersOfATextByItsKind(
        string $textKind,
        string $value,
    ): void {
        $tag = InMemorySource::tag('quantity');

        $response = $this->served('POST', '/placeholder-replacements', body: [
            'data' => 'a ' . self::valuePlaceholder('markup') . ' & ' . $tag,
            'textKind' => $textKind,
        ]);

        self::assertSame(
            ['data' => "a {$value} & {$tag}"],
            $this->meta($response),
        );
    }

    #[Test]
    public function replacesThePlaceholdersAsHtmlWhenNoTextKindIsNamed(): void
    {
        $response = $this->served('POST', '/placeholder-replacements', body: [
            'data' => self::valuePlaceholder('markup'),
        ]);

        self::assertSame(
            ['data' => '&lt;b&gt;cat &amp; dog&lt;/b&gt;'],
            $this->meta($response),
        );
    }

    /**
     * a string that a query selects takes the kind of the query
     */
    #[Test]
    public function replacesThePlaceholdersOfDataByItsKindAndThoseOfItsParts(
    ): void {
        $placeholder = self::valuePlaceholder('quantity');

        $response = $this->served(
            'POST',
            '/placeholder-replacements',
            body: [
                'data' => ['title' => $placeholder, 'url' => $placeholder],
                'textKind' => 'plain_text',
                'textKinds' => ['$.url' => 'verbatim'],
            ],
        );

        self::assertSame(
            ['data' => ['title' => '12', 'url' => $placeholder]],
            $this->meta($response),
        );
    }

    /**
     * @param array<int|string, string> $textKinds
     */
    #[Test]
    #[DataProvider('refusedTextKinds')]
    public function refusesTheWrongTextKindsOfPlaceholders(
        array $textKinds,
        string $code,
    ): void {
        $response = $this->served(
            'POST',
            '/placeholder-replacements',
            body: [
                'data' => ['title' => self::valuePlaceholder('quantity')],
                'textKinds' => $textKinds,
            ],
        );

        self::assertSame(
            [422, $code, ['pointer' => '/meta/textKinds']],
            self::firstError($response),
        );
    }

    /**
     * each route that shows values,
     * with a body that holds a tag or the placeholder of one
     *
     * @return iterable<string, array{string, \Closure(): array<string, mixed>}>
     */
    public static function replacementsOfATag(): iterable
    {
        $tag = InMemorySource::tag('quantity');

        yield 'of the tags of a text' => [
            '/replacements',
            static fn(): array => ['data' => $tag],
        ];
        yield 'of the tags of data' => [
            '/replacements',
            static fn(): array => ['data' => ['title' => $tag]],
        ];
        yield 'of the placeholders of a text' => [
            '/placeholder-replacements',
            static fn(): array => [
                'data' => self::valuePlaceholder('quantity'),
            ],
        ];
        yield 'of the placeholders of data' => [
            '/placeholder-replacements',
            static fn(): array => [
                'data' => ['title' => self::valuePlaceholder('quantity')],
            ],
        ];
    }

    /**
     * a text that still shows its tag must not pass for the result:
     * the code that serves a request before the end of `init` is at fault,
     * so the route answers with an error of the server
     *
     * @param \Closure(): array<string, mixed> $body
     */
    #[Test]
    #[DataProvider('replacementsOfATag')]
    public function refusesAReplacementBeforeInitAsAFaultOfTheServer(
        string $path,
        \Closure $body,
    ): void {
        $response = $this->servedBeforeInit('POST', $path, $body());

        self::assertSame([500, 'early_read', null], self::firstError($response));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function lists(): iterable
    {
        yield 'sources' => ['/sources'];
        yield 'formatters' => ['/formatters'];
        yield 'locales' => ['/locales'];
        yield 'text attributes' => ['/text-attributes'];
    }

    /**
     * a client would take an empty list for the list of the site
     */
    #[Test]
    #[DataProvider('lists')]
    public function refusesAListBeforeInitAsAFaultOfTheServer(
        string $path,
    ): void {
        $response = $this->servedBeforeInit('GET', $path);

        self::assertSame([500, 'early_read', null], self::firstError($response));
    }

    #[Test]
    public function announcesAChangeForAUserWithTheCapability(): void
    {
        self::logInAsAnnouncer();
        $heard = new ActionSpy();
        add_action('zminna_values_changed', $heard->record(...), 10, 2);

        $response = $this->served('POST', '/changes', body: [
            'source' => InMemorySource::NAME,
            'argumentSets' => [['key' => 'quantity']],
        ]);

        self::assertSame(204, $response['status']);
        self::assertEquals(
            [[InMemorySource::NAME, [new ArgumentSet(['key' => 'quantity'])]]],
            $heard->calls,
        );
    }

    /**
     * the source cannot tell which values changed
     */
    #[Test]
    public function announcesAChangeOfEveryValueWithoutArgumentSets(): void
    {
        self::logInAsAnnouncer();
        $heard = new ActionSpy();
        add_action('zminna_values_changed', $heard->record(...), 10, 2);

        $response = $this->served('POST', '/changes', body: [
            'source' => InMemorySource::NAME,
        ]);

        self::assertSame(204, $response['status']);
        self::assertSame([[InMemorySource::NAME, null]], $heard->calls);
    }

    #[Test]
    public function refusesAChangeOfASourceOfAWrongName(): void
    {
        self::logInAsAnnouncer();

        $response = $this->served('POST', '/changes', body: [
            'source' => 'wrong name',
        ]);

        self::assertSame(
            [
                422,
                'invalid_source_name',
                ['pointer' => '/meta/source'],
            ],
            self::firstError($response),
        );
    }

    /**
     * no role holds the capability by default, the administrator included
     */
    #[Test]
    public function refusesTheAnnouncementOfAnAdministrator(): void
    {
        wp_set_current_user(
            self::factory()->user->create(['role' => 'administrator']),
        );

        $response = $this->served('POST', '/changes', body: [
            'source' => InMemorySource::NAME,
        ]);

        self::assertSame(403, $response['status']);
    }

    /**
     * a form shows each mistake at its field,
     * so each error names the argument and not its set
     */
    #[Test]
    public function refusesAChangeAtEachArgumentOutsideTheGrammarOfATag(): void
    {
        self::logInAsAnnouncer();
        $announcements = self::reportsOf('zminna_values_changed');

        $response = $this->served('POST', '/changes', body: [
            'source' => InMemorySource::NAME,
            'argumentSets' => [
                ['key' => 'quantity'],
                ['source' => 'x', 'key' => ' a'],
                ['a/b' => 'x'],
            ],
        ]);
        $errors = self::listOf($response['document']['errors'] ?? null);

        self::assertSame(422, $response['status']);
        self::assertSame(
            [
                [
                    'invalid_argument_name',
                    ['pointer' => '/meta/argumentSets/1/source'],
                ],
                [
                    'invalid_argument_value',
                    ['pointer' => '/meta/argumentSets/1/key'],
                ],
                [
                    'invalid_argument_name',
                    ['pointer' => '/meta/argumentSets/2/a~1b'],
                ],
            ],
            array_map(
                static fn(array $error): array
                    => [$error['code'], $error['source'] ?? null],
                $errors,
            ),
        );
        self::assertSame([], $announcements->calls);
    }

    /**
     * each route for a user who can edit posts, with its method
     * and a query or a body that such a user gets an answer to
     *
     * @return iterable<string, array{
     *     string,
     *     string,
     *     array<string, mixed>,
     *     array<string, mixed>|null,
     * }>
     */
    public static function routesOfEditors(): iterable
    {
        $tag = InMemorySource::tag('quantity');

        yield 'sources' => ['GET', '/sources', [], null];
        yield 'formatters' => ['GET', '/formatters', [], null];
        yield 'locales' => ['GET', '/locales', [], null];
        yield 'text attributes' => ['GET', '/text-attributes', [], null];
        yield 'suggestions' => [
            'GET',
            '/suggestions',
            ['operationInput' => [
                'source' => VenueSource::NAME,
                'parameter' => 'id',
                'text' => 'opera',
            ]],
            null,
        ];
        yield 'tag texts' => [
            'GET',
            '/tag-texts',
            ['operationInput' => ['source' => 'post']],
            null,
        ];
        yield 'tag previews' => [
            'GET',
            '/tag-previews',
            ['operationInput' => ['tagText' => $tag, 'locale' => 'en_US']],
            null,
        ];
        yield 'findings' => [
            'POST',
            '/findings',
            [],
            [
                'text' => $tag,
                'textKind' => 'html',
                'positionEncoding' => 'utf-16',
            ],
        ];
        yield 'replacements' => [
            'POST',
            '/replacements',
            [],
            ['data' => $tag],
        ];
        yield 'placeholder replacements' => [
            'POST',
            '/placeholder-replacements',
            [],
            ['data' => $tag],
        ];
    }

    /**
     * a subscriber edits no post of a registered post type
     *
     * @param array<string, mixed> $query
     * @param array<string, mixed>|null $body
     */
    #[Test]
    #[DataProvider('routesOfEditors')]
    public function refusesAUserWhoCannotEditPosts(
        string $method,
        string $path,
        array $query,
        ?array $body,
    ): void {
        wp_set_current_user(
            self::factory()->user->create(['role' => 'subscriber']),
        );

        self::assertSame(
            403,
            $this->served($method, $path, $query, $body)['status'],
        );
    }

    /**
     * `apiFetch()` of WordPress adds `_locale=user` to every request
     */
    #[Test]
    public function servesTheLocaleThatApiFetchAdds(): void
    {
        $response = $this->served('GET', '/sources', ['_locale' => 'user']);

        self::assertArrayHasKey('sources', $this->meta($response));
    }

    /**
     * logs in a user who has the capability `zminna_announce_changes`
     */
    private static function logInAsAnnouncer(): void
    {
        $user = self::factory()->user->create_and_get();
        self::assertInstanceOf(\WP_User::class, $user);
        $user->add_cap('zminna_announce_changes');
        wp_set_current_user($user->ID);
    }

    /**
     * serves the request as WordPress serves it to a client of JSON:API,
     * and checks the response against the contract
     *
     * @param array<string, mixed> $query
     * @param array<string, mixed>|null $body the members of `meta`
     * @return array{status: int, document: array<mixed>}
     */
    private function served(
        string $method,
        string $path,
        array $query = [],
        ?array $body = null,
    ): array {
        $_SERVER['REQUEST_METHOD'] = $method;
        $_SERVER['HTTP_ACCEPT'] = self::MEDIA_TYPE;
        $_GET = $query;
        unset($_SERVER['CONTENT_TYPE']);
        $GLOBALS['HTTP_RAW_POST_DATA'] = null;

        if ($body !== null) {
            $_SERVER['CONTENT_TYPE'] = self::MEDIA_TYPE;
            $GLOBALS['HTTP_RAW_POST_DATA'] = json_encode(
                ['meta' => $body],
                JSON_THROW_ON_ERROR,
            );
        }

        $GLOBALS['wp_rest_server'] = null;
        $server = rest_get_server();
        self::assertInstanceOf(RecordingServer::class, $server);
        ob_start();
        $server->serve_request('/zminna/v1' . $path);
        $content = (string) ob_get_clean();

        self::assertResponseMatchesContract(
            self::CONTRACT,
            $path,
            $method,
            $server->status,
            $server->headers['content-type'] ?? null,
            $content,
        );

        $document = $content === ''
            ? []
            : json_decode($content, true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($document);

        return ['status' => $server->status, 'document' => $document];
    }

    /**
     * serves the request before the end of `init`,
     * and keeps the error of the server out of the log of the tests
     *
     * @param array<string, mixed>|null $body the members of `meta`
     * @return array{status: int, document: array<mixed>}
     */
    private function servedBeforeInit(
        string $method,
        string $path,
        ?array $body = null,
    ): array {
        self::rewindBeforeInit();
        $log = tempnam(sys_get_temp_dir(), 'zminna-test-log');
        self::assertIsString($log);
        $logBefore = ini_set('error_log', $log);

        try {
            return $this->served($method, $path, body: $body);
        } finally {
            ini_set('error_log', (string) $logBefore);
            unlink($log);
        }
    }

    /**
     * the members of the top-level `meta` of a response of 200
     *
     * @param array{status: int, document: array<mixed>} $response
     * @return array<mixed>
     */
    private function meta(array $response): array
    {
        self::assertSame(200, $response['status']);
        self::assertIsArray($response['document']['meta'] ?? null);

        return $response['document']['meta'];
    }

    /**
     * the status, the code and the source of the first error object
     *
     * @param array{status: int, document: array<mixed>} $response
     * @return array{int, mixed, mixed}
     */
    private static function firstError(array $response): array
    {
        $errors = self::listOf($response['document']['errors'] ?? null);

        return [
            $response['status'],
            $errors[0]['code'] ?? null,
            $errors[0]['source'] ?? null,
        ];
    }

    /**
     * the query parameter that the error object names
     *
     * @param array<mixed> $error
     */
    private static function parameterOf(array $error): mixed
    {
        self::assertIsArray($error['source'] ?? null);

        return $error['source']['parameter'] ?? null;
    }

    /**
     * the entry of the name in a list of sources or formatters
     *
     * @return array<mixed>
     */
    private static function entry(mixed $entries, string $name): array
    {
        foreach (self::listOf($entries) as $entry) {
            if ($entry['name'] === $name) {
                return $entry;
            }
        }

        self::fail('no entry has the name ' . $name . '.');
    }

    /**
     * @return list<array<mixed>>
     */
    private static function listOf(mixed $value): array
    {
        self::assertIsList($value);
        $items = [];

        foreach ($value as $item) {
            self::assertIsArray($item);
            $items[] = $item;
        }

        return $items;
    }
}
