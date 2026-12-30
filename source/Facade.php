<?php

declare(strict_types=1);

namespace Polunich\Zminna;

use Polunich\Zminna\Locale\Application\ListLocales;
use Polunich\Zminna\Locale\Application\Report\Notification as LocaleNotification;
use Polunich\Zminna\Locale\Application\Report\WrongUseReports as LocaleWrongUseReports;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\SiteLocale;
use Polunich\Zminna\Replacement\Application\Data\ReplacePlaceholders;
use Polunich\Zminna\Replacement\Application\Data\ReplaceTags;
use Polunich\Zminna\Replacement\Application\Finding\FindTags;
use Polunich\Zminna\Replacement\Application\Report\Notification as ReplacementNotification;
use Polunich\Zminna\Replacement\Application\Report\WrongUseReports as ReplacementWrongUseReports;
use Polunich\Zminna\Replacement\Application\TextSink\ListTextAttributes;
use Polunich\Zminna\Replacement\Domain\Finding\PositionEncoding;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Source\Application\Editor\ListFormatters;
use Polunich\Zminna\Source\Application\Editor\ListSources;
use Polunich\Zminna\Source\Application\Editor\PreviewTag;
use Polunich\Zminna\Source\Application\Editor\SearchSuggestions;
use Polunich\Zminna\Source\Application\Editor\WriteTag;
use Polunich\Zminna\Source\Application\Report\Notification as SourceNotification;
use Polunich\Zminna\Source\Application\Report\WrongUseReports as SourceWrongUseReports;
use Polunich\Zminna\Source\Application\ValueChange\AnnounceChange;
use Polunich\Zminna\Source\Domain\Description\Search;
use Polunich\Zminna\Source\Domain\Lookup\Result;

/**
 * the service that `zminna()` returns:
 * each operation passes to its use case,
 * and the wrong uses that the use case finds are reported
 * through `_doing_it_wrong()` for the method of `Zminna` that was called
 *
 * @internal
 */
final readonly class Facade implements Zminna
{
    public function __construct(
        private ReplaceTags $replaceTags,
        private ReplacePlaceholders $replacePlaceholders,
        private AnnounceChange $announceChange,
        private WriteTag $writeTag,
        private PreviewTag $previewTag,
        private FindTags $findTags,
        private SearchSuggestions $searchSuggestions,
        private ListSources $listSources,
        private ListFormatters $listFormatters,
        private ListTextAttributes $listTextAttributes,
        private ListLocales $listLocales,
        private ReplacementWrongUseReports $replacementWrongUseReports,
        private SourceWrongUseReports $sourceWrongUseReports,
        private LocaleWrongUseReports $localeWrongUseReports,
    ) {}

    public function replace(
        mixed $data,
        TextKind $textKind = TextKind::DEFAULT,
        array $textKinds = [],
    ): mixed {
        $notification = new ReplacementNotification();
        $replaced = ($this->replaceTags)(
            $data,
            $notification,
            $textKind,
            $textKinds,
        );
        $notification->reportThrough(
            $this->replacementWrongUseReports,
            Zminna::class . '::' . __FUNCTION__,
        );

        return $replaced;
    }

    public function replacePlaceholders(
        mixed $data,
        TextKind $textKind = TextKind::DEFAULT,
        array $textKinds = [],
    ): mixed {
        $notification = new ReplacementNotification();
        $replaced = ($this->replacePlaceholders)(
            $data,
            $notification,
            $textKind,
            $textKinds,
        );
        $notification->reportThrough(
            $this->replacementWrongUseReports,
            Zminna::class . '::' . __FUNCTION__,
        );

        return $replaced;
    }

    public function announceChange(
        string $source,
        ?array $argumentSets = null,
    ): void {
        $notification = new SourceNotification();
        ($this->announceChange)($source, $argumentSets, $notification);
        $notification->reportThrough(
            $this->sourceWrongUseReports,
            Zminna::class . '::' . __FUNCTION__,
        );
    }

    public function tagText(
        string $source,
        array $arguments = [],
        ?string $format = null,
        array $formatArguments = [],
        bool $opensFallback = false,
    ): ?string {
        $notification = new SourceNotification();
        $tagText = ($this->writeTag)(
            $source,
            $arguments,
            $format,
            $formatArguments,
            $opensFallback,
            $notification,
        );
        $notification->reportThrough(
            $this->sourceWrongUseReports,
            Zminna::class . '::' . __FUNCTION__,
        );

        return $tagText;
    }

    public function tagPreview(
        string $tagText,
        SiteLocale|Locale|string $locale,
        array $requestData = [],
    ): ?Result {
        $notification = new SourceNotification();
        $result = ($this->previewTag)(
            $tagText,
            $locale,
            $requestData,
            $notification,
        );
        $notification->reportThrough(
            $this->sourceWrongUseReports,
            Zminna::class . '::' . __FUNCTION__,
        );

        return $result;
    }

    public function findTags(
        string $text,
        TextKind $textKind,
        PositionEncoding $positionEncoding,
    ): array {
        $notification = new ReplacementNotification();
        $findings = ($this->findTags)(
            $text,
            $textKind,
            $positionEncoding,
            $notification,
        );
        $notification->reportThrough(
            $this->replacementWrongUseReports,
            Zminna::class . '::' . __FUNCTION__,
        );

        return $findings;
    }

    public function suggestions(string $source, Search $search): array
    {
        $notification = new SourceNotification();
        $suggestions = ($this->searchSuggestions)(
            $source,
            $search,
            $notification,
        );
        $notification->reportThrough(
            $this->sourceWrongUseReports,
            Zminna::class . '::' . __FUNCTION__,
        );

        return $suggestions;
    }

    public function sources(): array
    {
        $notification = new SourceNotification();
        $sources = ($this->listSources)($notification);
        $notification->reportThrough(
            $this->sourceWrongUseReports,
            Zminna::class . '::' . __FUNCTION__,
        );

        return $sources;
    }

    public function formatters(): array
    {
        $notification = new SourceNotification();
        $formatters = ($this->listFormatters)($notification);
        $notification->reportThrough(
            $this->sourceWrongUseReports,
            Zminna::class . '::' . __FUNCTION__,
        );

        return $formatters;
    }

    public function textAttributes(): array
    {
        $notification = new ReplacementNotification();
        $names = ($this->listTextAttributes)($notification);
        $notification->reportThrough(
            $this->replacementWrongUseReports,
            Zminna::class . '::' . __FUNCTION__,
        );

        return $names;
    }

    public function locales(): array
    {
        $notification = new LocaleNotification();
        $locales = ($this->listLocales)($notification);
        $notification->reportThrough(
            $this->localeWrongUseReports,
            Zminna::class . '::' . __FUNCTION__,
        );

        return $locales;
    }
}
