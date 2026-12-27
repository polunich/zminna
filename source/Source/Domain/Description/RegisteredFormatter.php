<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Domain\Description;

/**
 * a formatter as an editor sees it:
 * a built-in one, or one that a plugin or a theme registered
 *
 * @api
 */
final readonly class RegisteredFormatter
{
    /**
     * @internal
     */
    public function __construct(
        private string $name,
        private Description $description,
    ) {}

    /**
     * the name that tags give the formatter with the argument `format`
     */
    public function name(): string
    {
        return $this->name;
    }

    /**
     * the label of the formatter and its parameters
     */
    public function description(): Description
    {
        return $this->description;
    }
}
