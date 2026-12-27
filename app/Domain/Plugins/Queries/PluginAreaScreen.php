<?php

/**
 * One page of a plugin's area as its screen needs it
 * (docs/plans/plugin-sockets-2.md, A6, A9): the plugin, the area's pages,
 * and each block's declaration, its words through AreaWords. Each block's
 * data is read on its own, under AreaReads' budgets, so the screen can
 * defer it and one slow block never holds the page.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Queries;

use App\Domain\Extensions\PackagePictures;
use App\Domain\Plugins\Area\AreaContexts;
use App\Domain\Plugins\Area\AreaPeriods;
use App\Domain\Plugins\Area\AreaPlugin;
use App\Domain\Plugins\Area\AreaReads;
use App\Domain\Plugins\Area\AreaValidator;
use App\Domain\Plugins\Area\AreaWords;
use App\Domain\Plugins\Area\PluginAreas;
use App\Domain\Plugins\Area\VisibleWhen;
use App\Domain\Plugins\Lists\PluginActions;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Preferences\Queries\PreferencesFor;
use App\Models\User;
use Closure;
use InvalidArgumentException;
use Teme\Contracts\Admin\AreaPeriod;
use Teme\Contracts\Admin\TableQuery;
use Teme\Contracts\Settings\SettingsReader;

/**
 * @phpstan-type TableAsk array{page?: mixed, search?: mixed, filters?: mixed, sort?: mixed, direction?: mixed}
 */
final readonly class PluginAreaScreen
{
    /** The person's Compare switch, a preference of their own (issue 891). @since 1.15.0 */
    public const string COMPARE = 'plugins.statistics.compare';

    public function __construct(
        private PluginAreas $areas,
        private AreaReads $reads,
        private PluginActions $actions,
        private PluginRegistry $registry,
        private SettingsReader $settings,
    ) {}

    /**
     * The plugin with this code and an area, when this person may open it;
     * null otherwise.
     */
    public function plugin(string $code, User $user): ?AreaPlugin
    {
        $plugin = $this->areas->find($code);

        return $plugin !== null && $user->can($plugin->ability()) ? $plugin : null;
    }

    /**
     * The page's frame: the plugin's code and name, the area's label and
     * description, its pages (the current marked), and the page's blocks as
     * declared, each with what it draws before its data arrives. Null for a
     * page the area doesn't declare. The plugin's other tabs, such as its
     * settings, are PluginHomes'.
     *
     * @return array{plugin: array{code: string, name: string, icon: string|null}, area: array{label: string, description: string, navigation: string}, tabs: list<array{id: string, label: string, group: string|null, current: bool}>, current: array{id: string, label: string}, blocks: list<array<string, mixed>>}|null
     */
    public function frame(AreaPlugin $plugin, ?string $page): ?array
    {
        $words = fn (string $english): string => AreaWords::text($plugin->code, $english);

        $current = $plugin->area->page($page);

        if ($current === null) {
            return null;
        }

        $blocks = [];

        foreach ($current['blocks'] as $block) {
            if (($block['type'] ?? null) === 'notice' && ! $this->noticeShows($plugin, $block)) {
                continue;
            }

            $blocks[] = $this->blockFrame($plugin, $block, $words);
        }

        $tabs = array_map(
            fn (array $one): array => ['id' => $one['id'], 'label' => $words($one['label']), 'group' => $one['group'] === null ? null : $words($one['group']), 'current' => $one['id'] === $current['id']],
            $plugin->area->pages,
        );

        return [
            'plugin' => ['code' => $plugin->code, 'name' => $plugin->label, 'icon' => $this->iconUrl($plugin)],
            'area' => ['label' => $words($plugin->area->label), 'description' => $words($plugin->area->description), 'navigation' => $plugin->area->navigation],
            'tabs' => $tabs,
            'current' => ['id' => $current['id'], 'label' => $words($current['label'])],
            'blocks' => $blocks,
        ];
    }

    /**
     * Whether a notice's `visibleWhen` holds for the plugin's settings now; one with none always shows.
     * While the plugin isn't running, as when an update waits for a yes, its settings can't be read and it doesn't show (issue 1859).
     *
     * @param  array<string, mixed>  $block
     *
     * @since 2.1.0
     */
    public function noticeShows(AreaPlugin $plugin, array $block): bool
    {
        $when = is_array($block['visibleWhen'] ?? null) ? $block['visibleWhen'] : [];

        return $when === [] || ($this->areas->hasSettingsTab($plugin->code) && VisibleWhen::shows($when, $this->settings->group('plugin.'.$plugin->code)));
    }

    /**
     * The address of the plugin's own icon for the area header, or null when
     * the package declares none or the file is missing.
     */
    public function iconUrl(AreaPlugin $plugin): ?string
    {
        $found = $this->registry->find($plugin->name);
        $manifest = $found?->manifest;

        if ($found === null || $manifest === null || PackagePictures::find($found->path, $manifest->icon()) === null) {
            return null;
        }

        return route('plugins.area.icon', ['code' => $plugin->code, 'v' => $manifest->version()]);
    }

    /**
     * A block's data, read from the plugin under the budgets: a figures
     * block's items, a chart's labels and series, a table's rows; null for
     * a block that needs none. Pass a period id for figures and charts.
     *
     * @param  TableAsk  $ask  what the table's search, filters, sort and page ask
     *
     * @return array<string, mixed>|null
     */
    public function data(AreaPlugin $plugin, string $page, string $block, string $personId, array $ask = [], ?string $periodId = null, ?string $from = null, ?string $to = null, ?bool $compares = null): ?array
    {
        $declared = $plugin->area->block($page, $block);
        $needsPeriod = self::followsPeriod($declared ?? [])
            || (($declared['type'] ?? null) === 'table' && $this->pageHasStatistics($plugin, $page));
        $period = $needsPeriod ? $this->resolve($plugin, $personId, $periodId, $from, $to, $compares) : null;
        $context = AreaContexts::for($plugin->code, $personId, $period);

        return match ($declared['type'] ?? null) {
            'figures' => $this->reads->figures($plugin, $page, $declared, $context),
            'chart' => $this->reads->chart($plugin, $page, $declared, $context),
            'table' => $this->reads->rows($plugin, $declared, $this->query($declared, $ask, $period), $context),
            default => null,
        };
    }

    /**
     * The statistics period the page draws: its id, the menu's groups (and
     * the flat options), range line parts, the comparison phrase (null when
     * the person compares nothing), whether they compare, the chart's unit,
     * and a custom range's dates. Null when the page has no figures or charts.
     *
     * @return array{id: string, options: list<array{id: string, label: string}>, groups: list<array{id: string, label: string, options: list<array{id: string, label: string, key: string|null}>}>, label: string, range: string, compare: string|null, compares: bool, unit: string, from: string|null, to: string|null, timezone: string, lower: string, before: string}|null
     */
    public function period(AreaPlugin $plugin, string $page, string $personId, ?string $periodId = null, ?string $from = null, ?string $to = null, ?bool $compares = null): ?array
    {
        $current = $plugin->area->page($page);

        if ($current === null) {
            return null;
        }

        if (! $this->pageHasStatistics($plugin, $page)) {
            return null;
        }

        return $this->periodProps($plugin, $personId, $periodId, $from, $to, $compares);
    }

    /**
     * The period's props for any screen that draws the period menu: a page
     * of the area, or a record's Statistics tab.
     *
     * @return array{id: string, options: list<array{id: string, label: string}>, groups: list<array{id: string, label: string, options: list<array{id: string, label: string, key: string|null}>}>, label: string, range: string, compare: string|null, compares: bool, unit: string, from: string|null, to: string|null, timezone: string, lower: string, before: string}
     *
     * @since 1.15.0
     */
    public function periodProps(AreaPlugin $plugin, string $personId, ?string $periodId = null, ?string $from = null, ?string $to = null, ?bool $compares = null): array
    {
        $context = AreaContexts::for($plugin->code, $personId);
        $earliest = $this->reads->earliest($plugin, $context);
        $period = $this->build($context->timezone, $periodId, $from, $to, $compares ?? $this->compares($personId), $earliest);
        $groups = AreaPeriods::groups($earliest !== null);
        $label = '';

        foreach ($groups as $group) {
            foreach ($group['options'] as $option) {
                if ($option['id'] === $period->id) {
                    $label = $period->id === AreaPeriod::CUSTOM ? __('Custom range') : $option['label'];
                }
            }
        }

        return [
            'id' => $period->id,
            'options' => AreaPeriods::options(),
            'groups' => $groups,
            'label' => $label,
            'range' => __(':start to :end, in the :zone time zone.', [
                'start' => AreaPeriods::shown($period->start, $context->timezone, $context->locale),
                'end' => AreaPeriods::shown($period->end, $context->timezone, $context->locale),
                'zone' => $context->timezone,
            ]),
            'compare' => $period->compares ? __('Compared with :start to :end.', [
                'start' => AreaPeriods::shown($period->compareStart, $context->timezone, $context->locale),
                'end' => AreaPeriods::shown($period->compareEnd, $context->timezone, $context->locale),
            ]) : null,
            'compares' => $this->compares($personId, $compares),
            'unit' => AreaPeriods::unit($period),
            'from' => $period->id === AreaPeriod::CUSTOM ? $period->start : null,
            'to' => $period->id === AreaPeriod::CUSTOM ? $period->end : null,
            'timezone' => $context->timezone,
            'lower' => AreaPeriods::lower($period->id),
            'before' => AreaPeriods::before($period->id),
        ];
    }

    /**
     * The period this person's blocks read: the asked id, All time from the
     * plugin's first day, a custom range from its dates, and their Compare
     * switch. A custom range that is refused, or All time the plugin can't
     * date, reads as the last 30 days.
     *
     * @since 1.15.0
     */
    public function resolve(AreaPlugin $plugin, string $personId, ?string $periodId, ?string $from = null, ?string $to = null, ?bool $compares = null): AreaPeriod
    {
        $context = AreaContexts::for($plugin->code, $personId);
        $earliest = AreaPeriods::id($periodId) === AreaPeriod::ALL_TIME ? $this->reads->earliest($plugin, $context) : null;

        return $this->build($context->timezone, $periodId, $from, $to, $compares ?? $this->compares($personId), $earliest);
    }

    /**
     * Whether this person compares with the period before: the Compare
     * switch they last set, on unless they turned it off. A given answer wins.
     *
     * @since 1.15.0
     */
    public function compares(string $personId, ?bool $given = null): bool
    {
        if ($given !== null) {
            return $given;
        }

        $user = User::query()->find($personId);

        return $user === null || (PreferencesFor::user($user)[self::COMPARE] ?? true) !== false;
    }

    private function build(string $timezone, ?string $periodId, ?string $from, ?string $to, bool $compares, ?string $earliest): AreaPeriod
    {
        $id = AreaPeriods::id($periodId);

        if ($id === AreaPeriod::ALL_TIME) {
            return AreaPeriods::of($id, $timezone, null, $compares, $earliest);
        }

        try {
            return AreaPeriods::of($id, $timezone, null, $compares, $from, $to);
        } catch (InvalidArgumentException) {
            return AreaPeriods::of(AreaPeriod::LAST_30_DAYS, $timezone, null, $compares);
        }
    }

    /**
     * A record's Statistics tab (issue 892): each block the record declares
     * under `statistics`, framed as a page's block is, in order. Null for a
     * record kind without statistics.
     *
     * @return list<array<string, mixed>>|null
     *
     * @since 1.15.0
     */
    public function recordFrame(AreaPlugin $plugin, string $record): ?array
    {
        $declared = $plugin->area->record($record);

        if ($declared === null || $declared['statistics'] === []) {
            return null;
        }

        $words = fn (string $english): string => AreaWords::text($plugin->code, $english);

        return array_map(fn (array $block): array => $this->blockFrame($plugin, $block, $words), $declared['statistics']);
    }

    /**
     * One block of a record's Statistics tab, read for that record alone in
     * the person's period, under the same guard and budgets as a page's
     * blocks; null for a block the record doesn't declare.
     *
     * @return array<string, mixed>|null
     *
     * @since 1.15.0
     */
    public function recordData(AreaPlugin $plugin, string $record, string $id, string $block, string $personId, ?string $periodId = null, ?string $from = null, ?string $to = null, ?bool $compares = null): ?array
    {
        $declared = $plugin->area->recordBlock($record, $block);

        if ($declared === null) {
            return null;
        }

        $period = self::followsPeriod($declared) ? $this->resolve($plugin, $personId, $periodId, $from, $to, $compares) : null;
        $context = AreaContexts::for($plugin->code, $personId, $period);

        return match ($declared['type'] ?? null) {
            'figures' => $this->reads->recordFigures($plugin, $record, $id, $declared, $context),
            'chart' => $this->reads->recordChart($plugin, $record, $id, $declared, $context),
            default => null,
        };
    }

    /**
     * A record's header props, or null.
     *
     * @return array{status: string|null, tone: string, meta: list<string>}|null
     */
    public function header(AreaPlugin $plugin, string $record, string $id, string $personId): ?array
    {
        return $this->reads->header($plugin, $record, $id, AreaContexts::for($plugin->code, $personId));
    }

    /**
     * The plugin's own actions as buttons on one record's page: those its
     * kind names, without the ones the record says it can't do now, each
     * with the choices it gives. A plugin that doesn't read one row by id
     * (HasRowById) gets every one, and the press is checked as a row's is.
     *
     * @return list<array{id: string, label: string, confirm: array{title: string, text: string|null, button: string, cancel: string}|null, queued: string, icon: string|null, choices: list<array{value: string, label: string}>|null}>
     *
     * @since 4.11.0
     */
    public function recordActions(AreaPlugin $plugin, string $record, string $id, string $personId): array
    {
        $named = $plugin->area->record($record)['actions'] ?? [];

        if ($named === []) {
            return [];
        }

        $offers = $this->reads->rowById($plugin, $record, $id, AreaContexts::for($plugin->code, $personId));
        $unavailable = is_array($offers) ? $offers['unavailable'] : [];
        $choices = is_array($offers) ? $offers['choices'] : [];

        return array_map(
            fn (array $action): array => [...$action, 'choices' => $choices[$action['id']] ?? null],
            $this->ownActions($plugin, array_values(array_diff($named, $unavailable))),
        );
    }

    /**
     * The plugin's declared actions marked for rows among these ids, as a
     * button or a menu line draws them.
     *
     * @param  list<string>  $ids
     *
     * @return list<array{id: string, label: string, confirm: array{title: string, text: string|null, button: string, cancel: string}|null, queued: string, icon: string|null}>
     */
    private function ownActions(AreaPlugin $plugin, array $ids): array
    {
        $own = [];

        foreach ($ids as $id) {
            $action = $this->actions->find($plugin->code, $id);

            if ($action !== null && $action['row'] === true) {
                $own[] = [
                    'id' => $action['id'],
                    'label' => $action['label'],
                    'confirm' => $action['confirm'],
                    'queued' => $action['queued'],
                    'icon' => $action['icon'],
                ];
            }
        }

        return $own;
    }

    /**
     * Tab counts by page id, or null when the plugin has none.
     *
     * @return array<string, int>|null
     */
    public function counts(AreaPlugin $plugin, string $personId): ?array
    {
        return $this->reads->counts($plugin, AreaContexts::for($plugin->code, $personId));
    }

    /**
     * One block of a Home panel: its frame as the area draws it, and its data
     * read under the budgets. A table on Home shows its first five rows,
     * read only (docs/guides/developers/plugins/home-panels.md).
     *
     * @param  array<string, mixed>  $declared  the block as the area declares it
     *
     * @return array<string, mixed>
     */
    public function homeBlock(AreaPlugin $plugin, string $page, array $declared, string $personId): array
    {
        $words = fn (string $english): string => AreaWords::text($plugin->code, $english);
        $frame = $this->blockFrame($plugin, $declared, $words);
        $id = is_string($declared['id'] ?? null) ? $declared['id'] : '';
        $base = AreaContexts::for($plugin->code, $personId);
        $period = self::followsPeriod($declared)
            ? AreaPeriods::of(AreaPeriod::LAST_30_DAYS, $base->timezone, null, $this->compares($personId))
            : null;
        $context = AreaContexts::for($plugin->code, $personId, $period);

        $data = match ($frame['type']) {
            'figures' => $this->reads->figures($plugin, $page, $declared, $context),
            'chart' => $this->reads->chart($plugin, $page, $declared, $context),
            'table' => $this->reads->rows($plugin, $declared, $this->query(['perPage' => 5], []), $context),
            default => null,
        };

        return [...$frame, 'id' => $id, 'data' => $data];
    }

    /**
     * Whether a page draws figures or a chart, and so offers the statistics period select; its tables
     * follow that period, and a page without the select hands its tables none.
     */
    private function pageHasStatistics(AreaPlugin $plugin, string $page): bool
    {
        foreach ($plugin->area->page($page)['blocks'] ?? [] as $block) {
            if (self::followsPeriod($block)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a block is read for a period: a chart, and figures unless the
     * plugin says they tell of now, with `"period": false` (issue 1156).
     *
     * @param  array<array-key, mixed>  $block
     */
    public static function followsPeriod(array $block): bool
    {
        return match ($block['type'] ?? null) {
            'chart' => true,
            'figures' => ($block['period'] ?? true) !== false,
            default => false,
        };
    }

    /**
     * What the address asks of the page's own tables, and nothing else it
     * carries: text values, under the keys a table reads and the filters it
     * declares. The page gets it back to build its links.
     *
     * @param  list<array<string, mixed>>  $blocks  as frame() gives them
     *
     * @return array<string, array{page?: string, search?: string, filters?: array<string, string>, sort?: string, direction?: string}>
     */
    public static function asks(array $blocks, mixed $given): array
    {
        $asks = [];

        foreach ($blocks as $block) {
            $id = (string) $block['id'];
            $sent = is_array($given) ? ($given[$id] ?? null) : null;

            if ($block['type'] !== 'table' || ! is_array($sent)) {
                continue;
            }

            $ask = array_filter(array_intersect_key($sent, array_flip(['page', 'search', 'sort', 'direction'])), is_string(...));
            $declared = array_column(is_array($block['filters'] ?? null) ? $block['filters'] : [], 'id');
            $filters = is_array($sent['filters'] ?? null) ? array_filter(array_intersect_key($sent['filters'], array_flip($declared)), is_string(...)) : [];

            if ($filters !== []) {
                $ask['filters'] = $filters;
            }

            if ($ask !== []) {
                $asks[$id] = $ask;
            }
        }

        return $asks;
    }

    /**
     * What a table asks of the plugin, from the request, every value held
     * to the declaration: at most the declared rows a page, page 1,000 at
     * most, a search of 100 characters, declared filters and options, and a
     * sortable column.
     *
     * @param  array<string, mixed>  $table
     * @param  TableAsk  $ask
     */
    public function query(array $table, array $ask, ?AreaPeriod $period = null): TableQuery
    {
        $perPage = is_int($table['perPage'] ?? null) ? min($table['perPage'], AreaValidator::MOST_PER_PAGE) : 20;
        $page = is_numeric($ask['page'] ?? null) ? max(1, min(AreaReads::MOST_PAGE, (int) $ask['page'])) : 1;
        $search = ($table['search'] ?? false) === true && is_string($ask['search'] ?? null) ? mb_substr(trim($ask['search']), 0, AreaReads::MOST_SEARCH) : '';
        $filters = [];

        foreach (is_array($table['filters'] ?? null) ? $table['filters'] : [] as $filter) {
            $id = is_array($filter) && is_string($filter['id'] ?? null) ? $filter['id'] : null;
            $chosen = is_array($ask['filters'] ?? null) ? ($ask['filters'][$id] ?? null) : null;

            if ($id !== null && is_string($chosen) && is_array($filter['options'] ?? null) && array_key_exists($chosen, $filter['options'])) {
                $filters[$id] = $chosen;
            }
        }

        $sortable = [];

        foreach (is_array($table['columns'] ?? null) ? $table['columns'] : [] as $column) {
            if (is_array($column) && ($column['sortable'] ?? false) === true && is_string($column['id'] ?? null)) {
                $sortable[] = $column['id'];
            }
        }

        $sort = in_array($ask['sort'] ?? null, $sortable, true) ? (string) $ask['sort'] : null;

        return new TableQuery($page, max(1, $perPage), $search, $filters, $sort, ($ask['direction'] ?? null) === 'asc' ? 'asc' : 'desc', $period);
    }

    /**
     * @param  array<string, mixed>  $block
     * @param  Closure(string): string  $words
     *
     * @return array<string, mixed>
     */
    private function blockFrame(AreaPlugin $plugin, array $block, Closure $words): array
    {
        $type = is_string($block['type'] ?? null) ? $block['type'] : '';
        $frame = ['id' => is_string($block['id'] ?? null) ? $block['id'] : '', 'type' => $type];
        $text = fn (mixed $value): string => $words(is_string($value) ? $value : '');
        $entries = fn (string $key): array => array_values(array_filter(is_array($block[$key] ?? null) ? $block[$key] : [], is_array(...)));

        if ($type === 'figures') {
            $frame['items'] = array_map(fn (array $item): array => ['id' => (string) ($item['id'] ?? ''), 'label' => $text($item['label'] ?? null), 'format' => (string) ($item['format'] ?? 'number')], $entries('items'));
            // true or absent of a string → core's default line; a string → those words.
            $frame['empty'] = is_string($block['empty'] ?? null) && trim($block['empty']) !== ''
                ? $text($block['empty'])
                : __('Figures appear once there is something to count.');
        } elseif ($type === 'chart') {
            $frame['label'] = $text($block['label'] ?? null);
            $frame['kind'] = (string) ($block['kind'] ?? 'line');
            $frame['series'] = array_map(fn (array $one): array => ['id' => (string) ($one['id'] ?? ''), 'label' => $text($one['label'] ?? null)], $entries('series'));
        } elseif ($type === 'table') {
            $record = $plugin->area->record(is_string($block['record'] ?? null) ? $block['record'] : '');
            $frame['record'] = ['id' => $record['id'] ?? '', 'label' => $text($record['label'] ?? null), 'plural' => $text($record['plural'] ?? null)];
            $frame['columns'] = array_map(function (array $column) use ($text): array {
                $kind = (string) ($column['kind'] ?? 'text');
                $frame = [
                    'id' => (string) ($column['id'] ?? ''),
                    'label' => $text($column['label'] ?? null),
                    'kind' => $kind,
                    'sortable' => ($column['sortable'] ?? false) === true,
                ];

                if ($kind === 'link') {
                    $frame['empty'] = is_string($column['empty'] ?? null) && trim($column['empty']) !== ''
                        ? $text($column['empty'])
                        : __('None');
                }

                return $frame;
            }, $entries('columns'));
            $frame['add'] = ($block['add'] ?? true) !== false && ($record['readOnly'] ?? false) !== true;
            // A report's rows open to read, so its link says Open, not Edit (issue 1187).
            $frame['readOnly'] = ($record['readOnly'] ?? false) === true;
            $frame['search'] = ($block['search'] ?? false) === true;
            $frame['filters'] = array_map(fn (array $filter): array => [
                'id' => (string) ($filter['id'] ?? ''),
                'label' => $text($filter['label'] ?? null),
                'options' => array_map(fn (mixed $value, mixed $label): array => ['value' => (string) $value, 'label' => $text($label)], array_keys(is_array($filter['options'] ?? null) ? $filter['options'] : []), array_values(is_array($filter['options'] ?? null) ? $filter['options'] : [])),
            ], $entries('filters'));
            $frame['perPage'] = is_int($block['perPage'] ?? null) ? $block['perPage'] : 20;
            $frame['rowActions'] = array_values(array_filter(is_array($block['rowActions'] ?? null) ? $block['rowActions'] : [], is_string(...)));
            $frame['bulkActions'] = array_values(array_filter(is_array($block['bulkActions'] ?? null) ? $block['bulkActions'] : [], is_string(...)));
            $frame['customActions'] = $this->ownActions($plugin, array_values(array_diff($frame['rowActions'], ['edit', 'duplicate', 'enable', 'disable', 'delete'])));
        } elseif ($type === 'actions') {
            $offered = [];

            foreach (is_array($block['actions'] ?? null) ? $block['actions'] : [] as $id) {
                $action = is_string($id) ? $this->actions->find($plugin->code, $id) : null;

                if ($action !== null) {
                    $offered[] = ['id' => $action['id'], 'label' => $words($action['label']), 'description' => $action['description'] === null ? null : $words($action['description']), 'confirm' => $action['row'] === true ? null : $action['confirm']];
                }
            }

            $frame['actions'] = $offered;
        } elseif ($type === 'notice') {
            $frame['text'] = $text($block['text'] ?? null);
            $frame['tone'] = is_string($block['tone'] ?? null) ? $block['tone'] : 'neutral';
        }

        return $frame;
    }
}
