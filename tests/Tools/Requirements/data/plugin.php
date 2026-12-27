<?php

declare(strict_types=1);

const ACME_CONSTANT = 1;

function acme_function(): int
{
    return 1;
}

function acme_digits(string $text): bool
{
    return ctype_digit($text);
}

class Acme_Plugin {}

function acme_call(): int
{
    return acme_function();
}
