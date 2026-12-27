<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Domain;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Replacement\Domain\PublicApiHooks;

final class PublicApiHooksTest extends TestCase
{
    #[Test]
    public function containAHookOfThePublicApi(): void
    {
        self::assertTrue(PublicApiHooks::contain('zminna_value_text'));
    }

    /**
     * an add-on may start the names of its hooks with `zminna_` as well
     */
    #[Test]
    public function containNoHookThatOnlyStartsLikeOne(): void
    {
        self::assertFalse(PublicApiHooks::contain('zminna_shop_card'));
        self::assertFalse(PublicApiHooks::contain('zminna_'));
    }
}
