<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Presentation\Hook;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Source\Presentation\Hook\AttachmentChangeCallbacks;
use Polunich\Zminna\Tests\Integration\ActionSpy;
use Polunich\Zminna\Tests\Integration\Source\AnnouncementTestCase;

final class AttachmentChangeCallbacksTest extends AnnouncementTestCase
{
    /**
     * WordPress attaches and detaches the media of its library through SQL,
     * and fires no action of an update
     */
    #[Test]
    public function announcesTheCommentsOfAnAttachmentThatTheMediaLibraryDetaches(): void
    {
        $draftId = self::factory()->post->create(['post_status' => 'draft']);
        $attachmentId = self::attachment($draftId);
        $commentId = self::approvedComment($attachmentId);
        wp_set_current_user(
            self::factory()->user->create(['role' => 'administrator']),
        );
        $announcements = self::listen();
        require_once ABSPATH . 'wp-admin/includes/media.php';
        $_REQUEST['media'] = [(string) $attachmentId];
        $redirect = new \RuntimeException('the library redirects.');
        add_filter(
            'wp_redirect',
            static fn(): never => throw $redirect,
        );

        try {
            wp_media_attach_action($draftId, 'detach');
        } catch (\RuntimeException $error) {
            self::assertSame($redirect, $error);
        } finally {
            unset($_REQUEST['media']);
        }

        self::assertSame(
            [['comment', [self::object($commentId)]]],
            $announcements->calls,
        );
    }

    /**
     * the methods of XML-RPC that attach to a draft the unattached media
     * that its text names, each with its arguments
     * for the ID of a draft and a text,
     * and with the status of the post when WordPress has attached them
     *
     * @return iterable<string, array{
     *     string,
     *     \Closure(int, string): list<mixed>,
     *     string,
     * }>
     */
    public static function methodsThatAttach(): iterable
    {
        yield 'blogger.newPost' => [
            'blogger.newPost',
            static fn(int $id, string $text): array
                => [1, 1, 'editor', 'secret', $text, false],
            'draft',
        ];
        yield 'blogger.editPost' => [
            'blogger.editPost',
            static fn(int $id, string $text): array
                => [1, $id, 'editor', 'secret', $text, false],
            'draft',
        ];
        yield 'metaWeblog.newPost' => [
            'metaWeblog.newPost',
            static fn(int $id, string $text): array
                => [1, 'editor', 'secret', ['description' => $text], false],
            'draft',
        ];
        yield 'metaWeblog.editPost' => [
            'metaWeblog.editPost',
            static fn(int $id, string $text): array
                => [$id, 'editor', 'secret', ['description' => $text], false],
            'draft',
        ];
        yield 'wp.newPost' => [
            'wp.newPost',
            static fn(int $id, string $text): array
                => [1, 'editor', 'secret', ['post_content' => $text]],
            'auto-draft',
        ];
        yield 'wp.editPost' => [
            'wp.editPost',
            static fn(int $id, string $text): array
                => [1, 'editor', 'secret', $id, ['post_content' => $text]],
            'draft',
        ];
    }

    /**
     * XML-RPC attaches media through SQL
     * and leaves them in the cache without their parent.
     * a listener that reads the values anew
     * gets those of the media of a draft, which a visitor does not see,
     * or of the automatic draft that a new post is until WordPress writes it
     *
     * @param \Closure(int, string): list<mixed> $arguments
     */
    #[Test]
    #[DataProvider('methodsThatAttach')]
    public function announcesTheCommentsOfMediaThatXmlRpcAttaches(
        string $method,
        \Closure $arguments,
        string $status,
    ): void {
        require_once ABSPATH . 'wp-includes/class-IXR.php';
        require_once ABSPATH . 'wp-includes/class-wp-xmlrpc-server.php';
        $userId = self::factory()->user->create([
            'role' => 'administrator',
            'user_login' => 'editor',
            'user_pass' => 'secret',
        ]);
        $draftId = self::factory()->post->create([
            'post_author' => $userId,
            'post_status' => 'draft',
        ]);
        $attachmentId = self::attachment(0);
        $commentId = self::approvedComment($attachmentId);
        self::assertSame('publish', get_post_status($attachmentId));
        self::listen();
        $statuses = [];
        add_action(
            'zminna_values_changed',
            static function (
                string $source,
                ?array $argumentSets,
            ) use ($attachmentId, $commentId, &$statuses): void {
                if (
                    $source === 'comment'
                    && self::arguments($argumentSets)
                        === [self::object($commentId)]
                ) {
                    $statuses[] = get_post_status($attachmentId);
                }
            },
            10,
            2,
        );
        $server = new \wp_xmlrpc_server();
        $server->callbacks = $server->methods;

        $result = $server->call($method, $arguments(
            $draftId,
            '<title>cats</title><category>1</category>'
                . get_the_guid($attachmentId),
        ));

        self::assertNotInstanceOf(\IXR_Error::class, $result);
        self::assertSame($status, end($statuses));
    }

    private static function listen(): ActionSpy
    {
        (new AttachmentChangeCallbacks(self::postChangeTracker()))
            ->addHooks();

        return self::announcements();
    }
}
