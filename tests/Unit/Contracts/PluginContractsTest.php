<?php

declare(strict_types=1);

use App\Domain\Contents\Operations\Input\PublishRevisionInput;
use App\Domain\Contents\Operations\Input\SchedulePublicationInput;
use App\Domain\Plugins\HostPattern;
use App\Domain\Themes\ManifestValidator;
use Teme\Contracts\Admin\AnswersFieldButtons;
use Teme\Contracts\Admin\AreaContext;
use Teme\Contracts\Admin\AreaPeriod;
use Teme\Contracts\Admin\Chart;
use Teme\Contracts\Admin\DrawsPageParts;
use Teme\Contracts\Admin\FieldAnswer;
use Teme\Contracts\Admin\Figure;
use Teme\Contracts\Admin\HasAreaCounts;
use Teme\Contracts\Admin\HasAreaEarliest;
use Teme\Contracts\Admin\HasPluginArea;
use Teme\Contracts\Admin\HasRecordHeader;
use Teme\Contracts\Admin\HasRecordStatistics;
use Teme\Contracts\Admin\HasRowById;
use Teme\Contracts\Admin\Part;
use Teme\Contracts\Admin\PartBar;
use Teme\Contracts\Admin\PartButton;
use Teme\Contracts\Admin\PartLink;
use Teme\Contracts\Admin\PluginArea;
use Teme\Contracts\Admin\RecordHeader;
use Teme\Contracts\Admin\RecordPage;
use Teme\Contracts\Admin\Row;
use Teme\Contracts\Admin\RowPage;
use Teme\Contracts\Admin\Saved;
use Teme\Contracts\Admin\TableQuery;
use Teme\Contracts\Admin\TransfersRecords;
use Teme\Contracts\Ai\AiAnswer;
use Teme\Contracts\Ai\AiAsk;
use Teme\Contracts\Ai\AiEmbed;
use Teme\Contracts\Ai\AiEmbeddings;
use Teme\Contracts\Ai\AiRefused;
use Teme\Contracts\Ai\AiRun;
use Teme\Contracts\Ai\AiRunAnswer;
use Teme\Contracts\Ai\AiSource;
use Teme\Contracts\Ai\AiStanding;
use Teme\Contracts\Ai\AiTurn;
use Teme\Contracts\Ai\SiteAi;
use Teme\Contracts\Ai\SiteAiRuns;
use Teme\Contracts\Ai\SiteEmbeddings;
use Teme\Contracts\Cards\ThemeRegion;
use Teme\Contracts\Cards\ThemeRegions;
use Teme\Contracts\Content\ArticleLinks;
use Teme\Contracts\Content\BeforeSaveChange;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ContentReviewChanged;
use Teme\Contracts\Content\ContentWriter;
use Teme\Contracts\Content\EditorialStage;
use Teme\Contracts\Content\EditorialStages;
use Teme\Contracts\Content\FeaturedImage;
use Teme\Contracts\Content\FieldVeto;
use Teme\Contracts\Content\ImageSize;
use Teme\Contracts\Content\ItemAddressChanged;
use Teme\Contracts\Content\ItemBody;
use Teme\Contracts\Content\ItemBodyReader;
use Teme\Contracts\Content\ItemCard;
use Teme\Contracts\Content\ItemCardReader;
use Teme\Contracts\Content\ItemChanges;
use Teme\Contracts\Content\ItemCredit;
use Teme\Contracts\Content\ItemLinkCounts;
use Teme\Contracts\Content\ItemLinksReader;
use Teme\Contracts\Content\ItemMedia;
use Teme\Contracts\Content\ItemMediaReader;
use Teme\Contracts\Content\ItemPage;
use Teme\Contracts\Content\ItemQuery;
use Teme\Contracts\Content\ItemRef;
use Teme\Contracts\Content\ItemSnapshot;
use Teme\Contracts\Content\LinkAddresses;
use Teme\Contracts\Content\LinkAttributes;
use Teme\Contracts\Content\NewItem;
use Teme\Contracts\Content\OutboundLink;
use Teme\Contracts\Content\PublishedCounter;
use Teme\Contracts\Content\QueueCounter;
use Teme\Contracts\Content\QueuedItem;
use Teme\Contracts\Content\QueuePage;
use Teme\Contracts\Content\QueueQuery;
use Teme\Contracts\Content\ReadRefused;
use Teme\Contracts\Content\SaveDraftValues;
use Teme\Contracts\Content\SaveWarning;
use Teme\Contracts\Content\WriteRefused;
use Teme\Contracts\Editor\CheckedItem;
use Teme\Contracts\Editor\CheckResult;
use Teme\Contracts\Editor\EditorPanel;
use Teme\Contracts\Editor\EditorPanelContext;
use Teme\Contracts\Editor\HasEditorChecks;
use Teme\Contracts\Editor\HasEditorPanels;
use Teme\Contracts\Editor\HearsSuggestionAnswers;
use Teme\Contracts\Editor\PanelView;
use Teme\Contracts\Editor\SuggestedChange;
use Teme\Contracts\Editor\Suggestion;
use Teme\Contracts\Editor\SuggestionAnswer;
use Teme\Contracts\Figures\FigureHit;
use Teme\Contracts\Figures\FiguresAnswer;
use Teme\Contracts\Figures\FiguresCache;
use Teme\Contracts\Figures\FiguresFreshness;
use Teme\Contracts\Figures\FiguresItem;
use Teme\Contracts\Figures\FiguresQuery;
use Teme\Contracts\Figures\HandlesFigureHits;
use Teme\Contracts\Figures\HasFigures;
use Teme\Contracts\Figures\ItemFigures;
use Teme\Contracts\Head\HasHeadMeta;
use Teme\Contracts\Head\HeadMeta;
use Teme\Contracts\Head\HeadPage;
use Teme\Contracts\Hooks\HookSender;
use Teme\Contracts\Hooks\PluginHookEvent;
use Teme\Contracts\Http\AnswerTooLarge;
use Teme\Contracts\Http\HostRefused;
use Teme\Contracts\Http\HttpAnswer;
use Teme\Contracts\Http\HttpDownload;
use Teme\Contracts\Http\OutboundDelete;
use Teme\Contracts\Http\OutboundDownloads;
use Teme\Contracts\Http\OutboundHttp;
use Teme\Contracts\Http\OutboundTogether;
use Teme\Contracts\Http\RequestFailed;
use Teme\Contracts\Import\ReportsOptions;
use Teme\Contracts\Insertions\ApprovalStates;
use Teme\Contracts\Insertions\GroupsInsertions;
use Teme\Contracts\Insertions\InlineScripts;
use Teme\Contracts\Insertions\PageFacts;
use Teme\Contracts\Insertions\PageInsertion;
use Teme\Contracts\Insertions\PageInsertionContributor;
use Teme\Contracts\Insertions\PagePosition;
use Teme\Contracts\Insertions\WebsiteSuggestions;
use Teme\Contracts\Jobs\JobContext;
use Teme\Contracts\Jobs\JobFailed;
use Teme\Contracts\Jobs\JobHandler;
use Teme\Contracts\Jobs\Jobs;
use Teme\Contracts\Jobs\JobStopped;
use Teme\Contracts\Jobs\PluginHasJobs;
use Teme\Contracts\Jobs\QueueOptions;
use Teme\Contracts\Lists\Cell;
use Teme\Contracts\Lists\CellPart;
use Teme\Contracts\Lists\HasListColumns;
use Teme\Contracts\Lists\HasPluginLists;
use Teme\Contracts\Lists\ListColumn;
use Teme\Contracts\Lists\ListRow;
use Teme\Contracts\Lists\ListRows;
use Teme\Contracts\Lists\PluginList;
use Teme\Contracts\Meaning\MeaningRefused;
use Teme\Contracts\Meaning\MeaningStatus;
use Teme\Contracts\Meaning\NearHit;
use Teme\Contracts\Meaning\NearHits;
use Teme\Contracts\Meaning\NearRequest;
use Teme\Contracts\Meaning\SiteMeaning;
use Teme\Contracts\Media\FiltersMediaSource;
use Teme\Contracts\Media\MediaItem;
use Teme\Contracts\Media\MediaPage;
use Teme\Contracts\Media\MediaQuery;
use Teme\Contracts\Media\MediaReader;
use Teme\Contracts\Media\MediaSourceUnavailable;
use Teme\Contracts\Media\MediaWriter;
use Teme\Contracts\People\PeopleReader;
use Teme\Contracts\People\PersonInvited;
use Teme\Contracts\People\PersonJoined;
use Teme\Contracts\People\PersonPage;
use Teme\Contracts\People\PersonRef;
use Teme\Contracts\People\WriterProfile;
use Teme\Contracts\People\WriterProfilePage;
use Teme\Contracts\People\WriterProfiles;
use Teme\Contracts\Plugins\ActionAnswer;
use Teme\Contracts\Plugins\ActionRequest;
use Teme\Contracts\Plugins\Capability;
use Teme\Contracts\Plugins\HandlesActions;
use Teme\Contracts\Plugins\PluginActions;
use Teme\Contracts\Routes\PublicCookie;
use Teme\Contracts\Routes\PublicResponse;
use Teme\Contracts\Security\GateRules;
use Teme\Contracts\Security\GateRuleSet;
use Teme\Contracts\Security\SecurityLines;
use Teme\Contracts\Settings\OffersSettingChoices;
use Teme\Contracts\Settings\PluginSecretStore;
use Teme\Contracts\Settings\PluginSettingsWriter;
use Teme\Contracts\Settings\SettingChoice;
use Teme\Contracts\Site\AddressAnswer;
use Teme\Contracts\Site\AddressAnswers;
use Teme\Contracts\Site\SiteInfo;
use Teme\Contracts\Site\SiteLanguage;
use Teme\Contracts\Sitemaps\ChoosesSitemapParts;
use Teme\Contracts\Sitemaps\HasSitemaps;
use Teme\Contracts\Sitemaps\PluginSitemap;
use Teme\Contracts\Sitemaps\SitemapChoice;
use Teme\Contracts\Sitemaps\SitemapEntry;
use Teme\Contracts\Sitemaps\SitemapPart;
use Teme\Contracts\Sitemaps\SitemapParts;
use Teme\Contracts\Sitemaps\SitemapPartsReader;
use Teme\Contracts\Status\ChecksStatus;
use Teme\Contracts\Status\StatusCheck;
use Teme\Contracts\Status\StatusNotice;
use Teme\Contracts\StructuredData\FaqCard;
use Teme\Contracts\StructuredData\FaqPair;
use Teme\Contracts\StructuredData\GraphNode;
use Teme\Contracts\StructuredData\HasStructuredData;
use Teme\Contracts\StructuredData\Step;
use Teme\Contracts\StructuredData\StepsCard;
use Teme\Contracts\Support\RequestMemo;
use Teme\Contracts\Taxonomy\TermReader;
use Teme\Contracts\Taxonomy\TermUpdated;
use Teme\Contracts\Tools\HasTools;
use Teme\Contracts\Tools\PreviewsChanges;
use Teme\Contracts\Tools\ToolCall;
use Teme\Contracts\Tools\ToolChange;
use Teme\Contracts\Tools\ToolHandler;
use Teme\Contracts\Tools\ToolPreview;
use Teme\Contracts\Tools\ToolRefused;
use Teme\Contracts\Tools\ToolResult;

it('gives every new contract its @since and nothing from a framework', function (string $class, string $since, array $later = []): void {
    $reflection = new ReflectionClass($class);

    expect($reflection->getDocComment())->toContain('@since '.$since);

    foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if ($method->getDeclaringClass()->getName() !== $class || ! $method->isUserDefined()) {
            continue;
        }

        // A method added later carries the release it arrived in (.ai/rules/contracts.md).
        expect($method->getDocComment())->toContain('@since '.($later[$method->getName()] ?? $since));
    }

    $types = [];

    foreach ($reflection->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
        $types[] = $property->getType();
    }

    foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if ($method->getDeclaringClass()->getName() !== $class) {
            continue;
        }

        $types[] = $method->getReturnType();

        foreach ($method->getParameters() as $parameter) {
            $types[] = $parameter->getType();
        }
    }

    foreach (array_filter($types) as $type) {
        $named = $type instanceof ReflectionNamedType ? [$type] : $type->getTypes();

        foreach ($named as $one) {
            if ($one->isBuiltin() || in_array($one->getName(), ['self', 'static', DateTimeImmutable::class, Throwable::class], true)) {
                continue;
            }

            expect($one->getName())->toStartWith('Teme\\Contracts\\');
        }
    }
})->with([
    [Capability::class, '0.5.0'],
    [StatusCheck::class, '0.5.0'],
    [StatusNotice::class, '0.5.0'],
    [ChecksStatus::class, '0.5.0'],
    [OutboundHttp::class, '0.5.0', ['postForm' => '1.0.0', 'postMultipart' => '1.7.0', 'postRaw' => '1.7.0']],
    [HttpAnswer::class, '0.5.0'],
    [OutboundDownloads::class, '1.9.0'],
    [HttpDownload::class, '1.9.0'],
    [OutboundTogether::class, '1.30.0'],
    [OutboundDelete::class, '1.40.0'],
    [ItemMediaReader::class, '1.40.0'],
    [ItemMedia::class, '1.40.0'],
    [FiltersMediaSource::class, '1.30.0'],
    [MediaSourceUnavailable::class, '1.30.0'],
    [SecurityLines::class, '1.9.0'],
    [GateRules::class, '1.11.0'],
    [GateRuleSet::class, '1.11.0'],
    [PublicCookie::class, '1.11.0'],
    [PublicResponse::class, '1.0.0', ['grantPass' => '1.11.0', 'withCookie' => '1.11.0']],
    [PluginSecretStore::class, '1.9.0'],
    [HostRefused::class, '0.5.0'],
    [AnswerTooLarge::class, '0.5.0'],
    [RequestFailed::class, '0.5.0'],
    [ItemRef::class, '0.5.0'],
    [ContentWriter::class, '1.0.0', ['unpublish' => '1.3.0', 'submitForReview' => '1.30.0']],
    [NewItem::class, '1.0.0'],
    [ItemChanges::class, '1.0.0'],
    [WriteRefused::class, '1.0.0', ['__construct' => '1.20.0']],
    [MediaWriter::class, '1.0.0'],
    [HasListColumns::class, '1.0.0'],
    [ListColumn::class, '1.0.0'],
    [ListRows::class, '1.0.0'],
    [ListRow::class, '1.0.0'],
    [Cell::class, '1.0.0', ['link' => '1.9.0', 'type' => '1.26.0', 'group' => '1.28.0', 'onOff' => '1.37.0', 'time' => '1.39.0', 'code' => '1.39.0']],
    [CellPart::class, '1.28.0'],
    [AnswersFieldButtons::class, '1.37.0'],
    [FieldAnswer::class, '1.37.0'],
    [DrawsPageParts::class, '1.38.0'],
    [Part::class, '1.38.0'],
    [PartBar::class, '1.38.0'],
    [PartButton::class, '1.38.0'],
    [PartLink::class, '1.38.0'],
    [SiteInfo::class, '1.0.0', ['timeZone' => '1.9.0', 'languages' => '1.27.0', 'editAddress' => '1.30.0']],
    [PluginSettingsWriter::class, '1.0.0'],
    [QueueOptions::class, '1.0.0'],
    [HasPluginLists::class, '1.0.0'],
    [PluginList::class, '1.0.0'],
    [PageInsertionContributor::class, '1.0.0'],
    [GroupsInsertions::class, '1.22.0'],
    [PageInsertion::class, '1.0.0'],
    [PagePosition::class, '1.0.0', ['regionStart' => '1.9.0', 'regionEnd' => '1.9.0', 'beforeTitle' => '1.14.0', 'afterTitle' => '1.14.0']],
    [PageFacts::class, '1.0.0'],
    [InlineScripts::class, '1.0.0', ['requestFor' => '1.22.0']],
    [WebsiteSuggestions::class, '1.11.0'],
    [SiteAi::class, '1.0.0'],
    [AiAsk::class, '1.0.0'],
    [AiAnswer::class, '1.0.0'],
    [AiStanding::class, '1.0.0'],
    [AiRefused::class, '1.0.0'],
    [ContentReader::class, '1.0.0'],
    [ItemCardReader::class, '1.9.0'],
    [ItemBodyReader::class, '1.11.0'],
    [ItemLinksReader::class, '1.27.0'],
    [ItemLinkCounts::class, '1.27.0'],
    [SiteLanguage::class, '1.27.0'],
    [ContentReviewChanged::class, '1.27.0'],
    [ItemBody::class, '1.11.0'],
    [QueueCounter::class, '1.11.0'],
    [PublishedCounter::class, '1.36.0'],
    [ItemQuery::class, '1.0.0'],
    [ItemPage::class, '1.0.0'],
    [ItemSnapshot::class, '1.0.0'],
    [ReadRefused::class, '1.0.0'],
    [QueueQuery::class, '1.0.0'],
    [QueuedItem::class, '1.0.0'],
    [QueuePage::class, '1.0.0'],
    [PeopleReader::class, '1.0.0'],
    [WriterProfiles::class, '1.36.0'],
    [WriterProfile::class, '1.36.0'],
    [WriterProfilePage::class, '1.36.0'],
    [PersonRef::class, '1.0.0'],
    [PersonPage::class, '1.0.0'],
    [HookSender::class, '1.0.0'],
    [ArticleLinks::class, '1.0.0'],
    [LinkAttributes::class, '1.0.0'],
    [OutboundLink::class, '1.0.0'],
    [HasPluginArea::class, '1.0.0'],
    [PluginArea::class, '1.0.0'],
    [AreaContext::class, '1.0.0'],
    [AreaPeriod::class, '1.9.0', ['__construct' => '1.15.0', 'days' => '1.15.0']],
    [HasRecordHeader::class, '1.9.0'],
    [RecordHeader::class, '1.9.0'],
    [HasAreaCounts::class, '1.9.0'],
    [Figure::class, '1.0.0'],
    [Chart::class, '1.0.0'],
    [TableQuery::class, '1.0.0', ['__construct' => '1.11.0']],
    [RowPage::class, '1.0.0'],
    [Row::class, '1.0.0'],
    [Saved::class, '1.0.0'],
    [HasEditorPanels::class, '1.0.0'],
    [EditorPanel::class, '1.0.0'],
    [EditorPanelContext::class, '1.0.0'],
    [PanelView::class, '1.0.0'],
    [Suggestion::class, '1.0.0'],
    [SuggestionAnswer::class, '1.29.0'],
    [HearsSuggestionAnswers::class, '1.29.0'],
    [SuggestedChange::class, '1.0.0'],
    [HasEditorChecks::class, '1.1.0'],
    [CheckedItem::class, '1.1.0'],
    [CheckResult::class, '1.1.0'],
    [HeadPage::class, '1.1.0'],
    [HasHeadMeta::class, '1.1.0'],
    [HeadMeta::class, '1.1.0'],
    [HasStructuredData::class, '1.1.0'],
    [GraphNode::class, '1.1.0'],
    [FaqCard::class, '1.1.0'],
    [FaqPair::class, '1.1.0'],
    [StepsCard::class, '1.1.0'],
    [Step::class, '1.1.0'],
    [HasSitemaps::class, '1.1.0'],
    [PluginSitemap::class, '1.1.0'],
    [SitemapEntry::class, '1.1.0'],
    [ItemCard::class, '1.9.0'],
    [FeaturedImage::class, '1.9.0'],
    [ImageSize::class, '1.9.0'],
    [PersonInvited::class, '1.9.0'],
    [PersonJoined::class, '1.9.0'],
    [JobFailed::class, '1.9.0'],
    [AiSource::class, '1.11.0'],
    [HasRowById::class, '1.11.0'],
    [TransfersRecords::class, '1.21.0'],
    [RecordPage::class, '1.21.0'],
    [SaveWarning::class, '1.11.0'],
    [HasAreaEarliest::class, '1.15.0'],
    [HasRecordStatistics::class, '1.15.0'],
    [BeforeSaveChange::class, '1.16.0'],
    [SaveDraftValues::class, '1.16.0'],
    [FieldVeto::class, '1.16.0'],
    [ChoosesSitemapParts::class, '1.16.0'],
    [SitemapPart::class, '1.16.0'],
    [SitemapParts::class, '1.16.0'],
    [SitemapChoice::class, '1.16.0'],
    [SitemapPartsReader::class, '1.16.0'],
    [OffersSettingChoices::class, '1.16.0'],
    [SettingChoice::class, '1.16.0'],
    [HasTools::class, '1.17.0'],
    [ToolHandler::class, '1.17.0'],
    [PreviewsChanges::class, '1.17.0'],
    [ToolCall::class, '1.17.0'],
    [ToolPreview::class, '1.17.0'],
    [ToolChange::class, '1.17.0'],
    [ToolResult::class, '1.17.0'],
    [ToolRefused::class, '1.17.0'],
    [SiteMeaning::class, '1.19.0'],
    [NearRequest::class, '1.19.0'],
    [NearHit::class, '1.19.0'],
    [NearHits::class, '1.19.0'],
    [MeaningStatus::class, '1.19.0'],
    [MeaningRefused::class, '1.19.0'],
    [SiteEmbeddings::class, '1.19.0'],
    [AiEmbed::class, '1.19.0'],
    [AiEmbeddings::class, '1.19.0'],
    [PluginActions::class, '1.20.0'],
    [HandlesActions::class, '1.20.0'],
    [ActionRequest::class, '1.20.0'],
    [ActionAnswer::class, '1.20.0'],
    [PluginHookEvent::class, '1.20.0'],
    [ReportsOptions::class, '1.20.0'],
    [HasFigures::class, '1.23.0'],
    [FiguresQuery::class, '1.23.0'],
    [FiguresItem::class, '1.23.0'],
    [FiguresAnswer::class, '1.23.0'],
    [FiguresFreshness::class, '1.23.0'],
    [ItemFigures::class, '1.23.0'],
    [HandlesFigureHits::class, '1.23.0'],
    [FigureHit::class, '1.23.0'],
    [SiteAiRuns::class, '1.24.0'],
    [AiRun::class, '1.24.0'],
    [AiTurn::class, '1.24.0'],
    [AiRunAnswer::class, '1.24.0'],
    [MediaReader::class, '1.42.0'],
    [MediaQuery::class, '1.42.0'],
    [MediaPage::class, '1.42.0'],
    [MediaItem::class, '1.42.0'],
    [TermReader::class, '1.42.0'],
    [LinkAddresses::class, '1.42.0'],
    [ItemCredit::class, '1.42.0'],
    [ItemAddressChanged::class, '1.42.0'],
    [ThemeRegions::class, '1.42.0'],
    [ThemeRegion::class, '1.42.0'],
    [ApprovalStates::class, '1.42.0'],
    [AddressAnswers::class, '1.42.0'],
    [AddressAnswer::class, '1.42.0'],
    [EditorialStage::class, '1.42.0'],
    [EditorialStages::class, '1.42.0'],
    [FiguresCache::class, '1.43.0'],
]);

it('does not accept a language on ItemChanges or via on publish and schedule inputs', function (): void {
    expect((new ReflectionClass(ItemChanges::class))->hasProperty('language'))->toBeFalse()
        ->and((new ReflectionClass(PublishRevisionInput::class))->hasProperty('via'))->toBeFalse()
        ->and((new ReflectionClass(SchedulePublicationInput::class))->hasProperty('via'))->toBeFalse();
});

it('names the capabilities a plugin can ask for in the first release', function (): void {
    expect(array_column(Capability::cases(), 'value'))->toBe([
        'content.read',
        'content.write',
        'media.read',
        'media.write',
        'content.insert',
        'http',
        'jobs',
        'routes.public',
        'import.wordpress',
        'fediverse.read',
        'fediverse.send',
        'feeds.links',
        'pages.insert',
        'ai',
        'people.read',
        'notices.send',
        'content.links',
        'pages.head',
        'sitemaps',
        'directory.read',
        'content.submissions',
        'redirects',
        'comments.check',
        'search.read',
        'import.read',
        'security.log', 'terms.write', 'site.scripts',
        'requests.gate',
        'tools',
        'meaning.read',
        'plugins.ask',
        'hooks.listen-plugins',
        'media.sources',
        'cards.attributes',
        'content.statuses',
        'admin.code',
        'people.signins',
        'security.read',
        'pages.headers',
        'site.consent',
        'figures.provide',
        'accounts.use',
    ]);
});

it('gives every jobs contract its @since 1.0.0 and nothing from a framework', function (string $class, array $later = []): void {
    $reflection = new ReflectionClass($class);

    expect($reflection->getDocComment())->toContain('@since 1.0.0');

    foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if ($method->getDeclaringClass()->getName() !== $class || ! $method->isUserDefined()) {
            continue;
        }

        // A method added later carries the release it arrived in (.ai/rules/contracts.md).
        expect($method->getDocComment())->toContain('@since '.($later[$method->getName()] ?? '1.0.0'));
    }

    $types = [];

    foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if ($method->getDeclaringClass()->getName() !== $class) {
            continue;
        }

        $types[] = $method->getReturnType();

        foreach ($method->getParameters() as $parameter) {
            $types[] = $parameter->getType();
        }
    }

    foreach (array_filter($types) as $type) {
        $named = $type instanceof ReflectionNamedType ? [$type] : $type->getTypes();

        foreach ($named as $one) {
            if ($one->isBuiltin() || in_array($one->getName(), ['self', 'static'], true)) {
                continue;
            }

            expect($one->getName())->toStartWith('Teme\\Contracts\\');
        }
    }
})->with([
    [Jobs::class],
    [JobHandler::class],
    [JobContext::class, ['summary' => '1.9.0', 'permissions' => '1.9.0']],
    [JobStopped::class],
    [PluginHasJobs::class],
]);

it('decodes an answerâ€™s JSON, and refuses JSON that isnâ€™t', function (): void {
    expect((new HttpAnswer(200, '{"a":1}', []))->json())->toBe(['a' => 1]);

    expect(fn () => (new HttpAnswer(200, 'nope', []))->json())->toThrow(JsonException::class);
});

it('keeps the schema in step with the capability names and the host rule', function (): void {
    $schema = json_decode((string) file_get_contents(base_path('packages/teme-contracts/schema/teme-plugin.schema.json')), true, flags: JSON_THROW_ON_ERROR);

    expect($schema['properties']['capabilities']['items']['enum'])->toBe(array_column(Capability::cases(), 'value'))
        ->and('/'.$schema['properties']['hosts']['items']['pattern'].'/D')->toBe(HostPattern::PATTERN)
        ->and($schema['properties']['code']['pattern'])->toBe('^'.ManifestValidator::CODE_PATTERN.'$');
});

it('takes each value added later with a default, so code that builds a snapshot, a new item or changes keeps working', function (string $class, string $name, mixed $default, string $since): void {
    $constructor = new ReflectionMethod($class, '__construct');
    $added = collect($constructor->getParameters())->first(fn (ReflectionParameter $parameter): bool => $parameter->getName() === $name);

    expect($added?->isDefaultValueAvailable())->toBeTrue()
        ->and($added->getDefaultValue())->toBe($default)
        ->and((string) $constructor->getDocComment())->toMatch('/@since '.preg_quote($since, '/').' Takes [^\n]*\$'.$name.'\b/');
})->with([
    [ItemSnapshot::class, 'own', [], '1.11.0'],
    [ItemSnapshot::class, 'visibility', 'public', '1.30.0'],
    [ItemSnapshot::class, 'scheduledRevisionId', null, '1.42.0'],
    [ItemBody::class, 'terms', [], '1.42.0'],
    [ItemBody::class, 'credits', [], '1.42.0'],
    [QueueQuery::class, 'visibility', [], '1.42.0'],
    [TermUpdated::class, 'formerSlug', null, '1.42.0'],
    [ItemChanges::class, 'own', null, '1.11.0'],
    [ItemChanges::class, 'private', null, '1.30.0'],
    [NewItem::class, 'own', [], '1.30.0'],
    [NewItem::class, 'private', false, '1.30.0'],
]);

it('gives RequestMemo its @since and nothing from a framework, taking PHP’s own Closure', function (): void {
    $reflection = new ReflectionClass(RequestMemo::class);
    $remember = $reflection->getMethod('remember');

    expect($reflection->getDocComment())->toContain('@since 1.18.0')
        ->and($remember->getDocComment())->toContain('@since 1.18.0')
        ->and(array_map(fn (ReflectionMethod $method): string => $method->getName(), $reflection->getMethods()))->toBe(['remember'])
        ->and(array_map(fn (ReflectionParameter $parameter): string => (string) $parameter->getType(), $remember->getParameters()))->toBe(['string', Closure::class])
        ->and((string) $remember->getReturnType())->toBe('mixed');
});
