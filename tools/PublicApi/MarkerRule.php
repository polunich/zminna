<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\PublicApi;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use Polunich\Zminna\Tools\SourceDirectory;

/**
 * each class, interface and enumeration of `source/`
 * carries exactly one of `@api` and `@internal`;
 * no member carries both,
 * and no member of a class with `@internal` carries `@api`
 *
 * @implements Rule<InClassNode>
 */
final readonly class MarkerRule implements Rule
{
    public function __construct(
        private SourceDirectory $sourceDirectory,
        private MarkerReader $markerReader,
    ) {}

    public function getNodeType(): string
    {
        return InClassNode::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $file = $scope->getFile();
        $class = $node->getClassReflection();

        if (!$this->sourceDirectory->holds($file) || $class->isAnonymous()) {
            return [];
        }

        $classLike = $node->getOriginalNode();
        $name = $class->getName();
        $classMarkers = $this->markerReader->markers(
            $classLike->getDocComment()?->getText(),
            $file,
            $name,
            null,
        );

        $errors = [];

        if (count($classMarkers) !== 1) {
            $errors[] = RuleErrorBuilder::message(sprintf(
                '%s %s carries %s; it must carry exactly one of @api and @internal.',
                strtolower($class->getClassTypeDescription()),
                $name,
                Marker::listed($classMarkers),
            ))
                ->identifier('zminna.publicApi.classMarker')
                ->line($classLike->getStartLine())
                ->build();
        }

        foreach (Member::allOf($classLike) as $member) {
            $markers = $this->markerReader->markers(
                $member->docComment(),
                $file,
                $name,
                $member->methodName(),
            );
            $label = $name . '::' . $member->label();

            if (
                in_array(Marker::Api, $markers, true)
                && in_array(Marker::Internal, $markers, true)
            ) {
                $errors[] = RuleErrorBuilder::message(sprintf(
                    '%s carries both @api and @internal; it may carry only one of them.',
                    $label,
                ))
                    ->identifier('zminna.publicApi.memberMarker')
                    ->line($member->node->getStartLine())
                    ->build();
            } elseif (
                $classMarkers === [Marker::Internal]
                && in_array(Marker::Api, $markers, true)
            ) {
                $errors[] = RuleErrorBuilder::message(sprintf(
                    '%s carries @api, and its %s carries @internal; no member of a class with @internal may carry @api.',
                    $label,
                    strtolower($class->getClassTypeDescription()),
                ))
                    ->identifier('zminna.publicApi.memberMarker')
                    ->line($member->node->getStartLine())
                    ->build();
            }
        }

        return $errors;
    }
}
