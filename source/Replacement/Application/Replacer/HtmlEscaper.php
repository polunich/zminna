<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\Replacer;

/**
 * escapes the values that show in HTML
 *
 * @internal
 */
interface HtmlEscaper
{
    /**
     * the value escaped for HTML, with the entities already in it left alone
     */
    public function escaped(string $value): string;

    /**
     * the value escaped for HTML and then for a string of the JSON
     * in the delimiter of a block, which holds the attributes of the block:
     * the block reads the value escaped for HTML
     */
    public function escapedInBlockDelimiter(string $value): string;

    /**
     * the value escaped for a string of the JSON
     * that an attribute holds for a script, which shows the string as text:
     * the script reads the value as it is
     */
    public function escapedInInteractivityContext(string $value): string;
}
