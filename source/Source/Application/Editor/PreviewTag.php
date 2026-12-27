<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\Editor;

use Polunich\Zminna\Locale\Application\CoreLocale;
use Polunich\Zminna\Locale\Application\SiteLocales;
use Polunich\Zminna\Locale\Domain\Code;
use Polunich\Zminna\Locale\Domain\SiteLocale;
use Polunich\Zminna\Shared\Application\Lifecycle;
use Polunich\Zminna\Source\Application\InputCheck;
use Polunich\Zminna\Source\Application\Reading\Reader;
use Polunich\Zminna\Source\Application\Report\Notification;
use Polunich\Zminna\Source\Application\Report\WrongUse;
use Polunich\Zminna\Source\Domain\Lookup\Context;
use Polunich\Zminna\Source\Domain\Lookup\Result;
use Polunich\Zminna\Tag\Domain\Scanner\Scanner;
use Polunich\Zminna\Tag\Domain\Tag;

/**
 * previews a tag for an editor:
 * reads its value as a visitor of a locale of the site would see it,
 * by the rules of the sources and formatted in that locale,
 * whether or not the current request keeps the tags.
 * the value is text as it is, which the editor escapes where it shows it
 *
 * @internal
 */
final readonly class PreviewTag
{
    private Scanner $scanner;

    private InputCheck $inputCheck;

    public function __construct(
        private Reader $reader,
        private SiteLocales $siteLocales,
        private CoreLocale $coreLocale,
        private Lifecycle $lifecycle,
    ) {
        $this->scanner = new Scanner();
        $this->inputCheck = new InputCheck();
    }

    /**
     * the result of the tag, or null when the call is refused,
     * which goes to the notification:
     * for a text that is not exactly one self-closing or opening tag,
     * for request data that are no scalars under string keys,
     * before the end of the action `init`,
     * and for a locale that is none of the locales of the site.
     * for a locale that WordPress translates,
     * the preview switches WordPress to it, as a page in it is translated,
     * and restores the locale only where it switched,
     * so that a switch that another made stays;
     * for another locale it reads without a switch, as a page in it is read,
     * and its values are formatted from the data of the locale
     *
     * @param SiteLocale|string $locale a locale of the site or its code;
     *        of a locale its code counts
     * @param array<mixed> $requestData the request data of the visitor
     *        under their keys
     */
    public function __invoke(
        string $text,
        SiteLocale|string $locale,
        array $requestData,
        Notification $notification,
    ): ?Result {
        $tag = $this->tag($text, $notification);
        $visitorData = $this->inputCheck
            ->requestData($requestData, $notification);

        if ($tag === null || $notification->wrongUses() !== []) {
            return null;
        }

        $notification->requireInit($this->lifecycle);

        if ($notification->hasEarlyRead()) {
            return null;
        }

        $codeText = $locale instanceof SiteLocale ? $locale->code() : $locale;
        $code = Code::tryFrom($codeText);
        $siteLocale = $code === null ? null : $this->siteLocales->find($code);

        if ($code === null || $siteLocale === null) {
            $notification->add(
                WrongUse::UnknownLocale,
                $codeText,
                implode(', ', array_map(
                    static fn(SiteLocale $locale): string => $locale->code(),
                    $this->siteLocales->all(),
                )),
            );

            return null;
        }

        $hasSwitched = $siteLocale->isTranslatedByWordPress()
            && $this->coreLocale->switchTo($code);

        try {
            $context = new Context(
                $code->localeGiven($this->coreLocale->current()),
                $visitorData,
            );

            return $this->reader->results([$tag], $context)[0] ?? null;
        } finally {
            if ($hasSwitched) {
                $this->coreLocale->restore();
            }
        }
    }

    /**
     * the tag that the text is, or null for a text
     * that is not exactly one self-closing or opening tag,
     * which goes to the notification
     */
    private function tag(string $text, Notification $notification): ?Tag
    {
        $tokens = $this->scanner->tokens($text);
        $tag = $tokens->tags[0] ?? null;

        if (
            $tag !== null
            && count($tokens->tags) === 1
            && $tokens->starts[0] === 0
            && $tokens->ends[0] === strlen($text)
        ) {
            return $tag;
        }

        if ($tokens->defectStarts === [0]) {
            $notification->add(
                WrongUse::DefectiveTag,
                $text,
                $tokens->defects[0]->value,
            );
        } else {
            $notification->add(WrongUse::NoTag, $text);
        }

        return null;
    }
}
