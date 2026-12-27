<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Replacement\Infrastructure\TextSink;

use Polunich\Zminna\Replacement\Infrastructure\TextSink\HtmlTagProcessor;

/**
 * keeps the bookmark it is given
 * in place of each bookmark that WordPress sets,
 * as a version of WordPress that keeps its bookmarks
 * in another shape would
 */
final class HtmlTagProcessorStub extends HtmlTagProcessor
{
    public function __construct(string $html, private readonly mixed $bookmark)
    {
        parent::__construct($html);
    }

    /**
     * @param string $name
     */
    public function set_bookmark($name): bool
    {
        $isSet = (bool) parent::set_bookmark($name);
        // @phpstan-ignore assign.propertyType (a shape that WordPress lacks)
        $this->bookmarks[$name] = $this->bookmark;

        return $isSet;
    }
}
