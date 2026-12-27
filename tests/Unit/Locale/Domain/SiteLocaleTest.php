<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Locale\Domain;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Locale\Domain\SiteLocale;

final class SiteLocaleTest extends TestCase
{
    #[Test]
    public function givesItsCodeAsWordPressWritesIt(): void
    {
        $locale = new SiteLocale('pt-br', isTranslatedByWordPress: false);

        self::assertSame('pt_BR', $locale->code());
    }

    #[Test]
    public function refusesATextThatIsNoLocaleCode(): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException(
            'the text "" is no locale code. a locale code is letters,'
            . ' then parts of letters and digits after "_" or "-",'
            . ' such as "de_DE".',
        ));

        new SiteLocale('', isTranslatedByWordPress: true);
    }
}
