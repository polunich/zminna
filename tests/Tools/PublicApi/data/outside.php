<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\PublicApi\Data\Outside;

use Polunich\Zminna\Tests\Tools\PublicApi\Data\Surface\Hidden;

final class Unmarked
{
    /**
     * @api
     * @internal
     */
    public function both(): void {}
}

trait Kept {}

/**
 * @api
 */
final class Api
{
    public function returns(): Hidden
    {
        return new Hidden();
    }
}
