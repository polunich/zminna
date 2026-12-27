<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Shared\Presentation\RestApi;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\WpJsonApi\Codec\ObjectCodec;
use Polunich\WpJsonApi\Codec\StringCodec;
use Polunich\Zminna\Shared\Presentation\RestApi\RequiredMembers;

final class RequiredMembersTest extends TestCase
{
    #[Test]
    public function requiresEachMemberOfTheObject(): void
    {
        $value = new StringCodec();
        $label = new StringCodec();

        self::assertEquals(
            new ObjectCodec(
                ['value' => $value, 'label' => $label],
                ['value', 'label'],
            ),
            RequiredMembers::codec(['value' => $value, 'label' => $label]),
        );
    }
}
