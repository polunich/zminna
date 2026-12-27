<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Infrastructure;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Source\Infrastructure\WordPressCurrentUser;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

final class WordPressCurrentUserTest extends WordPressTestCase
{
    #[Test]
    public function letsAUserWithTheCapabilityAnnounceChanges(): void
    {
        $user = self::factory()->user->create_and_get();
        self::assertInstanceOf(\WP_User::class, $user);
        $user->add_cap('zminna_announce_changes');
        wp_set_current_user($user->ID);

        self::assertTrue((new WordPressCurrentUser())->canAnnounceChanges());
    }

    /**
     * on a network a super admin holds every capability,
     * but an administrator of a site only those of the role
     */
    #[Test]
    public function letsNoAdministratorOfASiteAnnounceChanges(): void
    {
        wp_set_current_user(
            self::factory()->user->create(['role' => 'administrator']),
        );

        self::assertFalse((new WordPressCurrentUser())->canAnnounceChanges());
    }
}
