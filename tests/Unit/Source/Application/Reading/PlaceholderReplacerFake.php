<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Application\Reading;

use Polunich\Zminna\Source\Application\Reading\PlaceholderReplacer;

/**
 * replaces the strings that a test names as placeholders,
 * and records the texts that it is given
 */
final class PlaceholderReplacerFake implements PlaceholderReplacer
{
    /**
     * @var array<string, string>
     */
    public array $values = [];

    /**
     * @var list<string>
     */
    public array $texts = [];

    public function replace(string $text): string
    {
        $this->texts[] = $text;

        return strtr($text, $this->values);
    }
}
