<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Domain\Description;

/**
 * a source as an editor sees it:
 * a built-in one, or one that a plugin or a theme registered
 *
 * @api
 */
final readonly class RegisteredSource
{
    /**
     * @internal
     *
     * @param list<string> $requestDataKeys
     */
    public function __construct(
        private string $name,
        private ?Description $description,
        private array $requestDataKeys,
        private bool $isSearchable,
    ) {}

    /**
     * the name that tags give the source
     */
    public function name(): string
    {
        return $this->name;
    }

    /**
     * how the source describes its parameters,
     * or null when it does not, or fails to
     */
    public function description(): ?Description
    {
        return $this->description;
    }

    /**
     * the keys of the request data that its values depend on;
     * a preview of its tags takes a value under each of them
     *
     * @return list<string>
     */
    public function requestDataKeys(): array
    {
        return $this->requestDataKeys;
    }

    /**
     * whether the source finds values of its parameters for a search text
     */
    public function isSearchable(): bool
    {
        return $this->isSearchable;
    }
}
