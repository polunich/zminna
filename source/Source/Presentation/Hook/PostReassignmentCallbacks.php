<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Presentation\Hook;

use Polunich\Zminna\Shared\Application\Sites;
use Polunich\Zminna\Shared\Presentation\Hook\GuardedCallback;
use Polunich\Zminna\Shared\Presentation\Hook\HookArguments;
use Polunich\Zminna\Source\Application\ObjectChange\ObjectAnnouncer;
use Polunich\Zminna\Source\Application\ObjectChange\ValuesBySite;
use Polunich\Zminna\Source\Domain\Object\ObjectType;

/**
 * announces the users who take over the posts of a user
 * that WordPress deletes or removes from a site.
 * WordPress gives them the posts through SQL.
 * `deleted_user` tells of the end of a deletion;
 * no action does so for a removal from a site of a network,
 * which cleans the cache of the removed user last
 *
 * @internal
 */
final readonly class PostReassignmentCallbacks
{
    /**
     * the IDs of the users who take over the posts of a user
     * that WordPress removes from a site, by the ID of the removed user
     *
     * @var ValuesBySite<int>
     */
    private ValuesBySite $newAuthors;

    public function __construct(
        private ObjectAnnouncer $objectAnnouncer,
        Sites $sites,
    ) {
        $this->newAuthors = new ValuesBySite($sites);
    }

    public function addHooks(): void
    {
        GuardedCallback::add(
            'deleted_user',
            fn(mixed $id, mixed $newAuthorId) => $this->objectAnnouncer
                ->announceObjects(
                    ObjectType::User,
                    HookArguments::ids($newAuthorId),
                ),
            10,
            2,
        );
        GuardedCallback::add(
            'remove_user_from_blog',
            fn(mixed $id, mixed $siteId, mixed $newAuthorId) => $this
                ->noteNewAuthor($id, $newAuthorId),
            10,
            3,
        );
        GuardedCallback::add(
            'clean_user_cache',
            fn(mixed $id) => $this->announceNewAuthor($id),
        );
    }

    /**
     * notes the user who takes over the posts of the removed one,
     * none for an ID of no user, as WordPress gives 0 for nobody
     */
    private function noteNewAuthor(mixed $userId, mixed $newAuthorId): void
    {
        $id = HookArguments::id($userId);
        $newId = HookArguments::id($newAuthorId);

        if ($id !== null && $newId !== null) {
            $this->newAuthors->set($id, $newId);
        }
    }

    /**
     * announces the user who took over the posts of the removed one.
     * they stay noted, since another callback of the removal
     * may clean the cache of the removed user before WordPress moves the posts,
     * and no action tells the end of the removal
     */
    private function announceNewAuthor(mixed $userId): void
    {
        $id = HookArguments::id($userId);
        $newAuthorId = $id === null
            ? null
            : $this->newAuthors->get($id);

        if ($newAuthorId !== null) {
            $this->objectAnnouncer
                ->announceObjects(ObjectType::User, [$newAuthorId]);
        }
    }
}
