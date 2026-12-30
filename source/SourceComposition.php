<?php

declare(strict_types=1);

namespace Polunich\Zminna;

use Polunich\Zminna\Locale\Application\CoreLocale;
use Polunich\Zminna\Locale\Application\ObjectTranslation\ObjectTranslations;
use Polunich\Zminna\Shared\Application\CurrentHooks;
use Polunich\Zminna\Shared\Application\ExtensionCalls;
use Polunich\Zminna\Shared\Application\Lifecycle;
use Polunich\Zminna\Shared\Application\RuntimeCache;
use Polunich\Zminna\Shared\Application\Sites;
use Polunich\Zminna\Shared\Presentation\RestApi\Refusals;
use Polunich\Zminna\Source\Application\DependentObject\DependentObjects;
use Polunich\Zminna\Source\Application\DependentObject\PostChangeTracker;
use Polunich\Zminna\Source\Application\Editor\ListFormatters;
use Polunich\Zminna\Source\Application\Editor\ListSources;
use Polunich\Zminna\Source\Application\Editor\PreviewTag;
use Polunich\Zminna\Source\Application\Editor\SearchSuggestions;
use Polunich\Zminna\Source\Application\Editor\WriteTag;
use Polunich\Zminna\Source\Application\Formatter;
use Polunich\Zminna\Source\Application\InputCheck;
use Polunich\Zminna\Source\Application\ObjectChange\MetaChangeTracker;
use Polunich\Zminna\Source\Application\ObjectChange\ObjectAnnouncer;
use Polunich\Zminna\Source\Application\ObjectChange\TranslationChangeTracker;
use Polunich\Zminna\Source\Application\Reading\FormatResult;
use Polunich\Zminna\Source\Application\Reading\PlaceholderReplacer;
use Polunich\Zminna\Source\Application\Reading\Reader;
use Polunich\Zminna\Source\Application\Reading\RequestData;
use Polunich\Zminna\Source\Application\Registry\FormatterDeclarations;
use Polunich\Zminna\Source\Application\Registry\RegisteredEntries;
use Polunich\Zminna\Source\Application\Source;
use Polunich\Zminna\Source\Application\SuspendedInvalidation\SuspendedChangeTracker;
use Polunich\Zminna\Source\Application\ValueChange\AnnounceChange;
use Polunich\Zminna\Source\Infrastructure\DependentObject\WordPressDirectDependents;
use Polunich\Zminna\Source\Infrastructure\DependentObject\WordPressStoredPosts;
use Polunich\Zminna\Source\Infrastructure\Formatting\CurrencyFormatter;
use Polunich\Zminna\Source\Infrastructure\Formatting\DateTimeFieldSet;
use Polunich\Zminna\Source\Infrastructure\Formatting\DateTimeFormatter;
use Polunich\Zminna\Source\Infrastructure\Formatting\DecimalFormatter;
use Polunich\Zminna\Source\Infrastructure\Formatting\IcuDates;
use Polunich\Zminna\Source\Infrastructure\Formatting\IcuLocales;
use Polunich\Zminna\Source\Infrastructure\Formatting\IcuNumberingSystems;
use Polunich\Zminna\Source\Infrastructure\Formatting\IcuNumbers;
use Polunich\Zminna\Source\Infrastructure\Formatting\WordPressNumbers;
use Polunich\Zminna\Source\Infrastructure\Object\Comments;
use Polunich\Zminna\Source\Infrastructure\Object\Posts;
use Polunich\Zminna\Source\Infrastructure\Object\Terms;
use Polunich\Zminna\Source\Infrastructure\Object\Users;
use Polunich\Zminna\Source\Infrastructure\Object\WordPressObjects;
use Polunich\Zminna\Source\Infrastructure\ObjectChange\WordPressCacheCleaning;
use Polunich\Zminna\Source\Infrastructure\ObjectChange\WordPressStoredMetaEntries;
use Polunich\Zminna\Source\Infrastructure\ObjectSource\ObjectSource;
use Polunich\Zminna\Source\Infrastructure\SuspendedInvalidation\WordPressPostIds;
use Polunich\Zminna\Source\Infrastructure\SuspendedInvalidation\WordPressTermIds;
use Polunich\Zminna\Source\Infrastructure\WordPressCurrentUser;
use Polunich\Zminna\Source\Infrastructure\WordPressFailureReports;
use Polunich\Zminna\Source\Infrastructure\WordPressHooks;
use Polunich\Zminna\Source\Infrastructure\WordPressServedRequest;
use Polunich\Zminna\Source\Infrastructure\WordPressWrongUseReports;
use Polunich\Zminna\Source\Presentation\Hook\AttachmentChangeCallbacks;
use Polunich\Zminna\Source\Presentation\Hook\ObjectChangeCallbacks;
use Polunich\Zminna\Source\Presentation\Hook\PostChangeCallbacks;
use Polunich\Zminna\Source\Presentation\Hook\PostReassignmentCallbacks;
use Polunich\Zminna\Source\Presentation\Hook\PostTypeChangeCallbacks;
use Polunich\Zminna\Source\Presentation\Hook\SuspendedInvalidationCallbacks;
use Polunich\Zminna\Source\Presentation\RestApi\AnnounceChangeHandler;
use Polunich\Zminna\Source\Presentation\RestApi\AnnounceChangesPermission;
use Polunich\Zminna\Source\Presentation\RestApi\ListFormattersHandler;
use Polunich\Zminna\Source\Presentation\RestApi\ListSourcesHandler;
use Polunich\Zminna\Source\Presentation\RestApi\PreviewTagHandler;
use Polunich\Zminna\Source\Presentation\RestApi\SearchSuggestionsHandler;
use Polunich\Zminna\Source\Presentation\RestApi\WriteTagHandler;

/**
 * builds the objects of the module `Source`
 * and has them add their hooks
 *
 * @internal
 */
final readonly class SourceComposition
{
    public WordPressWrongUseReports $wrongUseReports;

    public Reader $reader;

    public AnnounceChange $announceChange;

    public WriteTag $writeTag;

    public PreviewTag $previewTag;

    public SearchSuggestions $searchSuggestions;

    public ListSources $listSources;

    public ListFormatters $listFormatters;

    private WordPressFailureReports $failureReports;

    private WordPressDirectDependents $directDependents;

    private ObjectTranslations $objectTranslations;

    public function __construct(
        Lifecycle $lifecycle,
        private Sites $sites,
        RuntimeCache $runtimeCache,
        CurrentHooks $currentHooks,
        ExtensionCalls $extensionCalls,
        LocaleComposition $localeComposition,
        PlaceholderReplacer $placeholderReplacer,
    ) {
        $this->wrongUseReports = new WordPressWrongUseReports();
        $this->failureReports = new WordPressFailureReports();
        $hooks = new WordPressHooks($currentHooks);
        $posts = new Posts();
        $terms = new Terms();
        $comments = new Comments();
        $users = new Users();
        $this->directDependents = new WordPressDirectDependents(
            [$posts, $terms, $comments, $users],
        );
        $this->objectTranslations = $localeComposition->objectTranslations;
        $objectSource = fn(WordPressObjects $objects): Source
            => new ObjectSource(
                $objects,
                $this->objectTranslations,
                $this->wrongUseReports,
                $this->failureReports,
            );
        $registeredEntries = new RegisteredEntries(
            $lifecycle,
            $hooks,
            $extensionCalls,
            $this->wrongUseReports,
            $this->failureReports,
            [
                $objectSource($posts),
                $objectSource($terms),
                $objectSource($comments),
                $objectSource($users),
            ],
            self::formatters(
                $localeComposition->coreLocale,
                $this->failureReports,
            ),
        );
        $formatterDeclarations = new FormatterDeclarations($this->failureReports);
        $formatResult = new FormatResult(
            $registeredEntries,
            $formatterDeclarations,
            $hooks,
            $this->wrongUseReports,
            $this->failureReports,
            $placeholderReplacer,
        );
        $this->reader = new Reader(
            $registeredEntries,
            new RequestData(
                new WordPressServedRequest(),
                $hooks,
                $this->wrongUseReports,
            ),
            $formatResult,
            $localeComposition->determinePageLocale,
            $localeComposition->translationPlugins,
            $sites,
            $this->failureReports,
            $placeholderReplacer,
            $runtimeCache,
        );
        $this->announceChange = new AnnounceChange($this->reader, $hooks);
        $this->writeTag = new WriteTag();
        $this->previewTag = new PreviewTag(
            $this->reader,
            $localeComposition->siteLocales,
            $localeComposition->coreLocale,
            $lifecycle,
        );
        $this->searchSuggestions = new SearchSuggestions(
            $registeredEntries,
            $lifecycle,
            $this->failureReports,
        );
        $this->listSources = new ListSources(
            $registeredEntries,
            $this->reader,
            $lifecycle,
            $this->failureReports,
        );
        $this->listFormatters = new ListFormatters(
            $registeredEntries,
            $formatterDeclarations,
            $lifecycle,
        );
    }

    /**
     * adds the hooks that announce the changes of the objects
     * that the built-in sources read
     */
    public function addHooks(): void
    {
        $objectAnnouncer = new ObjectAnnouncer(
            $this->announceChange,
            $this->objectTranslations,
            $this->failureReports,
        );
        $cacheCleaning = new WordPressCacheCleaning();
        $postChangeTracker = new PostChangeTracker(
            $objectAnnouncer,
            new DependentObjects($this->directDependents),
            new WordPressStoredPosts(),
            $cacheCleaning,
            $this->sites,
        );
        (new ObjectChangeCallbacks(
            $objectAnnouncer,
            new MetaChangeTracker(
                $objectAnnouncer,
                new WordPressStoredMetaEntries(),
                $this->sites,
            ),
            $this->sites,
        ))->addHooks();
        (new SuspendedInvalidationCallbacks(
            new SuspendedChangeTracker(
                $objectAnnouncer,
                $cacheCleaning,
                new WordPressPostIds(),
                new WordPressTermIds(),
                $this->sites,
            ),
        ))->addHooks();
        (new PostChangeCallbacks(
            $postChangeTracker,
            $cacheCleaning,
            $this->sites,
        ))->addHooks();
        (new PostReassignmentCallbacks(
            $objectAnnouncer,
            $this->sites,
        ))->addHooks();
        (new PostTypeChangeCallbacks($postChangeTracker))->addHooks();
        (new AttachmentChangeCallbacks($postChangeTracker))->addHooks();
        $this->objectTranslations->addChangeListener(
            new TranslationChangeTracker($objectAnnouncer, $this->sites),
        );
    }

    /**
     * the handlers of the routes of the module,
     * and the permission of the route that announces a change
     *
     * @return list<object>
     */
    public function endpointEntries(): array
    {
        $refusals = new Refusals($this->wrongUseReports);
        $inputCheck = new InputCheck();

        return [
            new ListSourcesHandler($this->listSources, $refusals),
            new ListFormattersHandler($this->listFormatters, $refusals),
            new SearchSuggestionsHandler(
                $this->searchSuggestions,
                $inputCheck,
                $refusals,
            ),
            new WriteTagHandler($this->writeTag, $refusals),
            new PreviewTagHandler($this->previewTag, $refusals),
            new AnnounceChangeHandler(
                $this->announceChange,
                $inputCheck,
                $refusals,
            ),
            new AnnounceChangesPermission(new WordPressCurrentUser()),
        ];
    }

    /**
     * the built-in formatters.
     * `date` comes before the other formatters of dates:
     * it formats a typed date whose tag names none
     *
     * @return list<Formatter>
     */
    private static function formatters(
        CoreLocale $coreLocale,
        WordPressFailureReports $failureReports,
    ): array {
        $icuLocales = new IcuLocales();
        // one for all, so that the digits of a locale are read once
        $icuNumberingSystems = new IcuNumberingSystems($failureReports);
        $icuNumbers = new IcuNumbers($icuNumberingSystems);
        $icuDates = new IcuDates($icuNumberingSystems);
        $wordPressNumbers
            = new WordPressNumbers($icuLocales, $icuNumbers, $coreLocale);
        $decimalFormatter = new DecimalFormatter(
            $icuLocales,
            $icuNumbers,
            $wordPressNumbers,
            $coreLocale,
            $failureReports,
        );
        $dateTimeFormatter = static fn(DateTimeFieldSet $fieldSet): Formatter
            => new DateTimeFormatter(
                $fieldSet,
                $icuLocales,
                $icuDates,
                $coreLocale,
                $failureReports,
            );

        return [
            $decimalFormatter,
            $dateTimeFormatter(DateTimeFieldSet::Date),
            $dateTimeFormatter(DateTimeFieldSet::Time),
            $dateTimeFormatter(DateTimeFieldSet::DateAndTime),
            new CurrencyFormatter(
                $decimalFormatter,
                $icuLocales,
                $icuNumbers,
                $wordPressNumbers,
                $failureReports,
            ),
        ];
    }
}
