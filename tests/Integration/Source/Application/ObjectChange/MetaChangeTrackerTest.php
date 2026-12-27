<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Application\ObjectChange;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Source\Domain\Object\ObjectType;
use Polunich\Zminna\Tests\Integration\Source\Presentation\Hook\ChangeCallbacksTestCase;

final class MetaChangeTrackerTest extends ChangeCallbacksTestCase
{
    /**
     * the former key of the meta is not known then
     */
    #[Test]
    public function announcesEveryObjectWhereTheReadOfTheFormerKeyFailed(): void
    {
        $metaId = add_post_meta(5, 'former_key', '10');
        self::assertIsInt($metaId);
        $tracker = self::metaChangeTracker();
        $announcements = self::announcements();
        self::withBrokenQueries(
            "WHERE meta_id = {$metaId}",
            static fn() => $tracker
                ->beginRename(ObjectType::Post, $metaId, 'new_key'),
        );

        self::triggeredErrors(static fn() => $tracker
            ->announceChange(ObjectType::Post, $metaId, 5, 'new_key'));

        self::assertSame([['post', null]], $announcements->calls);
    }
}
