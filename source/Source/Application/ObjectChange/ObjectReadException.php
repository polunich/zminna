<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\ObjectChange;

/**
 * the database failed at a read of objects,
 * so that nothing tells which objects it would have given;
 * the message is the one of the database, where it gives one
 *
 * @internal
 */
final class ObjectReadException extends \RuntimeException {}
