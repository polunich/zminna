<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\SuspendedInvalidation;

use Polunich\Zminna\Shared\Application\ObjectReadException;
use Polunich\Zminna\Shared\Application\Sites;
use Polunich\Zminna\Shared\Domain\ObjectType;
use Polunich\Zminna\Source\Application\ObjectChange\CacheCleaning;
use Polunich\Zminna\Source\Application\ObjectChange\ObjectAnnouncer;
use Polunich\Zminna\Source\Application\ObjectChange\ValuesBySite;

/**
 * announces the posts and the terms that change
 * while the cleaning of the caches is suspended, as in an import,
 * and nothing where it is not: the cleaning then names what changes.
 * where the database fails to tell which ones change,
 * every object of the type is announced
 *
 * @internal
 */
final readonly class SuspendedChangeTracker
{
    /**
     * the IDs of the children of each post whose deletion is in progress,
     * or the failure of their read, by the ID of the post
     *
     * @var ValuesBySite<list<int>|ObjectReadException>
     */
    private ValuesBySite $childrenOfDeletedPosts;

    /**
     * the IDs of the posts of each user that another one takes over,
     * or the failure of their read, by the ID of the user
     *
     * @var ValuesBySite<list<int>|ObjectReadException>
     */
    private ValuesBySite $postsOfFormerAuthors;

    public function __construct(
        private ObjectAnnouncer $objectAnnouncer,
        private CacheCleaning $cacheCleaning,
        private PostIds $postIds,
        private TermIds $termIds,
        Sites $sites,
    ) {
        $this->childrenOfDeletedPosts = new ValuesBySite($sites);
        $this->postsOfFormerAuthors = new ValuesBySite($sites);
    }

    /**
     * announces every value of the objects
     *
     * @param list<int> $ids
     */
    public function announceObjects(ObjectType $type, array $ids): void
    {
        $this->announce($type, $ids);
    }

    /**
     * announces every value of the terms
     * that have the IDs in their taxonomy
     *
     * @param list<int> $termTaxonomyIds
     */
    public function announceTermsInTaxonomy(array $termTaxonomyIds): void
    {
        if ($this->cacheCleaning->isSuspended()) {
            $this->announce(ObjectType::Term, self::readIds(
                fn(): array
                    => $this->termIds->ofTermTaxonomies($termTaxonomyIds),
            ));
        }
    }

    /**
     * notes the children of a post before it is deleted
     * and they get its parent
     */
    public function beginDeletion(int $postId): void
    {
        if ($this->cacheCleaning->isSuspended()) {
            $this->childrenOfDeletedPosts->set($postId, self::readIds(
                fn(): array => $this->postIds->childrenOf($postId),
            ));
        }
    }

    /**
     * announces a deleted post and the children that got its parent
     */
    public function endDeletion(int $postId): void
    {
        $childIds = $this->childrenOfDeletedPosts->get($postId) ?? [];
        $this->childrenOfDeletedPosts->remove($postId);
        $this->announce(
            ObjectType::Post,
            is_array($childIds) ? [$postId, ...$childIds] : $childIds,
        );
    }

    /**
     * notes the posts of a user before another one takes them over
     */
    public function beginReassignment(int $userId): void
    {
        if ($this->cacheCleaning->isSuspended()) {
            $this->postsOfFormerAuthors->set($userId, self::readIds(
                fn(): array => $this->postIds->ofAuthor($userId),
            ));
        }
    }

    /**
     * announces the posts of a user that another one took over,
     * and does nothing while the user still has posts:
     * the end may be told before the posts move.
     * the posts stay noted where a read fails to tell whether they moved,
     * since a later end may tell it
     */
    public function endReassignment(int $userId): void
    {
        $postIds = $this->postsOfFormerAuthors->get($userId) ?? [];

        if ($postIds === []) {
            return;
        }

        try {
            $hasPosts = $this->postIds->hasAnyOfAuthor($userId);
        } catch (ObjectReadException $exception) {
            $this->announce(ObjectType::Post, $exception);

            return;
        }

        if (!$hasPosts) {
            $this->postsOfFormerAuthors->remove($userId);
            $this->announce(ObjectType::Post, $postIds);
        }
    }

    /**
     * announces every value of the objects,
     * or of every object of the type where the read of their IDs failed
     *
     * @param list<int>|ObjectReadException $ids
     */
    private function announce(
        ObjectType $type,
        array|ObjectReadException $ids,
    ): void {
        if (!$this->cacheCleaning->isSuspended()) {
            return;
        }

        if ($ids instanceof ObjectReadException) {
            $this->objectAnnouncer->announceUnreadObjects($ids, $type);
        } else {
            $this->objectAnnouncer->announceObjects($type, $ids);
        }
    }

    /**
     * the IDs that the read gives, or its failure
     *
     * @param \Closure(): list<int> $read
     *
     * @return list<int>|ObjectReadException
     */
    private static function readIds(
        \Closure $read,
    ): array|ObjectReadException {
        try {
            return $read();
        } catch (ObjectReadException $exception) {
            return $exception;
        }
    }
}
