<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\Editor;

use Polunich\Zminna\Source\Application\InputCheck;
use Polunich\Zminna\Source\Application\Report\Notification;
use Polunich\Zminna\Source\Application\Report\WrongUse;
use Polunich\Zminna\Source\Domain\Names;
use Polunich\Zminna\Tag\Domain\Writer\Writer;

/**
 * writes a tag from its parts for an editor,
 * so that the editor needs no grammar of its own.
 * the grammar alone decides which parts a tag may have:
 * no source is read, and a preview of the tag tells whether it has a value
 *
 * @internal
 */
final readonly class WriteTag
{
    private Names $names;

    private InputCheck $inputCheck;

    public function __construct()
    {
        $this->names = new Names();
        $this->inputCheck = new InputCheck();
    }

    /**
     * the text of the tag, or null when a part of it is refused:
     * each name that no source, formatter or argument may have,
     * and each value outside the grammar, goes to the notification
     *
     * @param array<mixed> $arguments the texts of the arguments
     *        that the source gets, by name
     * @param array<mixed> $formatArguments the texts of the arguments
     *        that the formatter gets,
     *        by their names without the prefix `format_`
     */
    public function __invoke(
        string $source,
        array $arguments,
        ?string $format,
        array $formatArguments,
        bool $opensFallback,
        Notification $notification,
    ): ?string {
        if (!$this->names->accepts($source)) {
            $notification->add(WrongUse::InvalidSourceName, $source);
        }

        $acceptedArguments = $this->inputCheck
            ->arguments($arguments, $notification);

        if ($format !== null && !$this->names->accepts($format)) {
            $notification->add(WrongUse::InvalidFormatterName, $format);
        }

        $acceptedFormatArguments = $this->inputCheck
            ->formatArguments($formatArguments, $notification);

        if ($notification->wrongUses() !== []) {
            return null;
        }

        $written = Writer::withFormat(
            $acceptedArguments,
            $format,
            $acceptedFormatArguments,
        );

        return $opensFallback
            ? Writer::openingTag($source, $written)
            : Writer::selfClosingTag($source, $written);
    }
}
