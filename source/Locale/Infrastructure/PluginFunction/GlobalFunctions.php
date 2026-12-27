<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Infrastructure\PluginFunction;

use Polunich\Zminna\Shared\Domain\MessageValue;

/**
 * the functions and static methods that PHP holds in the request
 *
 * @internal
 */
final readonly class GlobalFunctions implements PluginFunctions
{
    public function has(string $name): bool
    {
        return is_callable($name);
    }

    public function call(string $name, mixed ...$arguments): mixed
    {
        if (!is_callable($name)) {
            throw new \LogicException(sprintf(
                'the function %s is called, but no active plugin declares it.',
                json_encode($name, MessageValue::FLAGS),
            ));
        }

        return $name(...$arguments);
    }
}
