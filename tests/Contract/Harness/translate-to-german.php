<?php

declare(strict_types=1);

/**
 * what the translation services of the tests make of an english text:
 * the german words for those that they know, and `#` for each digit,
 * so that a page shows which digits a plugin gave to its service.
 * markup, entities and the marks of the plugins stay as they are
 */
function translateToGerman(string $text): string
{
    $withoutDigits = preg_replace_callback(
        '/<[^>]*>|&[^;\s]*;|__WG_WORD_\d+__|1TP\d+T|\d/',
        static fn(array $match): string
            => strlen($match[0]) === 1 ? '#' : $match[0],
        $text,
    );

    return strtr((string) $withoutDigits, [
        'Blue mug' => 'Blaue Tasse',
        'in stock' => 'auf Lager',
        'Mugs' => 'Tassen',
        'Price' => 'Preis',
        'now' => 'jetzt',
    ]);
}
