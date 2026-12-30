<?php

/**
 * The admin's Home screen for one person: their panels, each one bounded
 * query on its own index, and the site's figures. A panel is asked only for
 * the types on which the viewer holds all its actions, read once per type
 * through HomeViewer (B-178), so the dashboard restates no policy rule
 * of its own; a panel no type grants is not sent. Empty rows panels stay out
 * of `panels` outside Customize (I-161); the person's arrangement is their
 * preferences (I-210), over a default that follows what they may do (issue
 * 1900). It reads only.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Dashboard\Queries;

use App\Domain\Dashboard\DashboardPanel;
use App\Domain\Dashboard\DashboardPanelData;
use App\Domain\Dashboard\DashboardPanelQuery;
use App\Domain\Dashboard\DashboardRegistry;
use App\Domain\Dashboard\HomeViewer;
use App\Domain\Dashboard\MainType;
use App\Domain\Figures\Queries\FiguresReport;
use App\Domain\Plugins\Area\HomePanelDeclaration;
use App\Domain\Plugins\Area\PluginHomePanels;
use App\Domain\Plugins\Pages\PluginPageEntries;
use App\Domain\Plugins\PluginAccess;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\Queries\PluginAreaScreen;
use App\Domain\Preferences\Queries\PreferencesFor;
use App\Domain\Seo\Queries\SearchEnginesNotice;
use App\Domain\Types\ContentType;
use App\Domain\Types\ContentTypeRegistry;
use App\Domain\Updates\Queries\UpdateNotice;
use App\Models\User;
use Throwable;

final readonly class Dashboard
{
    /** At most this many rows in any panel. */
    private const int ROWS = 5;

    /** Core's panels that Home had before issue 1900: what a Home arranged before it shows, until the person adds another. */
    private const array EARLIER = ['this_week', 'site_status', 'waiting_for_my_review', 'returned_to_me', 'my_items_in_review', 'my_drafts', 'scheduled', 'my_recent_edits', 'quick_draft'];

    public function __construct(
        private DashboardRegistry $registry,
        private ContentTypeRegistry $types,
        private SiteFigures $figures,
        private GettingStarted $gettingStarted,
        private SearchEnginesNotice $searchEngines,
        private PluginRegistry $plugins,
        private PluginHomePanels $homePanels,
        private PluginAreaScreen $areaScreen,
        private UpdateNotice $updateNotice,
        private FiguresReport $figuresReport,
        private PluginPageEntries $pageEntries,
    ) {}

    /**
     * The viewer's panels, in their order, without hidden ones; every panel
     * they may see in the catalogue; their layout, and whether it stands in
     * two columns or in the grid of a Home arranged before them; the site's
     * figures; and the main type, with whether they may create one or upload
     * media.
     *
     * @return array{
     *   panels: list<array{key: string, label: string, rows: list<array{id: string, title: string, subtitle: string, url: string, at: string}>, seeAll: string|null, failed: bool, blocks: list<array<string, mixed>>}>,
     *   catalogue: list<array{key: string, label: string, size: 'small'|'medium'|'large'|'full', kind: string, owner: string, ownerName: string|null}>,
     *   layout: array{order: list<string>, hidden: list<string>, sizes: array<string, 'small'|'medium'|'large'|'full'>, columns: bool},
     *   figures: list<array{key: string, label: string, dot: string, value: int, url: string|null}>,
     *   mainType: array{singular: string, segment: string, canCreate: bool},
     *   create: list<array{singular: string, segment: string}>,
     *   gettingStarted: array{steps: list<array{key: string, label: string, done: bool, url: string}>}|null,
     *   canQuickDraft: bool,
     *   canUpload: bool,
     *   searchEngines: array{message: string, detail: string, actionLabel: string, actionUrl: string}|null,
     *   updateNotice: array{version: string, security: bool, summary: string, url: string}|null
     * }
     */
    public function forUser(User $viewer): array
    {
        $home = HomeViewer::of($viewer, $this->types);
        $main = MainType::get();
        $canCreate = $home->may($main->key, 'create');
        $parts = $this->parts($viewer);
        $catalogue = $this->catalogue($home, $canCreate, array_keys($parts));
        $layout = $this->layout($home, $catalogue);
        $byKey = [];

        foreach ($this->registry->all() as $panel) {
            $byKey[$panel->key] = $panel;
        }

        $panels = [];

        foreach ($layout['order'] as $key) {
            if (in_array($key, $layout['hidden'], true)) {
                continue;
            }

            $entry = collect($catalogue)->firstWhere('key', $key);

            if ($entry !== null && $entry['kind'] === 'plugin') {
                $declared = $this->homePanels->find($key);

                if ($declared !== null) {
                    $panels[] = $this->pluginPanel($viewer, $declared);
                }

                continue;
            }

            if ($entry !== null && $entry['kind'] === 'part') {
                $panels[] = [
                    'key' => $key,
                    'label' => $entry['label'],
                    'rows' => [],
                    'seeAll' => null,
                    'failed' => false,
                    'blocks' => [],
                    'part' => $parts[$key],
                ];

                continue;
            }

            if ($entry !== null && $entry['kind'] === 'figures') {
                $panels[] = [
                    'key' => $key,
                    'label' => $entry['label'],
                    'rows' => [],
                    'seeAll' => null,
                    'failed' => false,
                    'blocks' => [],
                    'figures' => $this->readers($viewer, 7),
                ];

                continue;
            }

            if ($entry !== null && $byKey[$key]->data !== null) {
                $panels[] = $this->withData($home, $byKey[$key]);

                continue;
            }

            if ($entry === null || $entry['kind'] !== 'rows') {
                continue;
            }

            $panel = $byKey[$key];
            $types = $home->types(...$panel->actions);

            try {
                /** @var DashboardPanelQuery $query */
                $query = app($panel->query);
                $rows = $query->rows($viewer, $types, self::ROWS);
            } catch (Throwable $e) {
                report($e);
                $panels[] = [
                    'key' => $panel->key,
                    'label' => $panel->label,
                    'rows' => [],
                    'seeAll' => $this->seeAll($panel, $main, $viewer),
                    'failed' => true,
                    'blocks' => [],
                ];

                continue;
            }

            // Coming up says when nothing is, on the Home that has it by default.
            if ($rows !== [] || ($layout['columns'] && $key === 'scheduled')) {
                $panels[] = [
                    'key' => $panel->key,
                    'label' => $panel->label,
                    'rows' => $rows,
                    'seeAll' => $this->seeAll($panel, $main, $viewer),
                    'failed' => false,
                    'blocks' => [],
                ];
            }
        }

        return [
            'panels' => $panels,
            'catalogue' => $catalogue,
            'layout' => $layout,
            'figures' => $this->figures->forUser($viewer),
            'mainType' => [
                'singular' => $main->singular,
                'segment' => $main->segment,
                'canCreate' => $canCreate,
            ],
            'create' => $this->createActions($home),
            'gettingStarted' => $this->gettingStarted->forUser($viewer),
            'canQuickDraft' => $canCreate,
            'canUpload' => $viewer->can('media.upload'),
            'searchEngines' => $this->searchEngines->forUser($viewer),
            'updateNotice' => $this->updateNotice->forUser($viewer),
        ];
    }

    /**
     * The parts plugins draw themselves on Home that this person may see, by panel key (issue 1362).
     *
     * @return array<string, array<string, string|null>>
     */
    private function parts(User $viewer): array
    {
        $parts = [];

        foreach ($this->pageEntries->spots('home', $viewer) as $part) {
            $parts[PluginPageEntries::homeKey($part['code'], $part['id'])] = $part;
        }

        return $parts;
    }

    /**
     * The Readers panel's figures over 7 or 28 days, and the buttons the viewer may use when there is no source or it is failing: only a person who manages plugins gets them (issue 609).
     *
     * @param  7|28  $span
     *
     * @return array<string, mixed>
     */
    public function readers(User $viewer, int $span): array
    {
        $manages = $viewer->can(PluginAccess::MANAGE);
        $figures = $this->figuresReport->over($span);

        return [
            ...$figures,
            'postsUrl' => route('content.index', ['type' => MainType::get()->segment, 'sort' => 'views']),
            'actions' => $manages ? [
                'plugins' => route('plugins.index', [], false),
                'choices' => route('plugins.slots', [], false),
                'retry' => $figures['state'] === 'failing' ? route('plugins.slots.figures-sync', [], false) : null,
            ] : null,
        ];
    }

    /**
     * One of core's panels that draws more than rows. One that can't be read says so, and the rest of Home stands.
     *
     * @return array<string, mixed>
     */
    private function withData(HomeViewer $home, DashboardPanel $panel): array
    {
        try {
            /** @var DashboardPanelData $source */
            $source = app((string) $panel->data);
            $data = $source->data($home);
        } catch (Throwable $e) {
            report($e);
            $data = null;
        }

        return ['key' => $panel->key, 'label' => $panel->label, 'rows' => [], 'seeAll' => null, 'failed' => $data === null, 'blocks' => [], 'data' => $data];
    }

    /**
     * The create actions the viewer may use from Home's header, for the
     * first two types the admin lists, which are core's own, registered first.
     *
     * @return list<array{singular: string, segment: string}>
     */
    private function createActions(HomeViewer $home): array
    {
        $create = [];

        $first = array_slice(array_values(array_filter($home->listed, fn (ContentType $type): bool => ! $type->stored)), 0, 2);

        foreach ($first as $type) {
            if (! $home->may($type->key, 'create')) {
                continue;
            }

            $create[] = [
                'singular' => $type->singular,
                'segment' => $type->segment,
            ];
        }

        return $create;
    }

    /**
     * Every panel the viewer may see, empty or not, in registry order.
     *
     * @param  list<string>  $parts  the parts plugins draw themselves that this person may see
     *
     * @return list<array{key: string, label: string, size: 'small'|'medium'|'large'|'full', kind: string, owner: string, ownerName: string|null}>
     */
    private function catalogue(HomeViewer $home, bool $canQuickDraft, array $parts): array
    {
        $catalogue = [];

        foreach ($this->registry->all() as $panel) {
            if ($panel->kind === 'quick-draft') {
                if (! $canQuickDraft) {
                    continue;
                }
            } elseif ($panel->data !== null) {
                /** @var DashboardPanelData $source */
                $source = app($panel->data);

                if (! $source->isFor($home)) {
                    continue;
                }
            } elseif ($panel->kind === 'figures') {
                // Everyone who opens Home may have the readers' figures; what they may do about a missing source differs (readers()).
            } elseif ($panel->kind === 'part') {
                if (! in_array($panel->key, $parts, true)) {
                    continue;
                }
            } elseif ($panel->kind === 'plugin') {
                // A plugin's panel is for the people who may open its area.
                $declared = $this->homePanels->find($panel->key);

                if ($declared === null || ! $home->user->can($declared->plugin->ability())) {
                    continue;
                }
            } elseif ($home->types(...$panel->actions) === []) {
                continue;
            }

            $catalogue[] = [
                'key' => $panel->key,
                'label' => $panel->label,
                'size' => $panel->size,
                'kind' => $panel->kind,
                'owner' => $panel->owner,
                'ownerName' => $this->ownerName($panel->owner),
            ];
        }

        return $catalogue;
    }

    /**
     * The panels Home shows this person until they arrange it, in order: the
     * whole site's for whoever works on everyone's, and their own work for
     * whoever writes. The rest of core's wait in Add a panel.
     *
     * @param  list<string>  $keys  the catalogue's
     *
     * @return list<string>
     */
    private function defaults(HomeViewer $home, array $keys): array
    {
        $panels = $home->everyones()
            ? ['needs_you', 'this_week', 'latest_posts', 'recent_work', 'publishing', 'scheduled', 'new_comments', ...($home->user->can('settings.general.manage') ? ['site_status'] : []), 'quick_draft']
            : ['needs_you', 'recent_work', 'latest_posts', 'quick_draft', 'scheduled'];

        return array_values(array_intersect($panels, $keys));
    }

    /**
     * The person's arrangement, cleaned against the catalogue. One made
     * before issue 1900 keeps its grid and its panels until they reset it.
     *
     * @param  list<array{key: string, label: string, size: 'small'|'medium'|'large'|'full', kind: string, owner: string, ownerName: string|null}>  $catalogue
     *
     * @return array{order: list<string>, hidden: list<string>, sizes: array<string, 'small'|'medium'|'large'|'full'>, columns: bool}
     */
    private function layout(HomeViewer $home, array $catalogue): array
    {
        $keys = array_column($catalogue, 'key');
        $declared = [];
        $core = [];

        foreach ($catalogue as $entry) {
            $declared[$entry['key']] = $entry['size'];

            if ($entry['owner'] === 'core') {
                $core[] = $entry['key'];
            }
        }

        $preferences = PreferencesFor::user($home->user);
        /** @var list<string> $storedOrder */
        $storedOrder = $preferences['dashboard.order'];
        /** @var list<string> $storedHidden */
        $storedHidden = $preferences['dashboard.hidden'];
        /** @var list<string> $storedSizes */
        $storedSizes = $preferences['dashboard.sizes'];

        $columns = $preferences['dashboard.columns'] === true || [...$storedOrder, ...$storedHidden, ...$storedSizes] === [];
        $defaults = $this->defaults($home, $keys);
        $shown = $columns ? $defaults : self::EARLIER;

        $order = array_values(array_filter($storedOrder, fn (string $key): bool => in_array($key, $keys, true)));
        $hidden = array_values(array_filter($storedHidden, fn (string $key): bool => in_array($key, $keys, true)));

        // What the person never placed comes last: a plugin's panel shows, and core's only when it is one of those Home starts with.
        foreach ($columns ? [...$defaults, ...array_diff($keys, $defaults)] : $keys as $key) {
            if (in_array($key, $order, true)) {
                continue;
            }

            $order[] = $key;

            if (in_array($key, $core, true) && ! in_array($key, $shown, true) && ! in_array($key, $hidden, true)) {
                $hidden[] = $key;
            }
        }

        $sizes = $declared;
        $sized = [];

        foreach ($storedSizes as $entry) {
            if (! str_contains($entry, ':')) {
                continue;
            }

            [$key, $size] = explode(':', $entry, 2);

            if (isset($sized[$key]) || ! array_key_exists($key, $sizes) || ! in_array($size, DashboardPanel::SIZES, true)) {
                continue;
            }

            $sized[$key] = true;
            $sizes[$key] = $size;
        }

        return [
            'order' => $order,
            'hidden' => $hidden,
            'sizes' => $sizes,
            'columns' => $columns,
        ];
    }

    /**
     * A plugin's panel: each of its blocks read for the viewer under the
     * area's budgets. A block that couldn't be read says so, and the panel is
     * failed when every block that reads data couldn't be shown.
     *
     * @return array{key: string, label: string, rows: list<never>, seeAll: null, failed: bool, blocks: list<array<string, mixed>>}
     */
    private function pluginPanel(User $viewer, HomePanelDeclaration $declared): array
    {
        $blocks = [];

        foreach ($declared->blocks as $blockId) {
            $block = $declared->plugin->area->block($declared->page, $blockId);

            if ($block === null || (($block['type'] ?? null) === 'notice' && ! $this->areaScreen->noticeShows($declared->plugin, $block))) {
                continue;
            }

            try {
                $blocks[] = $this->areaScreen->homeBlock($declared->plugin, $declared->page, $block, (string) $viewer->getAuthIdentifier());
            } catch (Throwable $e) {
                report($e);
                $blocks[] = ['id' => $blockId, 'type' => (string) ($block['type'] ?? ''), 'data' => null, 'failed' => true];
            }
        }

        $reading = array_filter($blocks, fn (array $block): bool => in_array($block['type'] ?? null, ['figures', 'chart', 'table'], true));
        $failed = $reading !== [] && array_all($reading, fn (array $block): bool => self::blockFailed($block));

        return [
            'key' => $declared->key,
            'label' => $declared->title,
            'rows' => [],
            'seeAll' => null,
            'failed' => $failed,
            'blocks' => $blocks,
        ];
    }

    /**
     * Whether a block's data couldn't be shown: the block failed to read, or
     * its data carries the line saying why.
     *
     * @param  array<string, mixed>  $block
     */
    private static function blockFailed(array $block): bool
    {
        $data = $block['data'] ?? null;

        return ($block['failed'] ?? false) === true || (is_array($data) && is_string($data['failed'] ?? null));
    }

    /**
     * The plugin's label for a non-core owner, as plugin areas name a plugin
     * on its pages; null for core.
     */
    private function ownerName(string $owner): ?string
    {
        if ($owner === 'core') {
            return null;
        }

        $plugin = $this->plugins->find($owner);

        return $plugin?->manifest?->label() ?? $owner;
    }

    /**
     * The main type's list that answers the panel in full, built each time
     * from what the panel registered.
     */
    private function seeAll(DashboardPanel $panel, ContentType $main, User $viewer): ?string
    {
        if ($panel->seeAllTab === null) {
            return null;
        }

        return route('content.index', [
            'type' => $main->segment,
            'tab' => $panel->seeAllTab,
            ...$panel->seeAllQuery,
            ...($panel->seeAllMine ? ['author' => $viewer->getAuthIdentifier()] : []),
        ]);
    }
}
