<?php

declare(strict_types=1);

namespace Polunich\Zminna\Shared\Domain;

/**
 * the engine of regular expressions gave up a search,
 * as at its limit of backtracking; the message is the one of PHP
 *
 * @internal
 */
final class PcreException extends \RuntimeException {}
