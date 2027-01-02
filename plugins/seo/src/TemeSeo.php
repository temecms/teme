<?php

/**
 * Teme SEO, the free first-party SEO plugin: it keeps an index of the
 * site's items and the links between them as content changes, and hands
 * Teme its editor panels, list columns, jobs and its own pages.
 *
 * @package teme/seo
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Seo;

use Teme\Contracts\Admin\HasPluginArea;
use Teme\Contracts\Admin\PluginArea;
use Teme\Contracts\Ai\SiteAi;
use Teme\Contracts\Content\ContentDeleted;
use Teme\Contracts\Content\ContentPublished;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ContentRestored;
use Teme\Contracts\Content\ContentSaved;
use Teme\Contracts\Content\ContentTrashed;
use Teme\Contracts\Content\ContentUnpublished;
use Teme\Contracts\Content\ContentWriter;
use Teme\Contracts\Editor\CheckedItem;
use Teme\Contracts\Editor\EditorPanel;
use Teme\Contracts\Editor\HasEditorChecks;
use Teme\Contracts\Editor\HasEditorPanels;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Http\OutboundHttp;
use Teme\Contracts\Jobs\JobHandler;
use Teme\Contracts\Jobs\PluginHasJobs;
use Teme\Contracts\Lists\HasListColumns;
use Teme\Contracts\Lists\ListColumn;
use Teme\Contracts\Plugins\ActionAnswer;
use Teme\Contracts\Plugins\ActionRequest;
use Teme\Contracts\Plugins\HandlesActions;
use Teme\Contracts\Plugins\Plugin;
use Teme\Contracts\Settings\OffersSettingChoices;
use Teme\Contracts\Settings\SecretReader;
use Teme\Contracts\Settings\SettingChoice;
use Teme\Contracts\Settings\SettingsReader;
use Teme\Contracts\Sitemaps\ChoosesSitemapParts;
use Teme\Contracts\Sitemaps\SitemapChoice;
use Teme\Contracts\Sitemaps\SitemapPart;
use Teme\Contracts\Sitemaps\SitemapParts;
use Teme\Contracts\Sitemaps\SitemapPartsReader;
use Teme\Contracts\Tools\HasTools;
use Teme\Contracts\Tools\ToolHandler;
use Teme\Seo\Actions\SetKeyword;
use Teme\Seo\Ai\AskAiForLinks;
use Teme\Seo\Ai\RewriteForKeyphrase;
use Teme\Seo\Area\SeoArea;
use Teme\Seo\Columns\KeywordColumn;
use Teme\Seo\Columns\LinksColumn;
use Teme\Seo\Jobs\IndexSite;
use Teme\Seo\Jobs\MarkCornerstone;
use Teme\Seo\Jobs\SuggestLinks;
use Teme\Seo\Keywords\KeywordChecks;
use Teme\Seo\Links\LinkSuggester;
use Teme\Seo\Panels\KeyphrasePanel;
use Teme\Seo\Panels\LinksPanel;
use Teme\Seo\SearchConsole\FetchSearchConsole;
use Teme\Seo\SearchConsole\SearchConsoleClient;
use Teme\Seo\Storage\Indexer;
use Teme\Seo\Storage\ItemIndex;
use Teme\Seo\Storage\SearchFigures;
use Teme\Seo\Storage\SuggestionStore;
use Teme\Seo\Tools\ReadChecks;
use Teme\Seo\Tools\SetTargetKeyword;

final class TemeSeo implements ChoosesSitemapParts, HandlesActions, HasEditorChecks, HasEditorPanels, HasListColumns, HasPluginArea, HasTools, OffersSettingChoices, Plugin, PluginHasJobs
{
    /** The plugin's settings group. */
    public const string SETTINGS = 'plugin.seo';

    private readonly ItemIndex $index;

    private readonly SuggestionStore $suggestions;

    private readonly Indexer $indexer;

    public function __construct(
        private readonly ContentReader $reader,
        private readonly ContentWriter $writer,
        private readonly OutboundHttp $http,
        private readonly SiteAi $ai,
        private readonly SettingsReader $settings,
        private readonly SecretReader $secrets,
        private readonly SitemapPartsReader $sitemapParts,
    ) {
        $this->index = new ItemIndex;
        $this->suggestions = new SuggestionStore;
        $this->indexer = new Indexer($reader, $this->index, $settings);
    }

    /**
     * Keeps the index in step with the site: each change to an item is read
     * as the person who made it, after it is saved.
     */
    public function register(Hooks $hooks): void
    {
        $hooks->on(ContentSaved::class, fn (ContentSaved $saved) => $this->indexer->heard($saved->item, $saved->actorId));
        $hooks->on(ContentPublished::class, fn (ContentPublished $published) => $this->indexer->heard($published->item, $published->actorId));
        $hooks->on(ContentRestored::class, fn (ContentRestored $restored) => $this->indexer->heard($restored->item, $restored->actorId));
        $hooks->on(ContentUnpublished::class, fn (ContentUnpublished $unpublished) => $this->indexer->heard($unpublished->item, $unpublished->actorId));
        $hooks->on(ContentTrashed::class, fn (ContentTrashed $trashed) => $this->indexer->heard($trashed->item, null, trashed: true));
        $hooks->on(ContentDeleted::class, function (ContentDeleted $deleted): void {
            $this->index->forget($deleted->id);
            $this->suggestions->forget($deleted->id);
        });
    }

    /**
     * Returns the Internal links and Rewrite for a keyword panels.
     *
     * @return array<string, EditorPanel>
     */
    public function editorPanels(): array
    {
        return [
            LinksPanel::ID => new LinksPanel($this->index, $this->suggestions),
            KeyphrasePanel::ID => new KeyphrasePanel($this->suggestions, $this->index),
        ];
    }

    /**
     * Returns the Keyword, Links in and Links out columns.
     *
     * @return array<string, ListColumn>
     */
    public function listColumns(): array
    {
        return [
            'keyword' => new KeywordColumn($this->index),
            'links-in' => new LinksColumn($this->index, incoming: true),
            'links-out' => new LinksColumn($this->index, incoming: false),
        ];
    }

    /**
     * Returns where the item uses its target keyword, for the editor's checks.
     */
    public function checkItem(CheckedItem $item): array
    {
        return (new KeywordChecks($this->index))->check($item);
    }

    /**
     * Does what another plugin asks: set an item's target keyword.
     */
    public function handle(ActionRequest $request): ActionAnswer
    {
        return $request->action === SetKeyword::NAME
            ? (new SetKeyword($this->reader, $this->writer))->handle($request)
            : ActionAnswer::refused(__('Teme SEO doesn’t offer that.'));
    }

    /**
     * Returns what a connected app may ask for: an item's checks, and its target keyword set.
     *
     * @return array<string, ToolHandler>
     */
    public function tools(): array
    {
        return [
            ReadChecks::NAME => new ReadChecks($this->reader, new KeywordChecks($this->index)),
            SetTargetKeyword::NAME => new SetTargetKeyword($this->reader, $this->writer),
        ];
    }

    /**
     * Returns the data behind Teme SEO's own pages.
     */
    public function pluginArea(): PluginArea
    {
        return new SeoArea($this->index, new SearchFigures, $this->reader, $this->writer);
    }

    /**
     * Returns a handler for each declared job.
     *
     * @return array<string, JobHandler>
     */
    public function jobs(): array
    {
        $suggester = new LinkSuggester;

        return [
            'index-site' => new IndexSite($this->reader, $this->indexer, $this->index, $this->settings),
            'suggest-links' => new SuggestLinks($this->indexer, $this->index, $this->suggestions, $suggester),
            'cornerstone' => new MarkCornerstone($this->indexer, $this->index),
            'ai-links' => new AskAiForLinks($this->ai, $this->indexer, $this->index, $this->suggestions, $suggester),
            'ai-rewrite' => new RewriteForKeyphrase($this->ai, $this->indexer, $this->suggestions),
            'search-console' => new FetchSearchConsole($this->settings, $this->secrets, new SearchConsoleClient($this->http), new SearchFigures),
        ];
    }

    /**
     * The Sitemap section's choice: the sitemap off when its main switch
     * is, and otherwise every part core offers but those switched off.
     */
    public function sitemapParts(SitemapParts $offered): SitemapChoice
    {
        if (! $this->settings->bool(self::SETTINGS, 'sitemap')) {
            return SitemapChoice::off();
        }

        return SitemapChoice::leaveOut(...array_values(array_intersect($this->settings->stringList(self::SETTINGS, 'sitemap_parts'), $offered->names())));
    }

    /**
     * The Sitemap section's switches: one a part core lists now, then each
     * part Search and social hides, switched off and greyed with the reason.
     *
     * @return list<SettingChoice>
     */
    public function settingChoices(string $key): array
    {
        if ($key !== 'sitemap_parts') {
            return [];
        }

        return [
            ...array_map(fn (SitemapPart $part): SettingChoice => new SettingChoice($part->name(), $part->label), $this->sitemapParts->listed()->parts),
            ...array_map(fn (SitemapPart $part): SettingChoice => new SettingChoice($part->name(), $part->label, unavailable: __('Hidden from search in Settings › Search and social')), $this->sitemapParts->hidden()->parts),
        ];
    }
}
