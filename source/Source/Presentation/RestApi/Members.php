<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Presentation\RestApi;

use Polunich\WpJsonApi\Codec\BooleanCodec;
use Polunich\WpJsonApi\Codec\Codec;
use Polunich\WpJsonApi\Codec\ListCodec;
use Polunich\WpJsonApi\Codec\NullableCodec;
use Polunich\WpJsonApi\Codec\StringCodec;
use Polunich\Zminna\Shared\Presentation\RestApi\RequiredMembers;
use Polunich\Zminna\Source\Domain\Description\Choice;
use Polunich\Zminna\Source\Domain\Description\Description;
use Polunich\Zminna\Source\Domain\Description\Parameter;
use Polunich\Zminna\Source\Domain\Description\ParameterSet;
use Polunich\Zminna\Source\Domain\Description\RegisteredFormatter;
use Polunich\Zminna\Source\Domain\Description\RegisteredSource;

/**
 * the members of JSON that a response of the REST API writes
 * for a source, a formatter and a choice,
 * with the codecs that declare them
 *
 * @internal
 */
final class Members
{
    /**
     * @return array<string, mixed>
     */
    public static function source(RegisteredSource $source): array
    {
        $description = $source->description();

        return [
            'name' => $source->name(),
            'description' => $description === null
                ? null
                : self::description($description),
            'requestDataKeys' => $source->requestDataKeys(),
            'isSearchable' => $source->isSearchable(),
        ];
    }

    /**
     * @return Codec<mixed>
     */
    public static function sourceCodec(): Codec
    {
        return RequiredMembers::codec([
            'name' => new StringCodec(),
            'description' => new NullableCodec(self::descriptionCodec()),
            'requestDataKeys' => new ListCodec(new StringCodec()),
            'isSearchable' => new BooleanCodec(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function formatter(RegisteredFormatter $formatter): array
    {
        return [
            'name' => $formatter->name(),
            'description' => self::description($formatter->description()),
        ];
    }

    /**
     * @return Codec<mixed>
     */
    public static function formatterCodec(): Codec
    {
        return RequiredMembers::codec([
            'name' => new StringCodec(),
            'description' => self::descriptionCodec(),
        ]);
    }

    /**
     * @return array{value: string, label: string}
     */
    public static function choice(Choice $choice): array
    {
        return ['value' => $choice->value(), 'label' => $choice->label()];
    }

    /**
     * @return Codec<mixed>
     */
    public static function choiceCodec(): Codec
    {
        return RequiredMembers::codec([
            'value' => new StringCodec(),
            'label' => new StringCodec(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function description(Description $description): array
    {
        return [
            'label' => $description->label(),
            'parameters' => array_map(
                self::parameter(...),
                $description->parameters(),
            ),
            'parameterSets' => array_map(
                self::parameterSet(...),
                $description->parameterSets(),
            ),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function parameter(Parameter $parameter): array
    {
        $choices = $parameter->choices();

        return [
            'name' => $parameter->name(),
            'label' => $parameter->label(),
            'choices' => $choices === null
                ? null
                : array_map(self::choice(...), $choices),
        ];
    }

    /**
     * @return array{required: list<string>, optional: list<string>}
     */
    private static function parameterSet(ParameterSet $parameterSet): array
    {
        return [
            'required' => $parameterSet->required(),
            'optional' => $parameterSet->optional(),
        ];
    }

    /**
     * @return Codec<mixed>
     */
    private static function descriptionCodec(): Codec
    {
        $names = new ListCodec(new StringCodec());

        return RequiredMembers::codec([
            'label' => new StringCodec(),
            'parameters' => new ListCodec(RequiredMembers::codec([
                'name' => new StringCodec(),
                'label' => new StringCodec(),
                'choices' => new NullableCodec(
                    new ListCodec(self::choiceCodec()),
                ),
            ])),
            'parameterSets' => new ListCodec(RequiredMembers::codec([
                'required' => $names,
                'optional' => $names,
            ])),
        ]);
    }
}
