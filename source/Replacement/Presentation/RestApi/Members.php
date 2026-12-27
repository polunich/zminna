<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Presentation\RestApi;

use Polunich\WpJsonApi\Codec\BooleanCodec;
use Polunich\WpJsonApi\Codec\Codec;
use Polunich\WpJsonApi\Codec\EnumCodec;
use Polunich\WpJsonApi\Codec\IntegerCodec;
use Polunich\WpJsonApi\Codec\MapCodec;
use Polunich\WpJsonApi\Codec\NullableCodec;
use Polunich\WpJsonApi\Codec\StringCodec;
use Polunich\Zminna\Replacement\Domain\Finding\Finding;
use Polunich\Zminna\Replacement\Domain\Finding\FindingKind;
use Polunich\Zminna\Replacement\Domain\Finding\KeptReason;
use Polunich\Zminna\Shared\Presentation\RestApi\RequiredMembers;
use Polunich\Zminna\Tag\Domain\Scanner\Defect;
use Polunich\Zminna\Tag\Domain\Tag;

/**
 * the members of JSON that a response of the REST API writes
 * for a finding and its tag, with the codecs that declare them
 *
 * @internal
 */
final class Members
{
    /**
     * @return array<string, mixed>
     */
    public static function finding(Finding $finding): array
    {
        return [
            'kind' => $finding->kind(),
            'start' => $finding->start(),
            'end' => $finding->end(),
            'tag' => $finding->tag() === null
                ? null
                : self::tag($finding->tag()),
            'defect' => $finding->defect(),
            'matchingTagIndex' => $finding->matchingTagIndex(),
            'keptReason' => $finding->keptReason(),
        ];
    }

    /**
     * @return Codec<mixed>
     */
    public static function findingCodec(): Codec
    {
        return RequiredMembers::codec([
            'kind' => new EnumCodec(FindingKind::class),
            'start' => new IntegerCodec(0),
            'end' => new IntegerCodec(0),
            'tag' => new NullableCodec(self::tagCodec()),
            'defect' => new NullableCodec(new EnumCodec(Defect::class)),
            'matchingTagIndex' => new NullableCodec(new IntegerCodec(0)),
            'keptReason' => new NullableCodec(
                new EnumCodec(KeptReason::class),
            ),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function tag(Tag $tag): array
    {
        return [
            'text' => $tag->text(),
            'source' => $tag->source(),
            'arguments' => $tag->arguments(),
            'opensFallback' => $tag->opensFallback(),
            'format' => $tag->format(),
            'formatArguments' => $tag->formatArguments(),
        ];
    }

    /**
     * @return Codec<mixed>
     */
    private static function tagCodec(): Codec
    {
        return RequiredMembers::codec([
            'text' => new StringCodec(),
            'source' => new StringCodec(),
            'arguments' => new MapCodec(new StringCodec()),
            'opensFallback' => new BooleanCodec(),
            'format' => new NullableCodec(new StringCodec()),
            'formatArguments' => new MapCodec(new StringCodec()),
        ]);
    }
}
