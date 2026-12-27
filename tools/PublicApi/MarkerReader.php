<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\PublicApi;

use PHPStan\Type\FileTypeMapper;

/**
 * reads the markers of a docblock as PHPStan reads its tags:
 * a tag starts a line of the docblock, and an inline `{@internal}` is text
 */
final readonly class MarkerReader
{
    public function __construct(private FileTypeMapper $fileTypeMapper) {}

    /**
     * the markers of the docblock, in the order it holds them
     *
     * @param string|null $docComment the docblock of the element itself,
     *        not the one it inherits
     * @param string $file the file that declares the element
     * @param string|null $className the class of the element, if any
     * @param string|null $functionName the method of the element, if any
     *
     * @return list<Marker>
     */
    public function markers(
        ?string $docComment,
        string $file,
        ?string $className,
        ?string $functionName,
    ): array {
        if ($docComment === null) {
            return [];
        }

        $phpDoc = $this->fileTypeMapper->getResolvedPhpDoc(
            $file,
            $className,
            null,
            $functionName,
            $docComment,
        );
        $markers = [];

        foreach ($phpDoc->getPhpDocNodes() as $phpDocNode) {
            foreach ($phpDocNode->getTags() as $tag) {
                $marker = Marker::tryFrom($tag->name);

                if ($marker !== null) {
                    $markers[] = $marker;
                }
            }
        }

        return $markers;
    }
}
