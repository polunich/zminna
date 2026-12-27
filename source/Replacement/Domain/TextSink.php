<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Domain;

/**
 * a text sink, a part of a text where its reader reads a span as text.
 * in HTML, where a browser reads it: one run of text inside one element,
 * between the comments and the stray closing tags that end a run;
 * one comment, as a block writes its attributes in one;
 * the quoted value of one attribute;
 * or one text of a context of the Interactivity API,
 * which a script shows from the JSON of an attribute.
 * a plain text is one text sink as a whole.
 * two spans stand in one text sink when theirs have the same key
 *
 * @internal
 */
final readonly class TextSink
{
    private function __construct(
        public TextSinkKind $kind,
        public string $key,
    ) {}

    /**
     * the run of the index inside the element of the number,
     * 0 for the text outside every element
     */
    public static function inText(int $element, int $run): self
    {
        return new self(TextSinkKind::Text, "t{$element}:{$run}");
    }

    /**
     * the comment of the token of the index
     */
    public static function inComment(int $token): self
    {
        return new self(TextSinkKind::Comment, "c{$token}");
    }

    /**
     * a bogus comment or a processing instruction, such as `<?x>`,
     * in the token of the index
     */
    public static function inBogusComment(int $token): self
    {
        return new self(TextSinkKind::BogusComment, "c{$token}");
    }

    /**
     * the delimiter of a block that is the token of the index
     */
    public static function inBlockDelimiter(int $token): self
    {
        return new self(TextSinkKind::BlockDelimiter, "c{$token}");
    }

    /**
     * the value of the attribute of the name
     * in the tag of the token of the index
     */
    public static function inAttribute(int $token, string $name): self
    {
        return new self(TextSinkKind::Attribute, "a{$token}:{$name}");
    }

    /**
     * a string in a context of the Interactivity API,
     * which a script shows from the JSON of an attribute
     * in the tag of the token of the index
     *
     * @param string $path the normalized path of the string in the JSON
     */
    public static function inInteractivityContext(
        int $token,
        string $attributeName,
        string $path,
    ): self {
        return new self(
            TextSinkKind::InteractivityContext,
            "s{$token}:{$attributeName}{$path}",
        );
    }

    /**
     * a plain text as a whole
     */
    public static function inPlainText(): self
    {
        return new self(TextSinkKind::PlainText, 'p');
    }
}
