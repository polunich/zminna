<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Requirements\Data;

use DOMDocument;

final class Markup
{
    /**
     * @param \DOMElement $element
     */
    public function length(object $element, string $text): int
    {
        $document = new DOMDocument();

        return mb_strlen($text) + ($element instanceof \DOMNode ? 1 : 0)
            + $document->childNodes->length;
    }
}
