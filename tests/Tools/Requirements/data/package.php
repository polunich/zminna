<?php

declare(strict_types=1);

$length = mb_strlen('a');
$value = acme_function();

function zminna_package(): int
{
    return 1;
}

/**
 * @param \DOMNode $node
 * @return \PHPUnit\Framework\TestCase
 */
function zminna_documented(object $node): object
{
    return $node;
}
