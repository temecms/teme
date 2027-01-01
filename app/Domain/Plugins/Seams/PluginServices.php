<?php

/**
 * What Teme hands a plugin's constructor, by interface: the only way a
 * plugin is given anything, never the container (I-3353): PluginDoors
 * answers.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Seams;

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

interface PluginServices
{
    /** The contracts a plugin's constructor may ask for, in the first release. */
    public const array OFFERED = [SettingsReader::class, SecretReader::class, ContentWriter::class, MediaWriter::class, OutboundHttp::class, Jobs::class, InsertionsChanged::class, FediverseFollowers::class, FediverseSender::class, SiteInfo::class, PluginSettingsWriter::class, InlineScripts::class, ContentReader::class, PeopleReader::class, WriterProfiles::class, SiteAi::class, HookSender::class, Notices::class, HtmlToDocument::class, VerifiedDirectory::class, Submissions::class, CardsChanged::class, RedirectWriter::class, TermWriter::class, SecurityLines::class, ItemCardReader::class, GateRules::class, WebsiteSuggestions::class, QueueCounter::class, PublishedCounter::class, ItemBodyReader::class, ItemLinksReader::class, SitemapPartsReader::class, RequestMemo::class, SiteEmbeddings::class, SiteMeaning::class, PluginActions::class, SecurityReader::class, ConnectedAccounts::class, PluginSecretStore::class, OutboundDownloads::class, SiteAiRuns::class, OutboundTogether::class, OutboundDelete::class, ItemMediaReader::class, MediaReader::class, TermReader::class, LinkAddresses::class, AddressAnswers::class, ThemeRegions::class, ApprovalStates::class, EditorialStages::class, FiguresCache::class];

    /**
     * What this plugin's constructor may be given, by interface.
     *
     * @param  list<string>  $capabilities
     * @param  list<string>  $hosts
     * @param  int|null  $httpSeconds  outbound ceiling for a long job's run
     * @param  int|null  $answerBytes  outbound answer ceiling for a long job's run
     * @param  bool  $long  built for a long job's run
     *
     * @return array<class-string, object>
     */
    public function for(string $name, string $code, array $capabilities, array $hosts, ?int $httpSeconds = null, ?int $answerBytes = null, bool $long = false): array;
}
