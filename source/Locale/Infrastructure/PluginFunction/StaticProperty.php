<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Infrastructure\PluginFunction;

/**
 * a static property of a class of a translation plugin,
 * which holds a state that no function of the plugin gives back,
 * so that the state can be replaced for a while.
 * the property may be private
 *
 * @internal
 */
final readonly class StaticProperty
{
    public function __construct(
        private string $className,
        private string $name,
    ) {}

    /**
     * whether the class is loaded and declares the property as a static one
     */
    public function exists(): bool
    {
        return $this->reflection() !== null;
    }

    /**
     * the value, of any type, or null where the property does not exist
     */
    public function value(): mixed
    {
        return $this->reflection()?->getValue();
    }

    /**
     * sets the value where the property exists
     */
    public function setValue(mixed $value): void
    {
        $this->reflection()?->setValue(null, $value);
    }

    private function reflection(): ?\ReflectionProperty
    {
        if (!class_exists($this->className)) {
            return null;
        }

        $class = new \ReflectionClass($this->className);

        if (!$class->hasProperty($this->name)) {
            return null;
        }

        $property = $class->getProperty($this->name);

        return $property->isStatic() ? $property : null;
    }
}
