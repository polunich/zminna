<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Style;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Tools\Style\TextReader;

final class TextReaderTest extends TestCase
{
    /**
     * the rules of style would otherwise judge an empty text,
     * not the code of the file
     */
    #[Test]
    public function refusesAFileThatCannotBeRead(): void
    {
        $file = __DIR__ . '/data/absent.php';

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage($file);

        (new TextReader())->text($file);
    }
}
