<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Replacement\Infrastructure\HookCall;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Replacement\Application\DisplayFilters;
use Polunich\Zminna\Replacement\Application\HookCall\FilterCallback;
use Polunich\Zminna\Replacement\Application\HookCall\IsolatedHooks;
use Polunich\Zminna\Replacement\Domain\HookCall\Destination;
use Polunich\Zminna\Replacement\Domain\HookCall\RunningCalls;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Replacement\Infrastructure\HookCall\EditRequests;
use Polunich\Zminna\Replacement\Infrastructure\HookCall\WordPressHookCalls;
use Polunich\Zminna\Replacement\Infrastructure\TagDisplay\WordPressCurrentUser;
use Polunich\Zminna\Replacement\Infrastructure\WordPressHooks;
use Polunich\Zminna\Replacement\Infrastructure\WordPressWrongUseReports;
use Polunich\Zminna\Tests\Extensions;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

final class WordPressHookCallsTest extends WordPressTestCase
{
    /**
     * the calls that the test noted, in the order it noted them
     *
     * @var list<RunningCalls>
     */
    private array $noted = [];

    #[Test]
    public function givesNoCallOutsideEveryCall(): void
    {
        $calls = self::hookCalls()->running();

        self::assertSame([], self::hooks($calls));
        self::assertNull($calls->innermost());
        self::assertSame(0, $calls->distance);
    }

    /**
     * each function of WordPress that runs the callbacks of a hook,
     * one inside another
     */
    #[Test]
    public function givesTheHooksOfTheCallsTheInnermostFirst(): void
    {
        add_action('test_d', $this->note(...));
        add_action(
            'test_c',
            static fn() => do_action_ref_array('test_d', []),
        );
        add_filter('test_b', function (string $text): string {
            do_action('test_c');
            $this->note();

            return $text;
        });
        add_filter(
            'test_a',
            static fn(string $text): mixed
                => apply_filters_ref_array('test_b', [$text]),
        );

        apply_filters('test_a', 'text');

        self::assertSame(
            [['test_d', 'test_c', 'test_b', 'test_a'], ['test_b', 'test_a']],
            array_map(self::hooks(...), $this->noted),
        );
        self::assertSame(
            [4, 3, 2, 1],
            self::depths($this->noted[0]),
        );
    }

    /**
     * WordPress leaves the name of the filter in `$wp_current_filter`
     */
    #[Test]
    public function givesNoCallThatAnErrorStopped(): void
    {
        add_filter(
            'test_a',
            static fn(): never => throw new \RuntimeException('stopped.'),
        );

        try {
            apply_filters('test_a', 'text');
            self::fail('the callback did not throw.');
        } catch (\RuntimeException) {
        }

        self::assertTrue(doing_filter('test_a'));
        self::assertSame([], self::hooks(self::hookCalls()->running()));
    }

    /**
     * code may run the callbacks of a hook through its `WP_Hook`,
     * in a method or in a function
     */
    #[Test]
    public function givesNoNameOfACallOfTheHookItself(): void
    {
        $hook = new \WP_Hook();
        $hook->add_filter('test_b', $this->noting(...), 10, 1);
        add_filter(
            'test_a',
            static fn(string $text): mixed
                => $hook->apply_filters($text, [$text]),
        );

        $hook->apply_filters('text', ['text']);
        apply_filters('test_a', 'text');

        self::assertSame(
            [[null], [null, 'test_a']],
            array_map(self::hooks(...), $this->noted),
        );
    }

    /**
     * WordPress keeps the callbacks of a hook under any key of an array
     */
    #[Test]
    public function givesNoNameOfAHookThatIsNoText(): void
    {
        // @phpstan-ignore argument.type (the name is no text on purpose)
        add_filter(5, $this->noting(...));

        // @phpstan-ignore argument.type (the name is no text on purpose)
        apply_filters(5, 'text');

        self::assertSame([[null]], array_map(self::hooks(...), $this->noted));
    }

    /**
     * WordPress runs the callbacks of the hook `all` before those of a hook,
     * by no call of that hook
     */
    #[Test]
    public function givesTheCallOfTheHookThatRunsForEveryOther(): void
    {
        add_filter('all', function (string $hook): void {
            if ($hook === 'test_a') {
                $this->note();
            }
        });

        apply_filters('test_a', 'text');

        self::assertSame(['all'], self::hooks($this->noted[0]));
        self::assertSame(
            [Destination::Elsewhere],
            $this->outermostOfNoted(TextKind::PlainText),
        );
    }

    /**
     * a site may have a callback of the hook `all` that renders a text
     * for the page
     */
    #[Test]
    public function endsNoTextAtTheHookOfEveryOtherThatTheSiteLeavesOut(): void
    {
        add_filter(
            'zminna_isolated_hooks',
            static fn(array $hooks): array => array_filter(
                $hooks,
                static fn(mixed $hook): bool => $hook !== 'all',
            ),
        );
        add_filter('all', function (string $hook): void {
            if ($hook === 'test_a') {
                $this->note();
            }
        });
        add_action('test_b', static fn() => apply_filters('test_a', 'text'));

        do_action('test_b');

        self::assertSame(['all', 'test_b'], self::hooks($this->noted[0]));
        self::assertSame(
            [Destination::Page],
            $this->outermostOfNoted(TextKind::PlainText),
        );
    }

    /**
     * a class of a plugin may wrap the filters of WordPress
     * in a method of the same name
     */
    #[Test]
    public function givesNoCallForAMethodOfAnotherClass(): void
    {
        $filters = new class {
            public function apply_filters(string $hook, string $text): mixed
            {
                return apply_filters($hook, $text);
            }
        };
        add_filter('test_a', $this->noting(...));

        $filters->apply_filters('test_a', 'text');

        self::assertSame(
            [['test_a']],
            array_map(self::hooks(...), $this->noted),
        );
    }

    /**
     * the call runs `do_shortcode()`, which runs the shortcode
     * through `preg_replace_callback()` and `do_shortcode_tag()`
     */
    #[Test]
    public function countsTheFunctionsBetweenTheCallAndTheCode(): void
    {
        $hookCalls = self::hookCalls();
        add_shortcode(
            'test_calls',
            function () use ($hookCalls): string {
                $this->noted[] = $hookCalls->running();

                return '';
            },
        );
        add_filter('test_a', do_shortcode(...));

        apply_filters('test_a', '[test_calls]');
        remove_shortcode('test_calls');

        self::assertSame(3, $this->noted[0]->distance);
    }

    /**
     * the calls of a hook share its callbacks
     */
    #[Test]
    public function givesTheCallbacksOfTheHookOfACall(): void
    {
        add_filter('test_a', $this->noting(...));

        apply_filters('test_a', 'text');

        self::assertSame(
            self::callbacksOf('test_a'),
            $this->noted[0]->innermost()?->callbacks,
        );
    }

    #[Test]
    public function tellsWhatWordPressRunsInPlaceOfACallback(): void
    {
        $hookCalls = self::hookCalls();
        $callback = self::filterCallback();
        add_filter('test_a', $callback, 5);
        $callbacks = self::callbacksOf('test_a');

        self::assertSame(
            $callback,
            $hookCalls->functionOf($callbacks, $callback),
        );
        self::assertNull(
            $hookCalls->functionOf($callbacks, self::filterCallback()),
        );
        self::assertNull($hookCalls->functionOf(null, $callback));

        remove_filter('test_a', $callback, 5);

        self::assertNull($hookCalls->functionOf($callbacks, $callback));
    }

    /**
     * a plugin that measures the callbacks of a hook
     * puts a function of its own under the key of each
     */
    #[Test]
    public function givesTheFunctionThatOtherCodePutInPlaceOfACallback(): void
    {
        $callback = self::filterCallback();
        add_filter('test_a', $callback, 5);
        $callbacks = self::callbacksOf('test_a');
        $measuring = static fn(mixed $text): mixed => $callback($text);
        $entries = $callbacks->callbacks[5] ?? null;
        self::assertIsArray($entries);
        $callbacks->callbacks = [5 => array_map(
            static fn(): array
                => ['function' => $measuring, 'accepted_args' => 1],
            $entries,
        )];

        self::assertSame(
            $measuring,
            self::hookCalls()->functionOf($callbacks, $callback),
        );
    }

    /**
     * other code may have added a callback of the first priority
     * before the first `FilterCallback`, which then runs after it
     */
    #[Test]
    public function tellsWhetherACallRunsTheCallbacksOfTheFirstPriority(): void
    {
        $hookCalls = self::hookCalls();
        $noted = [];
        $note = static function (string $text) use (
            $hookCalls,
            &$noted,
        ): string {
            $noted[] = $hookCalls->isRunningFirstPriority(
                $hookCalls->running()->innermost()?->callbacks,
            );

            return $text;
        };
        add_filter('test_a', $note, PHP_INT_MIN);
        add_filter('test_a', $note, PHP_INT_MIN + 1);

        apply_filters('test_a', 'text');

        self::assertSame([true, false], $noted);
        self::assertFalse($hookCalls->isRunningFirstPriority(null));
    }

    /**
     * the call holds the callbacks that WordPress runs in it,
     * and other code may remove them while it runs
     */
    #[Test]
    public function tellsWhetherACallbackOfTheLastPriorityIsLeft(): void
    {
        $hookCalls = self::hookCalls();
        $last = static fn(string $text): string => $text;
        $noted = [];
        $note = static function (string $text) use (
            $hookCalls,
            &$noted,
        ): string {
            $noted[] = $hookCalls->hasLastCallback(
                $hookCalls->running()->innermost()?->callbacks,
            );

            return $text;
        };
        add_filter('test_a', $note);
        add_filter('test_a', $last, PHP_INT_MAX);
        add_filter(
            'test_a',
            static function (string $text) use ($last): string {
                remove_filter('test_a', $last, PHP_INT_MAX);

                return $text;
            },
            11,
        );
        add_filter('test_a', $note, 12);

        apply_filters('test_a', 'text');

        self::assertSame([true, false], $noted);
        self::assertFalse($hookCalls->hasLastCallback(null));
    }

    /**
     * the role of the user, the context of the request, and the calls
     * whose texts a text of its callback may become a part of
     *
     * @return iterable<string, array{string, string, list<string>}>
     */
    public static function restRequests(): iterable
    {
        yield 'of the editor' => ['editor', 'edit', []];
        yield 'of the site' => ['editor', 'view', ['test_a']];
        yield 'of a user who edits no post' => [
            'subscriber',
            'edit',
            ['test_a'],
        ];
    }

    /**
     * a request in the context `edit` shows its texts itself,
     * whatever call dispatched it
     *
     * @param list<string> $hooks
     */
    #[Test]
    #[DataProvider('restRequests')]
    public function endsWhatATextGoesIntoAtARequestOfTheEditor(
        string $role,
        string $context,
        array $hooks,
    ): void {
        wp_set_current_user(self::factory()->user->create(['role' => $role]));
        rest_get_server();
        register_rest_route('zminna-test/v1', '/note', [
            'methods' => 'GET',
            'callback' => function (): string {
                $this->note();

                return '';
            },
            'permission_callback' => '__return_true',
        ]);
        add_filter('test_a', static function (string $text) use (
            $context,
        ): string {
            $request = new \WP_REST_Request('GET', '/zminna-test/v1/note');
            $request->set_query_params(['context' => $context]);
            rest_do_request($request);

            return $text;
        });

        apply_filters('test_a', 'text');

        self::assertCount(1, $this->noted);
        self::assertSame($hooks, self::hooks($this->noted[0]));
        self::assertSame(
            [Destination::Page],
            $this->outermostOfNoted(TextKind::Html),
        );
    }

    /**
     * the callbacks of a hook of the public API get the values,
     * but not where other code fires a hook of the same name
     */
    #[Test]
    public function isolatesAHookOfThePublicApiWhereThePluginFiresIt(): void
    {
        add_filter('zminna_keeps_tags', function (bool $keepsTags): bool {
            $this->note();

            return $keepsTags;
        });

        (new WordPressHooks())->keepsTags(false);
        array_map(apply_filters(...), ['zminna_keeps_tags'], [false]);

        self::assertSame(
            [Destination::Elsewhere, Destination::Page],
            $this->outermostOfNoted(TextKind::PlainText),
        );
    }

    /**
     * a text of a callback of such a hook goes into no text of a filter
     * that runs around it
     */
    #[Test]
    public function isolatesAHookThatTheSiteNames(): void
    {
        add_filter(
            'zminna_isolated_hooks',
            static fn(array $hooks): array => [...$hooks, 'test_log'],
        );
        add_action('test_log', $this->note(...));
        add_action('test_order', $this->note(...));
        add_filter('test_a', static function (string $text): string {
            do_action('test_log');
            do_action('test_order');

            return $text;
        });

        apply_filters('test_a', 'text');

        self::assertSame(
            [['test_log'], ['test_order', 'test_a']],
            array_map(self::hooks(...), $this->noted),
        );
        self::assertSame(
            [Destination::Elsewhere, Destination::Page],
            $this->outermostOfNoted(TextKind::PlainText),
        );
    }

    #[Test]
    public function isolatesAnAnswerOfAnExtension(): void
    {
        add_filter('test_a', function (string $text): string {
            Extensions::calls()->make($this->note(...));
            $this->note();

            return $text;
        });

        apply_filters('test_a', 'text');

        self::assertSame(
            [[], ['test_a']],
            array_map(self::hooks(...), $this->noted),
        );
        self::assertSame(
            [Destination::Elsewhere, Destination::Page],
            $this->outermostOfNoted(TextKind::PlainText),
        );
    }

    /**
     * PHP runs a destructor where the last reference to the object goes,
     * which may happen in an answer of an extension:
     * a plain text of it keeps its placeholders
     */
    #[Test]
    public function isolatesNoPlainTextOfADestructor(): void
    {
        $object = new class ($this->note(...)) {
            /**
             * @param \Closure(): void $note
             */
            public function __construct(private readonly \Closure $note) {}

            public function __destruct()
            {
                ($this->note)();
            }
        };

        Extensions::calls()->make(static function () use (&$object): void {
            $object = null;
        });

        self::assertSame(
            [Destination::Page],
            $this->outermostOfNoted(TextKind::PlainText),
        );
        self::assertSame(
            [Destination::Elsewhere],
            $this->outermostOfNoted(TextKind::Html),
        );
    }

    /**
     * @return iterable<string, array{\Closure(self): mixed, int, bool}>
     */
    public static function renderings(): iterable
    {
        yield 'none' => [
            static fn(self $test) => $test->note(),
            0,
            false,
        ];
        yield 'shortcode' => [
            static fn() => do_shortcode('[test_note]'),
            1,
            false,
        ];
        yield 'shortcode in a shortcode' => [
            static fn() => do_shortcode('[test_outer][test_note][/test_outer]'),
            2,
            false,
        ];
        yield 'shortcode in the tag of an element' => [
            static fn() => do_shortcode('<a title="[test_note]">a</a>'),
            1,
            true,
        ];
        yield 'shortcode in one in the tag of an element' => [
            static fn() => do_shortcode(
                '<a title="[test_outer][test_note][/test_outer]">a</a>',
            ),
            2,
            false,
        ];
        yield 'block' => [
            static fn() => do_blocks('<!-- wp:test/note /-->'),
            1,
            false,
        ];
        yield 'block in a block' => [
            static fn() => do_blocks(
                '<!-- wp:group --><!-- wp:test/note /--><!-- /wp:group -->',
            ),
            2,
            false,
        ];
        yield 'shortcode in an answer of an extension' => [
            static fn() => Extensions::calls()->make(
                static fn(): string => do_shortcode('[test_note]'),
            ),
            1,
            false,
        ];
        yield 'answer of an extension in a shortcode' => [
            static fn() => do_shortcode('[test_answer]'),
            0,
            false,
        ];
    }

    /**
     * @param \Closure(self): mixed $render
     */
    #[Test]
    #[DataProvider('renderings')]
    public function countsTheBlocksAndShortcodesAroundTheCode(
        \Closure $render,
        int $renderingCount,
        bool $isInHtmlTag,
    ): void {
        $note = function (): string {
            $this->note();

            return '';
        };
        add_shortcode('test_note', $note);
        add_shortcode(
            'test_outer',
            static fn(mixed $attributes, string $content): string
                => do_shortcode($content),
        );
        add_shortcode(
            'test_answer',
            static fn(): string => Extensions::calls()->make($note),
        );
        register_block_type('test/note', ['render_callback' => $note]);

        $render($this);

        foreach (['test_note', 'test_outer', 'test_answer'] as $shortcode) {
            remove_shortcode($shortcode);
        }

        unregister_block_type('test/note');
        self::assertCount(1, $this->noted);
        $nesting = $this->noted[0]->nesting(TextKind::Html);
        self::assertSame($renderingCount, $nesting->renderingCount);
        self::assertSame($isInHtmlTag, $nesting->isInHtmlTag);
    }

    /**
     * the code that starts a fiber runs its first part itself;
     * where other code goes on with the fiber,
     * nothing tells whether its text goes into the answer
     */
    #[Test]
    public function isolatesAPlainTextOfAFiberUntilOtherCodeResumesIt(): void
    {
        $fiber = new \Fiber(function (): void {
            $this->note();
            \Fiber::suspend();
            $this->note();
        });

        Extensions::calls()->make($fiber->start(...));
        Extensions::calls()->make($fiber->resume(...));

        self::assertSame(
            [Destination::Elsewhere, Destination::Page],
            $this->outermostOfNoted(TextKind::PlainText),
        );
        self::assertSame(
            [Destination::Elsewhere, Destination::Elsewhere],
            $this->outermostOfNoted(TextKind::Html),
        );
    }

    /**
     * a call of a filter in a fiber keeps its depth and its fiber
     * wherever other code goes on with the fiber
     */
    #[Test]
    public function givesACallOfAFiberTheSamePlaceWhereverItGoesOn(): void
    {
        add_filter('test_a', function (string $text): string {
            $this->note();
            \Fiber::suspend();
            $this->note();

            return $text;
        });
        $fiber = new \Fiber(
            static fn(): mixed => apply_filters('test_a', 'text'),
        );
        add_action('test_b', $fiber->resume(...));

        $fiber->start();
        do_action('test_b');

        self::assertSame(
            [['test_a'], ['test_a', 'test_b']],
            array_map(self::hooks(...), $this->noted),
        );

        foreach ($this->noted as $calls) {
            self::assertSame(1, $calls->innermost()?->depth);
            self::assertSame($fiber, $calls->innermost()->fiber);
        }
    }

    private function note(): void
    {
        $this->noted[] = self::hookCalls()->running();
    }

    /**
     * notes the calls as a callback of a filter
     */
    private function noting(string $text): string
    {
        $this->note();

        return $text;
    }

    /**
     * where a text of the kind goes that no call takes,
     * at each moment that the test noted:
     * `Destination::Elsewhere` where it has its values at once
     *
     * @return list<Destination>
     */
    private function outermostOfNoted(TextKind $textKind): array
    {
        return array_map(
            static fn(RunningCalls $calls): Destination
                => $calls->nesting($textKind)->outermost,
            $this->noted,
        );
    }

    private static function callbacksOf(string $hook): \WP_Hook
    {
        $filters = $GLOBALS['wp_filter'] ?? null;
        self::assertIsArray($filters);
        $callbacks = $filters[$hook] ?? null;
        self::assertInstanceOf(\WP_Hook::class, $callbacks);

        return $callbacks;
    }

    private static function filterCallback(): FilterCallback
    {
        return new FilterCallback(
            'test_a',
            TextKind::Html,
            static fn(FilterCallback $callback, mixed $text): mixed => $text,
        );
    }

    /**
     * the names of the hooks of the calls
     * that a plain text may become a part of
     *
     * @return list<string|null>
     */
    private static function hooks(RunningCalls $calls): array
    {
        return array_column($calls->enclosing(TextKind::PlainText), 'hookName');
    }

    /**
     * @return list<int>
     */
    private static function depths(RunningCalls $calls): array
    {
        return array_column($calls->enclosing(TextKind::PlainText), 'depth');
    }

    private static function hookCalls(): WordPressHookCalls
    {
        $hooks = new WordPressHooks();
        $wrongUseReports = new WordPressWrongUseReports();
        $isolatedHooks = new IsolatedHooks(
            $hooks,
            $wrongUseReports,
            new DisplayFilters($hooks, $wrongUseReports),
        );
        $isolatedHooks->read();

        return new WordPressHookCalls(
            $isolatedHooks,
            new EditRequests(new WordPressCurrentUser()),
        );
    }
}
