<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Requirements\Data;

use DOMDocument;

use function ctype_digit;

final class Calls
{
    public function calls(string $text, object $value): mixed
    {
        $core = [
            strlen($text),
            \count([]),
            preg_match('/a/', $text),
            json_encode([]),
            $value instanceof \JsonSerializable,
            random_int(1, 2),
            \Random\IntervalBoundary::ClosedOpen,
            hash('sha256', $text),
            new \ReflectionClass(self::class),
            PHP_EOL,
            \PHP_INT_MAX,
            ENT_QUOTES,
            true,
            NULL,
            new \RuntimeException(),
            new \DateTimeImmutable(),
            local(),
            new Local(),
        ];
        $optional = [
            ctype_digit($text) || ctype_digit($text . '1'),
            \filter_var($text, FILTER_VALIDATE_INT),
            mb_strlen($text),
            new DOMDocument(),
            imap_open('', '', '', OP_READONLY),
            apd_breakpoint(1),
            Ctype_Alpha($text),
            new \domdocument(),
            acme_function(),
            ACME_CONSTANT,
        ];

        return [$core, $optional];
    }

    /**
     * @param \DOMElement $element
     * @return \ArrayObject<int, \DOMNode>
     */
    public function documented(object $element): object
    {
        return new \ArrayObject([$element]);
    }
}

final class Local {}

function local(): int
{
    return 1;
}
