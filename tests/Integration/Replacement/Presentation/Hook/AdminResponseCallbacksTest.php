<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Replacement\Presentation\Hook;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Application\TranslationPlugin\Plugins;
use Polunich\Zminna\Locale\Application\TranslationPlugin\ShownValues;
use Polunich\Zminna\Replacement\Application\Edit\EditedTexts;
use Polunich\Zminna\Replacement\Application\Replacer\PlaceholderReplacer;
use Polunich\Zminna\Replacement\Application\Replacer\TagResolver;
use Polunich\Zminna\Replacement\Application\Replacer\WrittenCharacterReferences;
use Polunich\Zminna\Replacement\Infrastructure\WordPressFailureReports;
use Polunich\Zminna\Replacement\Infrastructure\WordPressHtmlEscaper;
use Polunich\Zminna\Replacement\Presentation\Hook\AdminResponseCallbacks;
use Polunich\Zminna\Shared\Infrastructure\WordPressSites;
use Polunich\Zminna\Tests\Extensions;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;
use Polunich\Zminna\Tests\Integration\Source\Application\InMemorySource;
use Polunich\Zminna\Tests\Unit\Replacement\Application\TagDisplay\ServedRequestStub;

/**
 * the responses of the REST API whose data holds a placeholder
 * that a block or other code left in a text
 */
final class AdminResponseCallbacksTest extends WordPressTestCase
{
    private ServedRequestStub $servedRequest;

    protected function setUp(): void
    {
        parent::setUp();

        $this->servedRequest = new ServedRequestStub();
        $tagDisplayPolicy = self::currentRequest($this->servedRequest);
        $placeholders = self::placeholders();
        (new AdminResponseCallbacks(new EditedTexts(
            $tagDisplayPolicy,
            self::openFrames($tagDisplayPolicy),
            $placeholders,
            new PlaceholderReplacer(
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
                new WrittenCharacterReferences(),
            ),
        )))->addHooks();
        rest_get_server();
        register_rest_route('zminna-test/v1', '/kept', [
            'methods' => 'GET',
            'permission_callback' => '__return_true',
            'callback' => static fn(): array => [
                'id' => 5,
                'title' => ['rendered' => 't ' . self::valuePlaceholder('k')],
            ],
        ]);
    }

    /**
     * the block editor shows the author the tags of a text
     * that a block renders on the server
     */
    #[Test]
    public function givesTheTagsBackInTheDataThatARequestForTheAdminShows(
    ): void {
        $this->servedRequest->isForTheAdmin = true;

        self::assertSame(
            [
                'id' => 5,
                'title' => ['rendered' => 't ' . InMemorySource::tag('k')],
            ],
            self::data(),
        );
    }

    #[Test]
    public function keepsTheDataOfARequestForTheSite(): void
    {
        self::assertSame(
            [
                'id' => 5,
                'title' => ['rendered' => 't ' . self::valuePlaceholder('k')],
            ],
            self::data(),
        );
    }

    /**
     * a callback of other code reads the data, as for a cache,
     * and may render a text into it
     */
    #[Test]
    public function givesTheTagsBackAroundTheCallbacksOfOtherCode(): void
    {
        $this->servedRequest->isForTheAdmin = true;
        $seen = null;
        add_filter(
            'rest_request_after_callbacks',
            static function (mixed $response) use (&$seen): mixed {
                $seen = $response instanceof \WP_REST_Response
                    ? $response->get_data()
                    : $response;

                return ['excerpt' => 'e ' . self::valuePlaceholder('k')];
            },
        );

        $data = self::data();

        self::assertSame(
            [
                'id' => 5,
                'title' => ['rendered' => 't ' . InMemorySource::tag('k')],
            ],
            $seen,
        );
        self::assertSame(['excerpt' => 'e ' . InMemorySource::tag('k')], $data);
    }

    #[Test]
    public function givesTheTagsBackAfterACallbackThatRemovedItself(): void
    {
        $this->servedRequest->isForTheAdmin = true;
        add_filter(
            'rest_request_after_callbacks',
            static fn(): array => [
                'excerpt' => 'e ' . self::valuePlaceholder('k'),
            ],
        );
        self::addCallbackThatRemovesItself(
            'rest_request_after_callbacks',
            PHP_INT_MAX - 1,
        );

        self::assertSame(
            ['excerpt' => 'e ' . InMemorySource::tag('k')],
            self::data(),
        );
    }

    /**
     * the data that the route of the tests answers with
     */
    private static function data(): mixed
    {
        return rest_do_request(
            new \WP_REST_Request('GET', '/zminna-test/v1/kept'),
        )->get_data();
    }
}
