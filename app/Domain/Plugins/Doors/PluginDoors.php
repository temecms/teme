<?php

/**
 * What Teme offers a plugin's constructor: the settings reader, its own
 * secrets, the site's public facts, the content and media write doors when granted, the outbound
 * door to its hosts and those agreed in its settings when it was granted
 * http, InsertionsChanged and the InlineScripts door when it was granted
 * content.insert or pages.insert (I-064), and the other doors its capabilities open
 * (I-3353), the writer of its own settings when it declares any, the
 * content reader when it was granted content.read, Submissions when it was
 * granted content.submissions, the people reader
 * when it was granted people.read, SiteAi when it was granted ai and
 * declares AI tasks, and SiteEmbeddings beside it (issue 948), and SiteAiRuns when one of its tasks needs tools, HookSender when it declares hooks of its own, and
 * Notices for its declared kinds when it was granted notices.send, and
 * RedirectWriter when it was granted redirects, and TermWriter when it was
 * granted terms.write, and GateRules when it was granted requests.gate,
 * and SitemapPartsReader when it was granted sitemaps, and SecurityReader
 * when it was granted security.read, and ConnectedAccounts when it was
 * granted accounts.use.
 * Bound as the loader's PluginServices.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Doors;

use App\Domain\Accounts\AccountSender;
use App\Domain\Accounts\DeclaredAccounts;
use App\Domain\Ai\Plugins\DeclaredAiTask;
use App\Domain\Ai\Plugins\PluginAiTasks;
use App\Domain\Ai\Plugins\PluginSiteAi;
use App\Domain\Ai\Plugins\PluginSiteAiRuns;
use App\Domain\Ai\Plugins\PluginSiteEmbeddings;
use App\Domain\Cards\Plugin\CoreCardsChanged;
use App\Domain\Contents\Queries\ItemCards;
use App\Domain\Contents\Queries\ItemLinks;
use App\Domain\Contents\Queries\ItemSnapshots;
use App\Domain\Contents\Queries\PublishedItems;
use App\Domain\Contents\Queries\QueuedItems;
use App\Domain\Fediverse\Sockets\PluginFollowers;
use App\Domain\Fediverse\Sockets\PluginSender;
use App\Domain\Hooks\HookDispatcher;
use App\Domain\Jobs\Operations\StartJob;
use App\Domain\Meaning\Plugins\PluginSiteMeaning;
use App\Domain\Notices\NoticeSender;
use App\Domain\Plugins\Actions\PluginActionDoor;
use App\Domain\Plugins\Consent;
use App\Domain\Plugins\Downloads\DeclaredDownloads;
use App\Domain\Plugins\Downloads\DownloadFolders;
use App\Domain\Plugins\Hooks\DeclaredHooks;
use App\Domain\Plugins\Hooks\PluginHookSender;
use App\Domain\Plugins\Jobs\PluginJobs;
use App\Domain\Plugins\Notices\DeclaredNotices;
use App\Domain\Plugins\Notices\NoticeRate;
use App\Domain\Plugins\Notices\PluginNotices;
use App\Domain\Plugins\PluginRecords;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\Seams\PluginServices;
use App\Domain\Plugins\SecurityLines\DeclaredSecurityKinds;
use App\Domain\Plugins\SettingHosts;
use App\Domain\Security\SecurityLog;
use App\Domain\Site\CoreSiteInfo;
use App\Domain\Site\Insertions\CoreInsertionsChanged;
use App\Domain\Site\Insertions\Scripts\PluginInlineScripts;
use App\Domain\Site\Insertions\Websites\PluginWebsiteSuggestions;
use App\Domain\Sitemaps\SitemapPartsOnSite;
use App\Domain\Updates\TemeVersion;
use App\Domain\Users\Queries\AuthorOptions;
use Teme\Contracts\Accounts\ConnectedAccounts;
use Teme\Contracts\Ai\SiteAi;
use Teme\Contracts\Ai\SiteAiRuns;
use Teme\Contracts\Ai\SiteEmbeddings;
use Teme\Contracts\Cards\CardsChanged;
use Teme\Contracts\Cards\ThemeRegions;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ContentWriter;
use Teme\Contracts\Content\EditorialStages;
use Teme\Contracts\Content\HtmlToDocument;
use Teme\Contracts\Content\ItemBodyReader;
use Teme\Contracts\Content\ItemCardReader;
use Teme\Contracts\Content\ItemLinksReader;
use Teme\Contracts\Content\ItemMediaReader;
use Teme\Contracts\Content\LinkAddresses;
use Teme\Contracts\Content\PublishedCounter;
use Teme\Contracts\Content\QueueCounter;
use Teme\Contracts\Content\Submissions;
use Teme\Contracts\Directory\VerifiedDirectory;
use Teme\Contracts\Fediverse\FediverseFollowers;
use Teme\Contracts\Fediverse\FediverseSender;
use Teme\Contracts\Figures\FiguresCache;
use Teme\Contracts\Hooks\HookSender;
use Teme\Contracts\Http\OutboundDelete;
use Teme\Contracts\Http\OutboundDownloads;
use Teme\Contracts\Http\OutboundHttp;
use Teme\Contracts\Http\OutboundTogether;
use Teme\Contracts\Insertions\ApprovalStates;
use Teme\Contracts\Insertions\InlineScripts;
use Teme\Contracts\Insertions\InsertionsChanged;
use Teme\Contracts\Insertions\WebsiteSuggestions;
use Teme\Contracts\Jobs\Jobs;
use Teme\Contracts\Meaning\SiteMeaning;
use Teme\Contracts\Media\MediaReader;
use Teme\Contracts\Media\MediaWriter;
use Teme\Contracts\Notices\Notices;
use Teme\Contracts\People\PeopleReader;
use Teme\Contracts\People\WriterProfiles;
use Teme\Contracts\Plugins\Capability;
use Teme\Contracts\Plugins\PluginActions;
use Teme\Contracts\Redirects\RedirectWriter;
use Teme\Contracts\Security\GateRules;
use Teme\Contracts\Security\SecurityLines;
use Teme\Contracts\Security\SecurityReader;
use Teme\Contracts\Settings\PluginSecretStore;
use Teme\Contracts\Settings\PluginSettingsWriter;
use Teme\Contracts\Settings\SecretReader;
use Teme\Contracts\Settings\SettingsReader;
use Teme\Contracts\Site\AddressAnswers;
use Teme\Contracts\Site\SiteInfo;
use Teme\Contracts\Sitemaps\SitemapPartsReader;
use Teme\Contracts\Support\RequestMemo;
use Teme\Contracts\Taxonomy\TermReader;
use Teme\Contracts\Taxonomy\TermWriter;

final readonly class PluginDoors implements PluginServices
{
    public function __construct(
        private SettingsReader $settings,
        private SecretReader $secrets,
        private HostResolver $resolver,
        private StartJob $start,
        private PluginRegistry $registry,
        private SettingHosts $settingHosts,
        private CoreSiteInfo $site,
        private PublishedItems $published,
        private ItemSnapshots $snapshots,
        private QueuedItems $queued,
        private ItemCards $cards,
        private AuthorOptions $authors,
        private HookDispatcher $dispatcher,
        private NoticeSender $notices,
        private HtmlToDocument $html,
        private SecurityLog $securityLog,
    ) {}

    /**
     * Returns each service offered to this plugin, by the contract it is
     * asked for by.
     *
     * @param  list<string>  $capabilities  what the plugin was granted
     * @param  list<string>  $hosts  the hosts the outbound door may reach
     * @param  int|null  $httpSeconds  outbound ceiling; null keeps the ordinary 10 seconds
     * @param  int|null  $answerBytes  outbound answer ceiling; null keeps the ordinary 1 MB
     * @param  bool  $long  built for a long job's run; a run given $httpSeconds is one too
     *
     * @return array<class-string, object>
     */
    public function for(string $name, string $code, array $capabilities, array $hosts, ?int $httpSeconds = null, ?int $answerBytes = null, bool $long = false): array
    {
        $offered = [
            SettingsReader::class => $this->settings,
            SecretReader::class => new PluginSecrets($code, $this->secrets),
        ];

        if (in_array(Capability::ContentWrite->value, $capabilities, true)) {
            $offered[ContentWriter::class] = new PluginContentWriter($code, in_array(Capability::TermsWrite->value, $capabilities, true) || TemeVersion::namesKitOne($this->registry->find($name)?->manifest?->teme() ?? ''));
        }

        // Its own stages, and drafts between them (docs/guides/developers/plugins/editorial-stages.md).
        if (in_array(Capability::ContentStatuses->value, $capabilities, true)) {
            $offered[EditorialStages::class] = new PluginEditorialStages($code);
        }

        if (in_array(Capability::ContentSubmissions->value, $capabilities, true)) {
            $offered[Submissions::class] = new PluginSubmissions($code);
        }

        if (in_array(Capability::MediaWrite->value, $capabilities, true)) {
            $offered[MediaWriter::class] = new PluginMediaWriter($hosts, $this->resolver, fn (): array => $this->settingHosts->reachable($name));
        }

        if (in_array(Capability::Http->value, $capabilities, true)) {
            // The hosts agreed in its settings are read at each call, never fixed here (docs/plans/plugin-sockets-1.md, A2).
            // Downloads are a long job's only, into the plugin's own folder (docs/guides/developers/plugins/outbound-files.md).
            $longRun = $long || $httpSeconds !== null;
            $downloadManifest = $this->registry->find($name)?->manifest;
            $downloads = $downloadManifest === null ? DeclaredDownloads::DEFAULT_BYTES : DeclaredDownloads::of($downloadManifest);
            $http = new PluginHttp($hosts, $this->resolver, maxBytes: $answerBytes ?? PluginHttp::MOST_BYTES, mostSeconds: $httpSeconds ?? PluginHttp::MOST_SECONDS, settingHosts: fn (): array => $this->settingHosts->reachable($name), ownPath: $this->registry->find($name)?->path, downloadFolder: $longRun ? DownloadFolders::pathFor($code) : null, downloadBytes: $downloads);
            $offered[OutboundHttp::class] = $http;
            // Given everywhere, as a constructor is built outside a long job too; it refuses a download there (issue 1316).
            $offered[OutboundDownloads::class] = $http;
            $offered[OutboundTogether::class] = $http;
            $offered[OutboundDelete::class] = $http;
        }

        if (in_array(Capability::Jobs->value, $capabilities, true)) {
            $offered[Jobs::class] = new PluginJobs($name, $code, $this->start, $this->registry);
        }

        if (in_array(Capability::ContentInsert->value, $capabilities, true) || in_array(Capability::PagesInsert->value, $capabilities, true)) {
            $offered[InsertionsChanged::class] = new CoreInsertionsChanged($name);
            $offered[InlineScripts::class] = new PluginInlineScripts($code);
            $offered[WebsiteSuggestions::class] = new PluginWebsiteSuggestions($code);
            $offered[ApprovalStates::class] = new PluginApprovalStates($code);
        }

        // What its cards draw changed (docs/guides/developers/plugins/cards.md).
        if (in_array(Capability::PagesInsert->value, $capabilities, true)) {
            $offered[CardsChanged::class] = new CoreCardsChanged($code, $name);
            $offered[ThemeRegions::class] = app(PluginThemeRegions::class, ['code' => $code]);
        }

        // What the library holds, for a person who may open it (docs/guides/developers/plugins/media-read.md).
        if (in_array(Capability::MediaRead->value, $capabilities, true)) {
            $offered[MediaReader::class] = new PluginMediaReader;
        }

        // What Teme keeps of its views and visitors (docs/guides/developers/plugins/figures.md).
        if (in_array(Capability::FiguresProvide->value, $capabilities, true)) {
            $offered[FiguresCache::class] = new PluginFiguresCache($code);
        }

        if (in_array(Capability::FediverseRead->value, $capabilities, true)) {
            $offered[FediverseFollowers::class] = new PluginFollowers;
        }

        if (in_array(Capability::FediverseSend->value, $capabilities, true)) {
            $offered[FediverseSender::class] = new PluginSender($name);
        }

        $offered[SiteInfo::class] = $this->site;
        // Reads nothing and writes nothing, so every plugin is given it.
        $offered[HtmlToDocument::class] = $this->html;
        // Its own values until the request or job ends, so it keeps none in a property (issue 946).
        $offered[RequestMemo::class] = new PluginRequestMemo($code);

        // Its own settings group only, for the person its work runs for (docs/plans/plugin-sockets-1.md).
        $settings = $this->registry->find($name)?->manifest?->contributes()['settings'] ?? null;

        if (is_array($settings) && $settings !== []) {
            $offered[PluginSettingsWriter::class] = new PluginSettingsWrites($code);
        }

        if (in_array(Capability::ContentRead->value, $capabilities, true)) {
            $reader = new PluginContentReader(
                $this->published,
                $this->snapshots,
                $this->queued,
                $this->cards,
                $this->namesOwners($name, $capabilities),
                $code,
            );
            $offered[ContentReader::class] = $reader;
            $offered[ItemCardReader::class] = $reader;
            $offered[QueueCounter::class] = $reader;
            $offered[PublishedCounter::class] = $reader;
            $offered[ItemBodyReader::class] = $reader;
            $offered[ItemMediaReader::class] = $reader;
            $offered[ItemLinksReader::class] = app(ItemLinks::class);
            $offered[LinkAddresses::class] = app(PluginLinkAddresses::class);
            $offered[TermReader::class] = app(PluginTermReader::class);
            $offered[AddressAnswers::class] = app(PluginAddressAnswers::class);
        }

        if (in_array(Capability::DirectoryRead->value, $capabilities, true)) {
            $offered[VerifiedDirectory::class] = app(PluginDirectory::class);
        }

        if (in_array(Capability::PeopleRead->value, $capabilities, true)) {
            $offered[PeopleReader::class] = new PluginPeopleReader($this->authors);
            $offered[WriterProfiles::class] = app(PluginWriterProfiles::class);
        }

        if (in_array(Capability::Redirects->value, $capabilities, true)) {
            $offered[RedirectWriter::class] = new PluginRedirects($code);
        }

        if (in_array(Capability::TermsWrite->value, $capabilities, true)) {
            $offered[TermWriter::class] = new PluginTermWriter($name, $code);
        }

        if (in_array(Capability::Sitemaps->value, $capabilities, true)) {
            $offered[SitemapPartsReader::class] = app(SitemapPartsOnSite::class);
        }

        $manifest = $this->registry->find($name)?->manifest;
        // Its free secrets, for a plugin that declares a secret setting (docs/guides/developers/plugins/settings.md).
        if (is_array($manifest?->contributes()['settings'] ?? null) && array_any($manifest->contributes()['settings'], fn (mixed $setting): bool => is_array($setting) && ($setting['type'] ?? null) === 'secret')) {
            $offered[PluginSecretStore::class] = new PluginSecretStoreWrites($code);
        }

        // Its lines under the plugin's name, of the kinds its manifest declares (docs/guides/developers/plugins/security-log.md).
        if (in_array(Capability::SecurityLog->value, $capabilities, true)) {
            $offered[SecurityLines::class] = new PluginSecurityLines($code, $manifest === null ? [] : DeclaredSecurityKinds::of($manifest), $this->securityLog);
        }

        // Its own lines and its own rule set's counts, read back (docs/guides/developers/plugins/security-log.md).
        if (in_array(Capability::SecurityRead->value, $capabilities, true)) {
            $offered[SecurityReader::class] = new PluginSecurityReader($code);
        }

        // Its one rule set, which Teme enforces itself (docs/guides/developers/plugins/request-gates.md).
        if (in_array(Capability::RequestsGate->value, $capabilities, true)) {
            $offered[GateRules::class] = new PluginGateRules($code);
        }

        $declaredHooks = $manifest === null ? [] : DeclaredHooks::of($manifest);

        // Only a plugin that declares a task it may ask for (I-3434).
        if ($manifest !== null && in_array(Capability::Ai->value, $capabilities, true) && PluginAiTasks::of($manifest) !== []) {
            $offered[SiteAi::class] = new PluginSiteAi($code, $long || $httpSeconds !== null);
            $offered[SiteEmbeddings::class] = new PluginSiteEmbeddings($code);

            // Beside it, only for a plugin with a task that needs tools: a run is made from a queued job alone.
            if (array_any(PluginAiTasks::of($manifest), fn (DeclaredAiTask $task): bool => $task->runs())) {
                $offered[SiteAiRuns::class] = new PluginSiteAiRuns($code, $long || $httpSeconds !== null);
            }
        }

        if (in_array(Capability::NoticesSend->value, $capabilities, true)) {
            $kinds = $manifest === null ? [] : DeclaredNotices::of($manifest);
            $offered[Notices::class] = new PluginNotices($name, $code, array_map(fn (array $kind): string => $kind['audience'], $kinds), $this->notices, new NoticeRate);
        }

        if ($declaredHooks !== []) {
            $offered[HookSender::class] = new PluginHookSender($manifest->label(), array_column($declaredHooks, 'class'), $this->dispatcher, $code, array_column($declaredHooks, 'name', 'class'));
        }

        // It asks other plugins to act, only for the actions its manifest lists and a person agreed to (docs/guides/developers/plugins/plugin-actions.md).
        if (in_array(Capability::PluginsAsk->value, $capabilities, true)) {
            $offered[PluginActions::class] = new PluginActionDoor($name, $code);
        }

        // The accounts of the providers it declared, signed and renewed by Teme (docs/guides/developers/plugins/connected-accounts.md).
        if ($manifest !== null && in_array(Capability::AccountsUse->value, $capabilities, true)) {
            $offered[ConnectedAccounts::class] = new PluginConnectedAccounts($code, array_keys(DeclaredAccounts::of($manifest)), app(AccountSender::class));
        }

        // Nearest in meaning; a text goes through its own embeddings door, when it has one (issue 948).
        if (in_array(Capability::MeaningRead->value, $capabilities, true)) {
            $offered[SiteMeaning::class] = new PluginSiteMeaning($code, self::embeddingsIn($offered));
        }

        return $offered;
    }

    /**
     * Whether this plugin may name draft owners: people.read granted, and
     * the wider stamp on its enabled record; no record names no one.
     *
     * @param  list<string>  $capabilities
     */
    private function namesOwners(string $name, array $capabilities): bool
    {
        if (! in_array(Capability::PeopleRead->value, $capabilities, true)) {
            return false;
        }

        $record = collect(app(PluginRecords::class)->enabled())->first(fn ($row): bool => $row->name === $name);

        return $record !== null && Consent::coversWiderPeopleRead((array) $record->consent);
    }

    /**
     * Returns the plugin's own embeddings door among those offered, or null when it has none.
     *
     * @param  array<class-string, object>  $offered
     */
    private static function embeddingsIn(array $offered): ?SiteEmbeddings
    {
        $door = $offered[SiteEmbeddings::class] ?? null;

        return $door instanceof SiteEmbeddings ? $door : null;
    }
}
