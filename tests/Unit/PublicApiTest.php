<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Locale\Domain\IdentifierStandard;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\PageLocale;
use Polunich\Zminna\Locale\Domain\SiteLocale;
use Polunich\Zminna\Replacement\Domain\DisplayFilter;
use Polunich\Zminna\Replacement\Domain\Finding\Finding;
use Polunich\Zminna\Replacement\Domain\Finding\FindingKind;
use Polunich\Zminna\Replacement\Domain\Finding\KeptReason;
use Polunich\Zminna\Replacement\Domain\Finding\PositionEncoding;
use Polunich\Zminna\Replacement\Domain\PublicApiHooks;
use Polunich\Zminna\Replacement\Domain\RouteTexts;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Source\Application\Describable;
use Polunich\Zminna\Source\Application\Formatter;
use Polunich\Zminna\Source\Application\Registry\Registry;
use Polunich\Zminna\Source\Application\Searchable;
use Polunich\Zminna\Source\Application\Source;
use Polunich\Zminna\Source\Domain\Description\Choice;
use Polunich\Zminna\Source\Domain\Description\Description;
use Polunich\Zminna\Source\Domain\Description\Parameter;
use Polunich\Zminna\Source\Domain\Description\ParameterSet;
use Polunich\Zminna\Source\Domain\Description\RegisteredFormatter;
use Polunich\Zminna\Source\Domain\Description\RegisteredSource;
use Polunich\Zminna\Source\Domain\Description\Search;
use Polunich\Zminna\Source\Domain\Formatting\Decimal;
use Polunich\Zminna\Source\Domain\Formatting\Formatting;
use Polunich\Zminna\Source\Domain\Formatting\Money;
use Polunich\Zminna\Source\Domain\Formatting\RoundingMode;
use Polunich\Zminna\Source\Domain\Lookup\ArgumentSet;
use Polunich\Zminna\Source\Domain\Lookup\Context;
use Polunich\Zminna\Source\Domain\Lookup\Lookup;
use Polunich\Zminna\Source\Domain\Lookup\Reason;
use Polunich\Zminna\Source\Domain\Lookup\Result;
use Polunich\Zminna\Tag\Domain\Scanner\Defect;
use Polunich\Zminna\Tag\Domain\Tag;
use Polunich\Zminna\Tests\Process;
use Polunich\Zminna\Zminna;

/**
 * compares what `source/` and `functions.php` declare
 * with the lists of the public API below, both ways:
 * the elements that carry `@api`, the functions,
 * the hooks and the values of the enumerations.
 * the readmes name only the hooks of the list,
 * each of these hooks starts with `zminna_`,
 * and the classes of the public API stay final
 */
final class PublicApiTest extends TestCase
{
    /**
     * the methods that the public API promises, by class,
     * each with the names of its parameters
     */
    private const API = [
        IdentifierStandard::class => [],
        Locale::class => [
            'equals' => ['other'],
            'fromIdentifier' => ['identifier', 'standard'],
            'identifier' => ['standard'],
            'language' => [],
            'otherExtensions' => [],
            'privateUse' => [],
            'region' => [],
            'script' => [],
            'transformFields' => [],
            'transformLanguage' => [],
            'unicodeAttributes' => [],
            'unicodeKeywords' => [],
            'unicodeType' => ['key'],
            'variants' => [],
            'withUnicodeKeyword' => ['key', 'type'],
        ],
        PageLocale::class => [
            '__construct' => ['locale', 'isLoadedByWordPress'],
            'isLoadedByWordPress' => [],
            'locale' => [],
        ],
        SiteLocale::class => [
            '__construct' => ['locale', 'isTranslatedByWordPress'],
            'isTranslatedByWordPress' => [],
            'locale' => [],
        ],
        DisplayFilter::class => [
            '__construct' => ['hookName', 'priority', 'textKind'],
            'hookName' => [],
            'priority' => [],
            'textKind' => [],
        ],
        Finding::class => [
            'defect' => [],
            'end' => [],
            'keptReason' => [],
            'kind' => [],
            'matchingTagIndex' => [],
            'start' => [],
            'tag' => [],
        ],
        FindingKind::class => [],
        KeptReason::class => [],
        PositionEncoding::class => [],
        RouteTexts::class => [
            '__construct' => ['route', 'textKinds'],
            'route' => [],
            'textKinds' => [],
        ],
        TextKind::class => [],
        Describable::class => [
            'description' => [],
        ],
        Formatter::class => [
            'description' => [],
            'format' => ['formatting'],
            'name' => [],
            'types' => [],
        ],
        Registry::class => [
            'registerFormatter' => ['formatter'],
            'registerSource' => ['source'],
        ],
        Searchable::class => [
            'suggestions' => ['search'],
        ],
        Source::class => [
            'name' => [],
            'requestDataKeys' => [],
            'results' => ['lookup'],
        ],
        Choice::class => [
            '__construct' => ['value', 'label'],
            'label' => [],
            'value' => [],
        ],
        Description::class => [
            '__construct' => ['label', 'parameters', 'parameterSets'],
            'label' => [],
            'parameter' => ['name'],
            'parameterSets' => [],
            'parameters' => [],
        ],
        Parameter::class => [
            '__construct' => ['name', 'label', 'choices'],
            'accepts' => ['value'],
            'choices' => [],
            'label' => [],
            'name' => [],
        ],
        ParameterSet::class => [
            '__construct' => ['required', 'optional'],
            'optional' => [],
            'required' => [],
        ],
        RegisteredFormatter::class => [
            'description' => [],
            'name' => [],
        ],
        RegisteredSource::class => [
            'description' => [],
            'isSearchable' => [],
            'name' => [],
            'requestDataKeys' => [],
        ],
        Search::class => [
            '__construct' => ['parameter', 'text', 'count'],
            'count' => [],
            'parameter' => [],
            'text' => [],
        ],
        Decimal::class => [
            '__construct' => ['decimal'],
            'isDecimal' => ['text'],
            'rounded' => ['decimals', 'mode'],
            'scale' => [],
            'text' => [],
        ],
        Formatting::class => [
            '__construct' => ['value', 'arguments', 'pageLocale'],
            'argument' => ['name'],
            'arguments' => [],
            'pageLocale' => [],
            'value' => [],
        ],
        Money::class => [
            '__construct' => ['amount', 'currency'],
            'amount' => [],
            'currency' => [],
            'isCurrencyCode' => ['text'],
        ],
        RoundingMode::class => [],
        ArgumentSet::class => [
            '__construct' => ['values'],
            'get' => ['name'],
            'toArray' => [],
        ],
        Context::class => [
            '__construct' => ['pageLocale', 'requestData'],
            'pageLocale' => [],
            'requestData' => [],
        ],
        Lookup::class => [
            '__construct' => ['argumentSets', 'context'],
            'argumentSets' => [],
            'pageLocale' => [],
            'requestData' => [],
        ],
        Reason::class => [],
        Result::class => [
            'reason' => [],
            'typedValue' => [],
            'value' => [],
            'withLocalizedValue' => ['value'],
            'withTypedValue' => ['value'],
            'withValue' => ['value'],
            'withoutValue' => ['reason'],
        ],
        Defect::class => [],
        Tag::class => [
            'arguments' => [],
            'format' => [],
            'formatArguments' => [],
            'opensFallback' => [],
            'source' => [],
            'text' => [],
        ],
        Zminna::class => [
            'announceChange' => ['source', 'argumentSets'],
            'findTags' => ['text', 'textKind', 'positionEncoding'],
            'formatters' => [],
            'locales' => [],
            'replace' => ['data', 'textKind', 'textKinds'],
            'replacePlaceholders' => ['data', 'textKind', 'textKinds'],
            'sources' => [],
            'suggestions' => ['source', 'search'],
            'tagPreview' => ['tagText', 'locale', 'requestData'],
            'tagText' => [
                'source',
                'arguments',
                'format',
                'formatArguments',
                'opensFallback',
            ],
            'textAttributes' => [],
        ],
    ];

    /**
     * the value of each case of the enumerations of the public API
     */
    private const ENUMERATIONS = [
        IdentifierStandard::class => [
            'Bcp47' => 'bcp47',
            'Cldr' => 'cldr',
            'WordPress' => 'wordpress',
        ],
        FindingKind::class => [
            'SelfClosingTag' => 'self_closing_tag',
            'OpeningTag' => 'opening_tag',
            'ClosingTag' => 'closing_tag',
            'Defect' => 'defect',
        ],
        KeptReason::class => [
            'Verbatim' => 'verbatim',
            'NoTextSink' => 'no_text_sink',
            'NoMatchingTag' => 'no_matching_tag',
        ],
        PositionEncoding::class => [
            'Utf8' => 'utf-8',
            'Utf16' => 'utf-16',
            'Utf32' => 'utf-32',
        ],
        TextKind::class => [
            'Html' => 'html',
            'PlainText' => 'plain_text',
            'Verbatim' => 'verbatim',
        ],
        RoundingMode::class => [
            'HalfAwayFromZero' => 'half_away_from_zero',
            'HalfTowardsZero' => 'half_towards_zero',
            'HalfEven' => 'half_even',
            'HalfOdd' => 'half_odd',
        ],
        Reason::class => [
            'ArgumentsInvalid' => 'arguments_invalid',
            'ObjectNotFound' => 'object_not_found',
            'ValueNotFound' => 'value_not_found',
            'ValueRefused' => 'value_refused',
            'RequestDataMissing' => 'request_data_missing',
            'SourceFailed' => 'source_failed',
            'SourceNotRegistered' => 'source_not_registered',
            'FormatterNotRegistered' => 'formatter_not_registered',
            'ValueNotFormatted' => 'value_not_formatted',
            'FormatterFailed' => 'formatter_failed',
        ],
        Defect::class => [
            'MissingWhitespace' => 'missing_whitespace',
            'MissingEqualsSign' => 'missing_equals_sign',
            'InvalidName' => 'invalid_name',
            'InvalidValue' => 'invalid_value',
            'DuplicateArgument' => 'duplicate_argument',
            'MissingSource' => 'missing_source',
            'MissingEnd' => 'missing_end',
        ],
    ];

    /**
     * the functions that the file of functions declares,
     * with the names of their parameters
     */
    private const FUNCTIONS = [
        'zminna' => [],
    ];

    /**
     * what the process runs: the file of functions, as WordPress loads it,
     * then the names of the functions that it declared,
     * with the names of their parameters
     */
    private const FUNCTIONS_SCRIPT = <<<'PHP'
        define('ABSPATH', '/');
        require $argv[1];
        $functions = [];
        foreach (get_defined_functions()['user'] as $name) {
            $functions[$name] = array_map(
                static fn($parameter): string => $parameter->getName(),
                (new ReflectionFunction($name))->getParameters(),
            );
        }
        ksort($functions);
        echo json_encode($functions);
        PHP;

    /**
     * the hooks, each with its kind
     * and the number of arguments that it passes to a callback
     */
    private const HOOKS = [
        'zminna_display_filters' => ['filter', 1],
        'zminna_formatters' => ['filter', 1],
        'zminna_interactivity_texts' => ['filter', 1],
        'zminna_is_object_value_readable' => ['filter', 5],
        'zminna_isolated_hooks' => ['filter', 1],
        'zminna_keeps_tags' => ['filter', 1],
        'zminna_locales' => ['filter', 1],
        'zminna_page_locale' => ['filter', 1],
        'zminna_register' => ['action', 1],
        'zminna_request_data' => ['filter', 1],
        'zminna_rest_texts' => ['filter', 1],
        'zminna_tag_unresolved' => ['action', 2],
        'zminna_text_attributes' => ['filter', 1],
        'zminna_value_text' => ['filter', 5],
        'zminna_values_changed' => ['action', 2],
    ];

    /**
     * the capabilities of the public API,
     * which the REST API checks beside those of WordPress
     */
    private const CAPABILITIES = ['zminna_announce_changes'];

    /**
     * the hooks of WordPress that the code applies
     * in place of the function of WordPress that applies them,
     * with their kind and the number of arguments that it passes:
     * the formatter `number` groups the digits of a decimal
     * as `number_format_i18n()` does, without a float,
     * and lets a site change the text through the same filter;
     * and the values go into a message of `wp_mail()`
     * before WordPress asks for the type of the message
     */
    private const WORDPRESS_HOOKS = [
        'number_format_i18n' => ['filter', 3],
        'wp_mail_content_type' => ['filter', 1],
    ];

    /**
     * the filters of other plugins that the code applies as their API,
     * with the number of arguments that it passes:
     * WPML documents its languages and the groups of its elements
     * as filters to apply
     */
    private const PLUGIN_HOOKS = [
        'wpml_active_languages' => ['filter', 2],
        'wpml_current_language' => ['filter', 1],
        'wpml_element_trid' => ['filter', 3],
        'wpml_get_element_translations' => ['filter', 5],
    ];

    /**
     * the functions of WordPress that fire or apply the hook
     * that they name first, with its kind
     */
    private const FIRING_FUNCTIONS = [
        'apply_filters' => 'filter',
        'apply_filters_deprecated' => 'filter',
        'apply_filters_ref_array' => 'filter',
        'do_action' => 'action',
        'do_action_deprecated' => 'action',
        'do_action_ref_array' => 'action',
    ];

    /**
     * the functions that add a callback to the hook that they name first,
     * with its kind: those of WordPress, in lower case,
     * and those of `ADDING_METHODS`
     */
    private const ADDING_FUNCTIONS = [
        'add_action' => 'action',
        'add_filter' => 'filter',
        'GuardedCallback::add' => 'filter',
        'hookCallbacks->add' => 'filter',
    ];

    /**
     * the method of `GuardedCallback`, by its class,
     * and that of `HookCallbacks`, by the name of every variable
     * and property that holds one (see `misnamedHookCallbacks()`)
     */
    private const ADDING_METHODS = [
        'GuardedCallback::add',
        'hookCallbacks->add',
    ];

    /**
     * the files that add callbacks to hooks whose names they compute:
     * those of the filters of the translation plugins,
     * that of the posts of Bogo, which loops over the hooks of their meta,
     * that of the display filters,
     * as `DisplayFilter` refuses the name of a hook of the public API,
     * and those of `ADDING_METHODS`, whose own calls name the hooks
     */
    private const COMPUTED_HOOKS_FILES = [
        'Locale/Infrastructure/TranslationPlugin/Bogo/PostGroups.php',
        'Locale/Infrastructure/TranslationPlugin/ReadFilterValues.php',
        'Locale/Presentation/Hook/PreservedWordsCallbacks.php',
        'Shared/Presentation/Hook/GuardedCallback.php',
        'Shared/Presentation/Hook/GuardedHookCallbacks.php',
        'Replacement/Presentation/Hook/DisplayFilterCallbacks.php',
    ];

    /**
     * a tag starts a line of a docblock; an inline `{@internal}` is text
     */
    private const MARKER
        = '~^[ \t]*(?:/\*\*|\*)?[ \t]*@(api|internal)(?=[ \t]|\*/|$)~m';

    /**
     * WordPress declares its HTML API before it loads a plugin
     * (`wp-settings.php`), and a class of the package extends its tag processor
     */
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 2) . '/vendor/roots/wordpress-no-content'
            . '/wp-includes/html-api/class-wp-html-tag-processor.php';
    }

    #[Test]
    public function promisesTheMethodsAndParametersOfThePublicApi(): void
    {
        $promisedClasses = [];

        foreach (self::classes() as $class) {
            $isApi = self::markers($class->getDocComment()) === ['api'];
            $methods = [];

            foreach (self::ownPublicMethods($class) as $method) {
                if (self::isPromised($method, $isApi)) {
                    $methods[$method->getName()] = array_map(
                        static fn(\ReflectionParameter $parameter): string
                            => $parameter->getName(),
                        $method->getParameters(),
                    );
                }
            }

            if ($isApi || $methods !== []) {
                ksort($methods);
                $promisedClasses[$class->getName()] = $methods;
            }
        }

        ksort($promisedClasses);

        self::assertSame(self::API, $promisedClasses);
    }

    /**
     * the functions lie in the global namespace,
     * where a name of the package starts with `zminna`.
     * a PHP process of its own loads their file,
     * which ends a process that does not define `ABSPATH`
     */
    #[Test]
    public function promisesTheFunctionsOfThePublicApi(): void
    {
        $process = Process::run([
            PHP_BINARY,
            '-r',
            self::FUNCTIONS_SCRIPT,
            dirname(__DIR__, 2) . '/functions.php',
        ]);

        self::assertSame('', $process->errorOutput);
        $functions = json_decode($process->output, true);
        self::assertSame(self::FUNCTIONS, $functions, $process->output);

        foreach (array_keys($functions) as $name) {
            self::assertStringStartsWith('zminna', $name);
        }
    }

    #[Test]
    public function prefixesEveryHookThatItFiresOrAppliesOfItsOwn(): void
    {
        $unprefixedHooks = [];

        foreach (self::hookCalls() as [$function, $hook, $count]) {
            if (
                isset(self::FIRING_FUNCTIONS[$function])
                && !str_starts_with($hook, 'zminna_')
            ) {
                $unprefixedHooks[$hook][] = [
                    self::FIRING_FUNCTIONS[$function],
                    $count,
                ];
            }
        }

        ksort($unprefixedHooks);
        $foreignHooks = self::WORDPRESS_HOOKS + self::PLUGIN_HOOKS;
        ksort($foreignHooks);

        self::assertSame(
            array_map(
                static fn(array $hook): array => [$hook],
                $foreignHooks,
            ),
            $unprefixedHooks,
        );
    }

    /**
     * the hooks that the code fires or applies,
     * with the number of arguments that it passes,
     * and those of the public API that it only adds a callback to,
     * for a plugin or a theme to fire or apply,
     * with the number of arguments that the callback accepts.
     * a callback that the code adds to a hook that it fires
     * takes the kind of the hook
     * and accepts no more arguments than the hook passes
     */
    #[Test]
    public function promisesTheHooksOfThePublicApi(): void
    {
        $firedHooks = [];
        $addedHooks = [];

        foreach (self::hookCalls() as [$function, $hook, $count]) {
            if (
                isset(self::WORDPRESS_HOOKS[$hook])
                || isset(self::PLUGIN_HOOKS[$hook])
            ) {
                continue;
            }

            if (isset(self::FIRING_FUNCTIONS[$function])) {
                $firedHooks[$hook][] = [
                    self::FIRING_FUNCTIONS[$function],
                    $count,
                ];
            } elseif (str_starts_with($hook, 'zminna')) {
                $addedHooks[$hook][] = [
                    self::ADDING_FUNCTIONS[$function],
                    $count,
                ];
            }
        }

        foreach ($addedHooks as $hook => $calls) {
            $firedCalls = $firedHooks[$hook] ?? [];

            foreach ($calls as [$kind, $count]) {
                foreach ($firedCalls as [$firedKind, $passedCount]) {
                    self::assertSame($firedKind, $kind, $hook);
                    self::assertLessThanOrEqual($passedCount, $count, $hook);
                }
            }
        }

        $hooks = array_map(
            static fn(array $calls): array
                => count(array_unique($calls, SORT_REGULAR)) === 1
                    ? $calls[0]
                    : $calls,
            $firedHooks + $addedHooks,
        );
        ksort($hooks);

        self::assertSame(self::HOOKS, $hooks);
    }

    /**
     * a hook whose callback goes through an object of another name
     * would miss in the hooks that the code adds callbacks to
     */
    #[Test]
    public function namesEveryObjectThatAddsCallbacksAlike(): void
    {
        self::assertSame([], self::misnamedHookCallbacks());
    }

    /**
     * the hooks of the public API are told by their names,
     * since the name of a hook of an add-on may start with `zminna_` as well
     */
    #[Test]
    public function knowsTheHooksOfThePublicApiAsItsOwn(): void
    {
        $names = new \ReflectionClassConstant(PublicApiHooks::class, 'NAMES');

        self::assertSame(array_keys(self::HOOKS), $names->getValue());
    }

    /**
     * every row of the table under `## hooks` in the README names a hook,
     * its kind and its arguments, each with a `$` name,
     * and the rows hold the hooks of the public API, each once
     */
    #[Test]
    public function documentsTheHooksOfThePublicApiInTheReadme(): void
    {
        self::assertSame(
            1,
            preg_match(
                '/^## hooks\n(.*?)(?=^## |\z)/ms',
                self::readme('README.md'),
                $section,
            ),
        );
        preg_match_all('/^\|(.*)\|$/m', $section[1], $rows);
        $hooks = [];

        foreach (array_slice($rows[1], 2) as $row) {
            self::assertSame(
                1,
                preg_match(
                    '/\A `([a-z_]+)` \| ([a-z]+) \| (.*) \z/',
                    $row,
                    $cells,
                ),
                $row,
            );
            self::assertArrayNotHasKey($cells[1], $hooks, $row);
            $hooks[$cells[1]] = [$cells[2], substr_count($cells[3], '$')];
        }

        ksort($hooks);

        self::assertSame(self::HOOKS, $hooks);
    }

    /**
     * a name in the readmes that starts with `zminna_` is a hook
     * or a capability of the public API;
     * the key of a meta, which starts with `_`, is none
     */
    #[Test]
    public function namesOnlyTheHooksAndTheCapabilitiesOfThePublicApi(): void
    {
        $known = [...array_keys(self::HOOKS), ...self::CAPABILITIES];

        foreach (['README.md', 'readme.txt'] as $file) {
            preg_match_all(
                '/(?<![A-Za-z0-9_])zminna_[a-z_]+/',
                self::readme($file),
                $names,
            );

            foreach (array_unique($names[0]) as $name) {
                self::assertContains($name, $known, $file);
            }
        }
    }

    #[Test]
    public function keepsTheCasesOfTheEnumerationsAndTheirValues(): void
    {
        $enumerations = [];

        foreach (array_keys(self::API) as $name) {
            if (is_a($name, \UnitEnum::class, true)) {
                $enumerations[$name] = array_column(
                    $name::cases(),
                    'value',
                    'name',
                );
            }
        }

        self::assertSame(self::ENUMERATIONS, $enumerations);
    }

    #[Test]
    public function keepsTheClassesOfThePublicApiFinal(): void
    {
        foreach (array_keys(self::API) as $name) {
            $class = new \ReflectionClass($name);

            self::assertTrue($class->isInterface() || $class->isFinal(), $name);
        }
    }

    /**
     * @return list<\ReflectionClass<object>>
     */
    private static function classes(): array
    {
        $directory = self::sourceDirectory();
        $classes = [];

        foreach (self::sourceFiles() as $file) {
            $relative = substr($file, strlen($directory), -4);
            $name = 'Polunich\\Zminna\\' . str_replace('/', '\\', $relative);
            self::assertTrue(
                class_exists($name)
                    || interface_exists($name)
                    || enum_exists($name),
                $name,
            );
            $classes[] = new \ReflectionClass($name);
        }

        usort(
            $classes,
            static fn(\ReflectionClass $a, \ReflectionClass $b): int
                => $a->getName() <=> $b->getName(),
        );

        return $classes;
    }

    /**
     * the calls in `source/` of the functions that fire or apply a hook
     * or add a callback to one,
     * each with the hook that it names first
     * and the number of arguments of the hook.
     *
     * a hook that the code fires or applies is named by one string literal.
     * a callback is added to a hook of a computed name
     * only in `COMPUTED_HOOKS_FILES`,
     * or where the literal text that starts the name
     * rules out the prefix `zminna_`, as a variable there does not.
     *
     * a method of `ADDING_METHODS` is known by the name before it.
     *
     * the functions are named only in direct calls:
     * an import under another name, a string that a caller calls
     * and a declaration of the same name would hide a hook.
     * a string compared with `===` calls nothing.
     * a name counts in any case of letters,
     * since PHP folds the case of ASCII letters in a function name.
     * a name that the code assembles at run time
     * and calls through a variable is out of reach of the scan
     *
     * @return list<array{string, string, int}>
     */
    private static function hookCalls(): array
    {
        $calls = [];

        foreach (self::sourceFiles() as $file) {
            $tokens = self::tokens($file);

            foreach ($tokens as $i => $token) {
                $function = self::hookFunction($tokens, $i);

                if (
                    $function === null
                    || self::isComparedString($tokens, $i)
                ) {
                    continue;
                }

                $where = $file . ':' . $token->line;
                self::assertTrue(
                    $token->is([T_STRING, T_NAME_FULLY_QUALIFIED])
                        && ($tokens[$i - 1] ?? null)?->is([T_FUNCTION, T_NEW])
                            !== true
                        && ($tokens[$i + 1] ?? null)?->text === '(',
                    $where . ': ' . $function . ' outside a direct call',
                );
                $name = $tokens[$i + 2] ?? null;
                $after = ($tokens[$i + 3] ?? null)?->text;

                if (
                    $name?->is(T_CONSTANT_ENCAPSED_STRING) === true
                    && in_array($after, [',', ')'], true)
                ) {
                    $calls[] = [
                        $function,
                        substr($name->text, 1, -1),
                        self::argumentCount(
                            $function,
                            self::arguments($tokens, $i + 1),
                            $where,
                        ),
                    ];
                    continue;
                }

                self::assertArrayNotHasKey(
                    $function,
                    self::FIRING_FUNCTIONS,
                    $where,
                );

                $path = substr($file, strlen(self::sourceDirectory()));

                if (in_array($path, self::COMPUTED_HOOKS_FILES, true)) {
                    continue;
                }

                $start = self::literalStart($name, $tokens[$i + 3] ?? null);
                self::assertFalse(
                    str_starts_with($start, 'zminna')
                        || str_starts_with('zminna', $start),
                    $where . ': a computed name that may start with zminna',
                );
            }
        }

        return $calls;
    }

    /**
     * the places in `source/` where an object that adds callbacks
     * may get another name than `hookCallbacks`,
     * under which `hookCalls()` would miss its calls:
     * a type before another variable or of a result, another import,
     * a new object that is no argument with a comma after it,
     * since a call of its method may follow a closing parenthesis,
     * and a variable or a property that is neither an argument
     * nor the object of `add()`
     *
     * @return list<string> each a file, a line and the name
     */
    private static function misnamedHookCallbacks(): array
    {
        $places = [];

        foreach (self::sourceFiles() as $file) {
            $tokens = self::tokens($file);

            foreach ($tokens as $i => $token) {
                if (self::hidesHookCallbacks($tokens, $i)) {
                    $places[] = "{$file}:{$token->line}: {$token->text}";
                }
            }
        }

        return $places;
    }

    /**
     * whether the token of the index opens such a place
     *
     * @param list<\PhpToken> $tokens
     */
    private static function hidesHookCallbacks(array $tokens, int $index): bool
    {
        $token = $tokens[$index];
        $previous = $tokens[$index - 1] ?? null;
        $next = array_pad(array_map(
            static fn(\PhpToken $part): string => $part->text,
            array_slice($tokens, $index + 1, 3),
        ), 3, '');
        $isArgument = in_array($next[0], [',', ')'], true);

        if (in_array($token->text, ['hookCallbacks', '$hookCallbacks'], true)) {
            return !$isArgument && array_slice($next, 0, 2) !== ['->', 'add'];
        }

        if (
            !self::isTypeOfHookCallbacks($token)
            || $previous?->is([T_CLASS, T_IMPLEMENTS, T_INTERFACE]) === true
        ) {
            return false;
        }

        if ($previous?->is(T_NEW) === true) {
            return $next !== ['(', ')', ','];
        }

        return $next[0] !== ($previous?->is(T_USE) === true
            ? ';'
            : '$hookCallbacks');
    }

    /**
     * whether the token names `HookCallbacks` or its implementation
     */
    private static function isTypeOfHookCallbacks(\PhpToken $token): bool
    {
        return $token->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])
            && preg_match('~(?:^|\\\\)(?:Guarded)?HookCallbacks$~', $token->text)
                === 1;
    }

    /**
     * the tokens of the file but its spaces and comments
     *
     * @return list<\PhpToken>
     */
    private static function tokens(string $file): array
    {
        return array_values(array_filter(
            \PhpToken::tokenize((string) file_get_contents($file)),
            static fn(\PhpToken $token): bool => !$token->isIgnorable(),
        ));
    }

    /**
     * whether the token is a string literal that follows `===`
     *
     * @param list<\PhpToken> $tokens
     */
    private static function isComparedString(array $tokens, int $index): bool
    {
        return $tokens[$index]->is(T_CONSTANT_ENCAPSED_STRING)
            && ($tokens[$index - 1] ?? null)?->is(T_IS_IDENTICAL) === true;
    }

    /**
     * the function of `FIRING_FUNCTIONS` or `ADDING_FUNCTIONS`
     * that the token of the index names, as the constants name it:
     * one of WordPress as a name or as the text of a string literal,
     * and one of `ADDING_METHODS` after its class or its property
     *
     * @param list<\PhpToken> $tokens
     */
    private static function hookFunction(array $tokens, int $index): ?string
    {
        $token = $tokens[$index];

        if (($tokens[$index - 1] ?? null)?->is([
            T_OBJECT_OPERATOR,
            T_NULLSAFE_OBJECT_OPERATOR,
            T_DOUBLE_COLON,
        ]) === true) {
            $method = implode('', array_map(
                static fn(\PhpToken $part): string => ltrim($part->text, '$'),
                array_slice($tokens, max($index - 2, 0), 3),
            ));

            foreach (self::ADDING_METHODS as $addingMethod) {
                if (strcasecmp($method, $addingMethod) === 0) {
                    return $addingMethod;
                }
            }

            return null;
        }

        $text = match (true) {
            $token->is([T_STRING, T_NAME_FULLY_QUALIFIED]) => $token->text,
            $token->is(T_CONSTANT_ENCAPSED_STRING)
                => substr($token->text, 1, -1),
            default => null,
        };

        if ($text === null) {
            return null;
        }

        $function = strtolower(ltrim($text, '\\'));

        $functions = self::FIRING_FUNCTIONS + self::ADDING_FUNCTIONS;

        return isset($functions[$function]) ? $function : null;
    }

    /**
     * the literal text that starts a computed name:
     * that of a string literal or of a string that interpolates,
     * or nothing when it starts with a variable, a call or a constant
     */
    private static function literalStart(
        ?\PhpToken $name,
        ?\PhpToken $next,
    ): string {
        if ($name?->is(T_CONSTANT_ENCAPSED_STRING) === true) {
            return substr($name->text, 1, -1);
        }

        if (
            $name?->text === '"'
            && $next?->is(T_ENCAPSED_AND_WHITESPACE) === true
        ) {
            return $next->text;
        }

        return '';
    }

    /**
     * the number of arguments that a call passes
     * to the callbacks of its hook,
     * or, for a function that adds a callback, that the callback accepts:
     * its fourth argument, a number, or 1 without one.
     * a hook is fired with `do_action()` or `apply_filters()`
     * and its arguments one by one, which the scan counts;
     * it counts no array of arguments and no spread
     *
     * @param list<list<\PhpToken>> $arguments the arguments of the call
     */
    private static function argumentCount(
        string $function,
        array $arguments,
        string $where,
    ): int {
        if (isset(self::ADDING_FUNCTIONS[$function])) {
            $accepted = $arguments[3] ?? null;

            if ($accepted === null) {
                return 1;
            }

            self::assertTrue(
                count($accepted) === 1
                    && $accepted[0]->is(T_LNUMBER)
                    && ctype_digit($accepted[0]->text),
                $where . ': the arguments that a callback accepts, as a number',
            );

            return (int) $accepted[0]->text;
        }

        self::assertContains(
            $function,
            ['apply_filters', 'do_action'],
            $where . ': arguments that the scan does not count',
        );
        $passedArguments = array_slice($arguments, 1);

        foreach ($passedArguments as $argument) {
            self::assertFalse(
                $argument[0]->is(T_ELLIPSIS),
                $where . ': a spread of arguments',
            );
        }

        return count($passedArguments);
    }

    /**
     * the arguments of the call whose `(` stands at the index,
     * each as its tokens
     *
     * @param list<\PhpToken> $tokens
     *
     * @return list<list<\PhpToken>>
     */
    private static function arguments(array $tokens, int $open): array
    {
        $arguments = [[]];
        $depth = 0;

        for ($i = $open + 1; isset($tokens[$i]); $i++) {
            $text = $tokens[$i]->text;

            if (in_array($text, [')', ']', '}'], true)) {
                if ($depth === 0) {
                    break;
                }

                $depth--;
            } elseif ($text === ',' && $depth === 0) {
                $arguments[] = [];
                continue;
            } elseif (in_array($text, ['(', '[', '{', '${', '#['], true)) {
                $depth++;
            }

            $arguments[array_key_last($arguments)][] = $tokens[$i];
        }

        return array_values(array_filter(
            $arguments,
            static fn(array $argument): bool => $argument !== [],
        ));
    }

    /**
     * the text of a readme at the root of the repository
     */
    private static function readme(string $file): string
    {
        $text = file_get_contents(dirname(__DIR__, 2) . '/' . $file);
        self::assertIsString($text);

        return $text;
    }

    private static function sourceDirectory(): string
    {
        return dirname(__DIR__, 2) . '/source/';
    }

    /**
     * @return list<string>
     */
    private static function sourceFiles(): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(
                self::sourceDirectory(),
                \FilesystemIterator::SKIP_DOTS,
            ),
        );

        foreach ($iterator as $file) {
            if (
                $file instanceof \SplFileInfo
                && $file->getExtension() === 'php'
            ) {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        return $files;
    }

    /**
     * the public methods that the class declares itself,
     * without those that PHP gives every enumeration
     *
     * @param \ReflectionClass<object> $class
     *
     * @return list<\ReflectionMethod>
     */
    private static function ownPublicMethods(\ReflectionClass $class): array
    {
        return array_values(array_filter(
            $class->getMethods(\ReflectionMethod::IS_PUBLIC),
            static fn(\ReflectionMethod $method): bool
                => !$method->isInternal()
                && $method->getDeclaringClass()->getName()
                    === $class->getName(),
        ));
    }

    /**
     * whether the method is public API: one with `@api`,
     * or, in a class with `@api`, every public method
     * but a constructor and one with `@internal`
     */
    private static function isPromised(
        \ReflectionMethod $method,
        bool $isClassApi,
    ): bool {
        $markers = self::markers($method->getDocComment());

        if ($markers === ['internal']) {
            return false;
        }

        return $markers === ['api']
            || ($isClassApi && !$method->isConstructor());
    }

    /**
     * @return list<string>
     */
    private static function markers(string|false $docComment): array
    {
        if ($docComment === false) {
            return [];
        }

        preg_match_all(self::MARKER, $docComment, $matches);

        return $matches[1];
    }
}
