<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Application\ObjectChange;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Source\Application\ObjectChange\ValuesBySite;
use Polunich\Zminna\Tests\Unit\Shared\Application\SitesStub;

final class ValuesBySiteTest extends TestCase
{
    #[Test]
    public function keepsTheValuesOfTwoSitesUnderOneKeyApart(): void
    {
        $sites = new SitesStub();
        /** @var ValuesBySite<string> $values */
        $values = new ValuesBySite($sites);
        $values->set(5, 'first site');
        $sites->currentId = 2;
        $beforeSetting = $values->get(5);
        $values->set(5, 'second site');
        $ofSecondSite = $values->get(5);
        $values->remove(5);
        $afterRemoval = $values->get(5);

        $sites->currentId = 1;

        self::assertSame(
            [null, 'second site', null, 'first site'],
            [$beforeSetting, $ofSecondSite, $afterRemoval, $values->get(5)],
        );
    }

    #[Test]
    public function keepsTheOtherValuesOfASiteWhenOneIsRemoved(): void
    {
        /** @var ValuesBySite<string> $values */
        $values = new ValuesBySite(new SitesStub());
        $values->set(5, 'five');
        $values->set(6, 'six');

        $values->remove(5);

        self::assertSame([null, 'six'], [$values->get(5), $values->get(6)]);
    }
}
