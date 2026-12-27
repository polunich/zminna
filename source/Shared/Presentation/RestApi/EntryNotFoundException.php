<?php

declare(strict_types=1);

namespace Polunich\Zminna\Shared\Presentation\RestApi;

use Psr\Container\NotFoundExceptionInterface;

/**
 * a route names a handler or a permission
 * that the container does not hold
 *
 * @internal
 */
final class EntryNotFoundException extends \OutOfBoundsException implements
    NotFoundExceptionInterface {}
