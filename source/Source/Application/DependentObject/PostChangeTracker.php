<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\DependentObject;

use Polunich\Zminna\Shared\Application\Sites;
use Polunich\Zminna\Source\Application\ObjectChange\CacheCleaning;
use Polunich\Zminna\Source\Application\ObjectChange\ObjectAnnouncer;
use Polunich\Zminna\Source\Application\ObjectChange\ObjectReadException;
use Polunich\Zminna\Source\Application\ObjectChange\ValuesBySite;
use Polunich\Zminna\Source\Domain\Object\ObjectType;
use Polunich\Zminna\Source\Domain\Object\PostChange;

/**
 * announces the objects that depend on a post that changes:
 * those of which a visitor sees more or less, such as its comments.
 * the fields of a post stay noted while its updates are in progress,
 * and its deletion ends the updates that failed.
 * where the database fails to tell what depends on the post,
 * every object is announced that may depend on one
 *
 * @internal
 */
final class PostChangeTracker
{
    /**
     * the type and the IDs of the objects that depend on each post
     * whose deletion is in progress, or the failure of their read,
     * by the ID of the post
     *
     * @var ValuesBySite<
     *     list<array{ObjectType, list<int>}>|ObjectReadException,
     * >
     */
    private readonly ValuesBySite $dependentsOfDeletedPosts;

    /**
     * the fields of each post whose update is in progress,
     * by the ID of the post: as its last announced change left them,
     * or as they were when its first update began.
     * where their last read failed, its failure stands in place of them:
     * nothing tells then from which fields the next change runs
     *
     * @var ValuesBySite<
     *     non-empty-array<value-of<PostChange::FIELDS>, mixed>
     *         |ObjectReadException,
     * >
     */
    private readonly ValuesBySite $announcedFields;

    /**
     * how many updates of each post are in progress, one inside another,
     * by the ID of the post.
     * nothing tells the end of an update that fails,
     * which leaves its count and the fields of its post
     *
     * @var ValuesBySite<positive-int>
     */
    private readonly ValuesBySite $updateCounts;

    public function __construct(
        private readonly ObjectAnnouncer $objectAnnouncer,
        private readonly DependentObjects $dependentObjects,
        private readonly StoredPosts $storedPosts,
        private readonly CacheCleaning $cacheCleaning,
        Sites $sites,
    ) {
        $this->dependentsOfDeletedPosts = new ValuesBySite($sites);
        $this->announcedFields = new ValuesBySite($sites);
        $this->updateCounts = new ValuesBySite($sites);
    }

    /**
     * counts the update that begins,
     * and announces what an update around it wrote and has yet to tell of,
     * before this one writes the next change
     */
    public function beginUpdate(int $postId): void
    {
        $updateCount = $this->updateCounts->get($postId) ?? 0;
        $this->updateCounts->set($postId, $updateCount + 1);
        $this->announceStoredChange($postId, null);
    }

    /**
     * announces the change of the update that ends,
     * and forgets the fields of the post
     * unless an update around this one has yet to end
     *
     * @param array<mixed>|null $before the fields before the update,
     *        or null where they are not known, which announces nothing.
     *        the fields in `$announcedFields` are taken first:
     *        another update may have changed the post
     *        since the given ones were read
     */
    public function endUpdate(int $postId, ?array $before): void
    {
        if ($before !== null) {
            $this->announceStoredChange($postId, $before);
        }

        $updateCount = ($this->updateCounts->get($postId) ?? 0) - 1;

        if ($updateCount > 0) {
            $this->updateCounts->set($postId, $updateCount);
        } else {
            $this->updateCounts->remove($postId);
            $this->announcedFields->remove($postId);
        }
    }

    /**
     * announces the change of the status of a post.
     * where the database holds another status than `$announcedFields`,
     * the change runs from those fields to the stored ones;
     * otherwise it is the change of the given status,
     * with the other fields as the database holds them.
     * a read of the noted fields that failed has every dependent announced,
     * which leaves nothing to announce for the status
     */
    public function changeStatus(
        int $postId,
        string $before,
        string $after,
    ): void {
        if ($before === $after) {
            return;
        }

        $announced = $this->announcedFields->get($postId);

        if ($announced !== null) {
            $this->announceStoredChange($postId, null);
            $stored = $this->announcedFields->get($postId) ?? $announced;

            if (
                $announced instanceof ObjectReadException
                || $stored instanceof ObjectReadException
                || $stored['post_status'] !== $announced['post_status']
            ) {
                return;
            }
        }

        $this->announceFieldChange(
            $postId,
            ['post_status' => $before],
            ['post_status' => $after],
        );
    }

    /**
     * announces the change of a post to the type that the database holds.
     * the former type is not known, so the change holds none
     */
    public function changeType(int $postId): void
    {
        $this->announceFieldChange($postId, ['post_type' => null], []);
    }

    /**
     * announces the change of an attachment that got another parent or none,
     * whose status it takes
     */
    public function changeParent(int $attachmentId): void
    {
        $this->announce(PostChange::ofInheritedStatus([$attachmentId]));
    }

    /**
     * has the attachments of the post announced,
     * where some got it as their parent while their cache was not cleaned:
     * the cleaning names each of them
     */
    public function refreshAttachments(int $postId): void
    {
        try {
            $this->cacheCleaning->cleanAttachments($postId);
        } catch (ObjectReadException $exception) {
            $this->announceEveryDependent($exception);
        }
    }

    /**
     * notes the objects that depend on a post before it is deleted.
     * the deletion of a post moves its attachments to the parent of the post
     * without cleaning their caches;
     * that of an attachment leaves its attachments with a parent that is gone
     *
     * @param array<mixed> $fields the fields of the post
     */
    public function beginDeletion(int $postId, array $fields): void
    {
        $change = PostChange::between($postId, $fields, []);
        $dependents = [];

        try {
            foreach ($this->dependentObjects->ids($change) as $type => $ids) {
                $dependents[] = [$type, iterator_to_array($ids, false)];
            }
        } catch (ObjectReadException $exception) {
            $dependents = $exception;
        }

        $this->dependentsOfDeletedPosts->set($postId, $dependents);
    }

    /**
     * announces the objects that depended on a deleted post,
     * once it no longer counts among the posts of its author,
     * and removes everything noted of the post
     */
    public function endDeletion(int $postId): void
    {
        $dependents = $this->dependentsOfDeletedPosts->get($postId) ?? [];
        $this->dependentsOfDeletedPosts->remove($postId);
        $this->announcedFields->remove($postId);
        $this->updateCounts->remove($postId);

        if ($dependents instanceof ObjectReadException) {
            $this->announceEveryDependent($dependents);

            return;
        }

        foreach ($dependents as [$type, $ids]) {
            $this->objectAnnouncer->announceObjects($type, $ids);
        }
    }

    /**
     * announces what depends on the change of a post
     * from the fields announced last to those that it has
     *
     * @param array<mixed>|null $before the fields before the change,
     *        for a post without announced ones, or null for no change
     */
    private function announceStoredChange(int $postId, ?array $before): void
    {
        $announced = $this->announcedFields->get($postId) ?? $before;

        try {
            $after = $this->storedPosts->fields($postId);
        } catch (ObjectReadException $exception) {
            $this->announcedFields->set($postId, $exception);
            $this->announceEveryDependent($exception);

            return;
        }

        if ($after === null) {
            return;
        }

        $this->announcedFields->set($postId, $after);

        if ($announced instanceof ObjectReadException) {
            $this->announceEveryDependent($announced);

            return;
        }

        $this->announce(
            PostChange::between($postId, $announced ?? $after, $after),
        );
    }

    /**
     * announces what depends on the change of the fields of a post,
     * whose other fields are as the database holds them
     *
     * @param array<value-of<PostChange::FIELDS>, mixed> $before
     * @param array<value-of<PostChange::FIELDS>, mixed> $after
     */
    private function announceFieldChange(
        int $postId,
        array $before,
        array $after,
    ): void {
        try {
            $fields = $this->storedPosts->fields($postId) ?? [];
        } catch (ObjectReadException $exception) {
            $this->announceEveryDependent($exception);

            return;
        }

        $this->announce(PostChange::between(
            $postId,
            [...$fields, ...$before],
            [...$fields, ...$after],
        ));
    }

    private function announce(PostChange $change): void
    {
        try {
            foreach ($this->dependentObjects->ids($change) as $type => $ids) {
                $this->objectAnnouncer->announceObjects($type, $ids);
            }
        } catch (ObjectReadException $exception) {
            $this->announceEveryDependent($exception);
        }
    }

    /**
     * announces every object that may depend on a post,
     * where a read failed that would have told which ones do
     */
    private function announceEveryDependent(
        ObjectReadException $exception,
    ): void {
        $this->objectAnnouncer
            ->announceUnreadObjects($exception, ...DependentObjects::TYPES);
    }
}
