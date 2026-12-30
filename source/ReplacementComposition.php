<?php

declare(strict_types=1);

namespace Polunich\Zminna;

use Polunich\Zminna\Locale\Application\TranslationPlugin\ShownValues;
use Polunich\Zminna\Placeholder\Application\Placeholders;
use Polunich\Zminna\Placeholder\Infrastructure\WordPressSigningKey;
use Polunich\Zminna\Replacement\Application\Data\DataTexts;
use Polunich\Zminna\Replacement\Application\Data\ReplacePlaceholders;
use Polunich\Zminna\Replacement\Application\Data\ReplaceTags;
use Polunich\Zminna\Replacement\Application\DisplayFilters;
use Polunich\Zminna\Replacement\Application\Edit\EditedTexts;
use Polunich\Zminna\Replacement\Application\Finding\FindTags;
use Polunich\Zminna\Replacement\Application\Finding\TagFinder;
use Polunich\Zminna\Replacement\Application\HookCall\IsolatedHooks;
use Polunich\Zminna\Replacement\Application\HookCall\OpenCalls;
use Polunich\Zminna\Replacement\Application\Interactivity\InteractivityTexts;
use Polunich\Zminna\Replacement\Application\Interactivity\ReplacePlaceholdersInInteractivityData;
use Polunich\Zminna\Replacement\Application\Mail\TextFinisher;
use Polunich\Zminna\Replacement\Application\Replacer\PlaceholderReplacer;
use Polunich\Zminna\Replacement\Application\Replacer\Replacer;
use Polunich\Zminna\Replacement\Application\Replacer\TagReplacer;
use Polunich\Zminna\Replacement\Application\Replacer\TagResolver;
use Polunich\Zminna\Replacement\Application\Replacer\WrittenCharacterReferences;
use Polunich\Zminna\Replacement\Application\RestTexts;
use Polunich\Zminna\Replacement\Application\TagDisplay\Policy;
use Polunich\Zminna\Replacement\Application\TextSink\ListTextAttributes;
use Polunich\Zminna\Replacement\Application\TextSink\TextAttributes;
use Polunich\Zminna\Replacement\Application\TextSink\TextSinks;
use Polunich\Zminna\Replacement\Application\Trimming\DropCutPlaceholder;
use Polunich\Zminna\Replacement\Infrastructure\HookCall\EditRequests;
use Polunich\Zminna\Replacement\Infrastructure\HookCall\WordPressHookCalls;
use Polunich\Zminna\Replacement\Infrastructure\TagDisplay\WordPressCurrentUser;
use Polunich\Zminna\Replacement\Infrastructure\TagDisplay\WordPressServedRequest;
use Polunich\Zminna\Replacement\Infrastructure\TextSink\WordPressTextSinkFinder;
use Polunich\Zminna\Replacement\Infrastructure\WordPressEditedPostTypes;
use Polunich\Zminna\Replacement\Infrastructure\WordPressFailureReports;
use Polunich\Zminna\Replacement\Infrastructure\WordPressHooks;
use Polunich\Zminna\Replacement\Infrastructure\WordPressHtmlEscaper;
use Polunich\Zminna\Replacement\Infrastructure\WordPressInteractivityStores;
use Polunich\Zminna\Replacement\Infrastructure\WordPressMails;
use Polunich\Zminna\Replacement\Infrastructure\WordPressPostTitles;
use Polunich\Zminna\Replacement\Infrastructure\WordPressWordTrimming;
use Polunich\Zminna\Replacement\Infrastructure\WordPressWrongUseReports;
use Polunich\Zminna\Replacement\Presentation\Hook\AdminResponseCallbacks;
use Polunich\Zminna\Replacement\Presentation\Hook\DisplayFilterCallbacks;
use Polunich\Zminna\Replacement\Presentation\Hook\InteractivityDataCallbacks;
use Polunich\Zminna\Replacement\Presentation\Hook\MailCallbacks;
use Polunich\Zminna\Replacement\Presentation\Hook\RenderingCallbacks;
use Polunich\Zminna\Replacement\Presentation\Hook\ResponseCallbacks;
use Polunich\Zminna\Replacement\Presentation\Hook\SavedPostCallbacks;
use Polunich\Zminna\Replacement\Presentation\Hook\WordTrimmingCallbacks;
use Polunich\Zminna\Replacement\Presentation\RestApi\EditPostsPermission;
use Polunich\Zminna\Replacement\Presentation\RestApi\FindTagsHandler;
use Polunich\Zminna\Replacement\Presentation\RestApi\ListTextAttributesHandler;
use Polunich\Zminna\Replacement\Presentation\RestApi\ReplacePlaceholdersHandler;
use Polunich\Zminna\Replacement\Presentation\RestApi\ReplaceTagsHandler;
use Polunich\Zminna\Shared\Application\Lifecycle;
use Polunich\Zminna\Shared\Application\RuntimeCache;
use Polunich\Zminna\Shared\Application\Sites;
use Polunich\Zminna\Shared\Presentation\Hook\GuardedCallback;
use Polunich\Zminna\Shared\Presentation\RestApi\Refusals;
use Polunich\Zminna\Source\Application\Reading\Reader;

/**
 * builds the objects of the modules `Replacement` and `Placeholder`
 * and has them add their hooks
 *
 * @internal
 */
final readonly class ReplacementComposition
{
    public WordPressWrongUseReports $wrongUseReports;

    public PlaceholderReplacer $placeholderReplacer;

    public ReplaceTags $replaceTags;

    public ReplacePlaceholders $replacePlaceholders;

    public FindTags $findTags;

    public ListTextAttributes $listTextAttributes;

    private Replacer $replacer;

    private WordPressCurrentUser $currentUser;

    private DisplayFilters $displayFilters;

    private RestTexts $restTexts;

    private InteractivityTexts $interactivityTexts;

    private IsolatedHooks $isolatedHooks;

    private Placeholders $placeholders;

    private WrittenCharacterReferences $writtenCharacterReferences;

    private EditedTexts $editedTexts;

    public function __construct(
        private Lifecycle $lifecycle,
        Sites $sites,
        RuntimeCache $runtimeCache,
        ShownValues $shownValues,
        private Reader $reader,
    ) {
        $this->wrongUseReports = new WordPressWrongUseReports();
        $this->currentUser = new WordPressCurrentUser();
        $this->writtenCharacterReferences = new WrittenCharacterReferences();
        $failureReports = new WordPressFailureReports();
        $hooks = new WordPressHooks();

        $textAttributes = new TextAttributes(
            $lifecycle,
            $hooks,
            $this->wrongUseReports,
        );
        $this->displayFilters = new DisplayFilters(
            $hooks,
            $this->wrongUseReports,
        );
        $this->restTexts = new RestTexts($hooks, $this->wrongUseReports);
        $this->interactivityTexts = new InteractivityTexts(
            $lifecycle,
            $hooks,
            $this->wrongUseReports,
        );
        $this->isolatedHooks = new IsolatedHooks(
            $hooks,
            $this->wrongUseReports,
            $this->displayFilters,
        );

        $editRequests = new EditRequests($this->currentUser);
        $tagDisplayPolicy = new Policy(
            new WordPressServedRequest(
                $editRequests,
                $this->currentUser,
                $sites,
            ),
            $hooks,
            $this->wrongUseReports,
        );
        $openCalls = new OpenCalls(
            new WordPressHookCalls($this->isolatedHooks, $editRequests),
            $tagDisplayPolicy,
        );

        $this->placeholders = new Placeholders(
            new WordPressSigningKey(),
            $runtimeCache,
        );
        $textSinks = new TextSinks(new WordPressTextSinkFinder(
            $textAttributes,
            $failureReports,
            $this->interactivityTexts,
        ));
        $tagFinder = new TagFinder($textSinks);
        $tagResolver = new TagResolver(
            $reader,
            $sites,
            $hooks,
            new WordPressHtmlEscaper(),
            $shownValues,
        );
        $this->placeholderReplacer = new PlaceholderReplacer(
            $this->placeholders,
            $textSinks,
            $tagResolver,
            $failureReports,
            $this->writtenCharacterReferences,
        );
        $this->replacer = new Replacer(
            $tagDisplayPolicy,
            $openCalls,
            $sites,
            $this->placeholders,
            new TagReplacer($tagFinder, $tagResolver, $this->placeholders),
            $this->placeholderReplacer,
        );
        $this->editedTexts = new EditedTexts(
            $tagDisplayPolicy,
            $openCalls,
            $this->placeholders,
            $this->placeholderReplacer,
        );

        $dataTexts = new DataTexts($this->replacer, $reader);
        $this->replaceTags = new ReplaceTags(
            $dataTexts,
            $this->replacer,
            $this->placeholders,
        );
        $this->replacePlaceholders = new ReplacePlaceholders(
            $dataTexts,
            $this->replacer,
            $this->placeholders,
        );
        $this->findTags = new FindTags($tagFinder, $lifecycle);
        $this->listTextAttributes = new ListTextAttributes(
            $textAttributes,
            $lifecycle,
        );
    }

    /**
     * adds the hooks of every text but those of the display filters
     * and of the texts of the REST API, which `addHooksOnceInitEnds()` adds
     */
    public function addHooks(): void
    {
        (new WordTrimmingCallbacks(new DropCutPlaceholder(
            $this->placeholders,
            new WordPressWordTrimming(),
        )))->addHooks();
        (new RenderingCallbacks(
            $this->replacer,
            $this->wrongUseReports,
        ))->addHooks();
        (new InteractivityDataCallbacks(
            new ReplacePlaceholdersInInteractivityData(
                $this->replacer,
                $this->interactivityTexts,
                $this->placeholders,
                $this->wrongUseReports,
            ),
            new WordPressInteractivityStores(),
            $this->interactivityTexts,
        ))->addHooks();
        (new MailCallbacks(
            new TextFinisher(
                $this->placeholderReplacer,
                $this->placeholders,
                $this->writtenCharacterReferences,
            ),
            new WordPressMails(),
            $this->wrongUseReports,
        ))->addHooks();
        (new SavedPostCallbacks(
            $this->editedTexts,
            new WordPressEditedPostTypes(),
            $this->wrongUseReports,
        ))->addHooks();
        (new AdminResponseCallbacks($this->editedTexts))->addHooks();
    }

    /**
     * adds the hooks of the display filters and of the texts of the REST API
     * and reads the isolated hooks at the end of `init`,
     * when a plugin or a theme has named its own,
     * or at once in a request that loads the plugin after `init`,
     * as the one that activates it does
     */
    public function addHooksOnceInitEnds(): void
    {
        $displayFilterCallbacks = new DisplayFilterCallbacks(
            $this->displayFilters,
            $this->replacer,
            $this->reader,
            new WordPressPostTitles(),
            $this->wrongUseReports,
        );
        $responseCallbacks = new ResponseCallbacks(
            $this->restTexts,
            $this->replaceTags,
            $this->wrongUseReports,
        );
        $addHooks = function () use (
            $displayFilterCallbacks,
            $responseCallbacks,
        ): void {
            $displayFilterCallbacks->addHooks();
            $responseCallbacks->addHooks();
            $this->isolatedHooks->read();
        };

        if ($this->lifecycle->hasCompletedInit()) {
            $addHooks();
        } else {
            GuardedCallback::add('init', $addHooks, PHP_INT_MAX);
        }
    }

    /**
     * the handlers and the permission of the routes of the module
     *
     * @return list<object>
     */
    public function endpointEntries(): array
    {
        $refusals = new Refusals($this->wrongUseReports);

        return [
            new ListTextAttributesHandler($this->listTextAttributes, $refusals),
            new FindTagsHandler($this->findTags, $refusals),
            new ReplaceTagsHandler($this->replaceTags, $refusals),
            new ReplacePlaceholdersHandler(
                $this->replacePlaceholders,
                $refusals,
            ),
            new EditPostsPermission($this->currentUser),
        ];
    }
}
