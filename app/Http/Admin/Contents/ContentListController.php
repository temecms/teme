<?php

/**
 * The list screen of every listed content type, such as Posts and Pages: one
 * list per type, read through ContentList, and "new draft from a title"
 * through CreateDraft. The type comes from the URL's segment. A type with
 * one item only opens that item in the editor (I-415).
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Contents;

use App\Domain\Contents\Operations\CreateDraft;
use App\Domain\Contents\Operations\Input\CreateDraftInput;
use App\Domain\Contents\Queries\ContentList;
use App\Domain\Contents\Queries\ContentListFilters;
use App\Domain\Contents\Queries\HeldSchedules;
use App\Domain\Contents\Queries\ListFields;
use App\Domain\Contents\Queries\SingleItem;
use App\Domain\Contents\Queries\UndoableRun;
use App\Domain\Contents\SaveWarnings;
use App\Domain\Figures\Queries\FiguresReport;
use App\Domain\Languages\SiteLanguages;
use App\Domain\Plugins\Columns\DeclaredColumn;
use App\Domain\Plugins\Columns\PluginColumns;
use App\Domain\Plugins\ListFilters\DeclaredListFilter;
use App\Domain\Plugins\ListFilters\PluginListFilters;
use App\Domain\Plugins\Lists\ListActions;
use App\Domain\Plugins\Seo\PluginSearchFields;
use App\Domain\Preferences\Operations\Input\UpdatePreferencesInput;
use App\Domain\Preferences\Operations\UpdatePreferences;
use App\Domain\Preferences\Queries\PreferencesFor;
use App\Domain\Settings\Modules;
use App\Domain\Support\Queries\ListPages;
use App\Domain\Taxonomy\Queries\TermPicker;
use App\Domain\Types\ContentType;
use App\Domain\Types\ContentTypeRegistry;
use App\Domain\Types\Taxonomy;
use App\Domain\Types\TaxonomyRegistry;
use App\Domain\Users\Queries\AuthorOptions;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Teme\Contracts\Lists\ListRow;
use Teme\Contracts\Settings\SettingsReader;

final class ContentListController extends Controller
{
    public function index(Request $request, string $type, ContentList $list, AuthorOptions $authors, TaxonomyRegistry $taxonomies, SettingsReader $settings, TermPicker $termPicker, PluginColumns $pluginColumns, FiguresReport $figures, PluginListFilters $pluginListFilters, SiteLanguages $languages, ListActions $listActions, UpdatePreferences $updatePreferences): Response|RedirectResponse
    {
        $contentType = $this->type($type);
        $singleItem = $contentType->single ? SingleItem::of($contentType->key) : null;
        $viewer = $request->user();

        $mayEditTheOne = $viewer !== null && $singleItem !== null && ($viewer->can($contentType->ability('edit.any'))
            || ($viewer->can($contentType->ability('edit.own')) && (int) $viewer->getAuthIdentifier() === $singleItem['authorId']));

        if ($contentType->single && $request->query() === [] && $singleItem !== null && ! $singleItem['trashed'] && $mayEditTheOne) {
            return to_route('content.edit', ['content' => $singleItem['id']]);
        }

        $kept = $viewer === null ? null : PreferencesFor::user($viewer)["lists.{$contentType->key}.kept_filters"] ?? null;
        $left = array_filter(array_filter(is_array($kept) ? $kept : [], is_string(...)), is_string(...), ARRAY_FILTER_USE_KEY);

        // Opened with nothing asked for, the list is as the person left it (issue 1375).
        if ($request->query() === [] && $left !== []) {
            ksort($left);

            return to_route('content.index', ['type' => $type, ...$left]);
        }

        $typeTaxonomies = $taxonomies->forType($contentType->key);
        // The Comments column: a type that takes comments, while they're on (1.8c's D21).
        $takesComments = Modules::on(Modules::COMMENTS) && $contentType->comments !== null;
        $person = $viewer === null ? [] : PreferencesFor::user($viewer);
        // The plugins' filters offered here, read once: the select and the list both take this result (issue 802).
        $offeredFilters = $pluginListFilters->forType($contentType->key);
        $filters = ContentListFilters::read($request->query(), $contentType, $settings->string('general', 'timezone'), $offeredFilters);
        $this->keep($request, $contentType, $filters, $left, $updatePreferences);
        $listRequest = $filters->request(
            $contentType,
            (int) $viewer?->getAuthIdentifier(),
            $viewer === null ? 10 : (int) $person['lists.per_page'],
            after: $this->optional($request, 'after'),
            before: $this->optional($request, 'before'),
            withComments: $takesComments,
            page: ListPages::requested($request->query('page')),
        );
        // The cursors reach the screen inside `paging`, beside the page numbers (I-3421).
        $page = array_diff_key($list->page($listRequest), ['newer' => true, 'older' => true]);
        $shown = is_array($person["lists.{$contentType->key}.columns"] ?? null)
            ? $person["lists.{$contentType->key}.columns"]
            : [];
        $pluginKeys = array_values(array_filter(
            $shown,
            fn (string $id): bool => str_starts_with($id, 'plugin:'),
        ));
        $offered = $pluginColumns->for($contentType->key);
        $cells = $pluginColumns->cells(
            $contentType->key,
            $pluginKeys,
            array_map(
                fn (array $row): ListRow => new ListRow(
                    id: (string) $row['id'],
                    status: (string) $row['status'],
                    language: $languages->isMultilingual() ? (is_string($row['language'] ?? null) ? $row['language'] : null) : null,
                    updatedAt: CarbonImmutable::parse((string) $row['updatedAt'])->toIso8601String(),
                    trashed: (bool) ($row['trashed'] ?? false),
                ),
                $page['rows'],
            ),
        );

        return Inertia::render('content/index', [
            'type' => $type,
            ...$page,
            'filters' => $filters->values,
            // The Date control's months, their counts hidden while anything else narrows the list (I-3131).
            'dates' => $this->dates($list->months($contentType->key, $filters->tab(), (int) $viewer?->getAuthIdentifier()), ! $filters->narrowsBesideDate()),
            'authors' => $authors->all(),
            'can' => [
                'changeAuthor' => (bool) $viewer?->can($contentType->ability('edit.any')),
                'publish' => (bool) $viewer?->can($contentType->ability('publish')),
            ],
            'bulk' => $request->session()->get('bulk'),
            // Their last move of every match to the trash, while it can be undone (issue 1376).
            'undoable' => $viewer === null ? null : UndoableRun::latest((string) $viewer->getAuthIdentifier(), $contentType->key),
            // The plugins' list actions (contributes.listActions), each offered where its row or bulk scope says; the run checks each item.
            'listActions' => array_map(fn (array $action): array => [
                'code' => $action['code'],
                'id' => $action['id'],
                'label' => $action['label'],
                'row' => $action['row'],
                'bulk' => $action['bulk'],
                'confirm' => $action['confirm'],
            ], $listActions->all()),
            'takesComments' => $takesComments,
            // Whether Quick edit offers a featured image: a type may have none.
            'takesFeaturedImage' => $contentType->supports('featured_image'),
            // The plugins' own fields it shows below Teme's (issue 1841).
            'quickEditFields' => app(PluginSearchFields::class)->quickEditFor($contentType->key),
            // Not 'taxonomies': that is the shared prop the sidebar draws, and
            // a page prop of the same name would replace it.
            'typeTaxonomies' => array_map(fn (Taxonomy $taxonomy): array => [
                'key' => $taxonomy->key,
                'singular' => $taxonomy->singular,
                'plural' => $taxonomy->plural,
                'segment' => $taxonomy->segment,
                'hierarchical' => $taxonomy->hierarchical,
                // As CreateTerm and its route decide, so the picker never offers what would be refused.
                'canCreate' => (bool) $viewer?->can('terms.manage') && $viewer->can($taxonomy->ability),
            ], $typeTaxonomies),
            'labels' => ['singular' => $contentType->singular, 'plural' => $contentType->plural],
            // The site's languages for the language marks and filter; none on a site with one, or for a type that isn't translated (D25).
            'languages' => $this->languages($contentType->key),
            'canAdd' => ! $contentType->single || $singleItem === null,
            // Later (I-221): this becomes a StatusCheck banner when StatusChecks
            // exists (1.6b), so the warning shows on every screen, not only here.
            'scheduleWarning' => $filters->tab() === 'scheduled' ? $this->scheduleWarning($contentType->key) : [],
            // Scheduled times are shown on the site's clock, and named.
            'siteTimezone' => $settings->string('general', 'timezone'),
            // Every nesting taxonomy's tree, with every list: the filter's
            // select draws it on the first paint, and Bulk Edit reads it too.
            'termTrees' => collect($typeTaxonomies)
                ->filter(fn (Taxonomy $taxonomy): bool => $taxonomy->hierarchical)
                ->mapWithKeys(fn (Taxonomy $taxonomy): array => [$taxonomy->key => $termPicker->tree($taxonomy->key)])
                ->all(),
            // A flat taxonomy's filter has no select (I-1452), so the list
            // names its term, as a count on the term's screen opens it.
            'chosenTerms' => $this->chosenTerms($typeTaxonomies, $listRequest->terms, $termPicker),
            // The type's own fields a list shows as columns; whether it nests, for the Parent column; whether it chooses templates.
            'listFields' => ListFields::columns($contentType->key),
            'hasParent' => $contentType->hierarchical,
            'hasTemplate' => $contentType->supports('template'),
            'pluginColumns' => array_map(fn (DeclaredColumn $column): array => $column->toArray(), $offered),
            // The plugins' filters for this type: a select of their declared options (issue 802).
            'listFilters' => array_map(fn (DeclaredListFilter $filter): array => [
                'key' => $filter->key,
                'label' => $filter->label,
                'options' => array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => $label], array_keys($filter->options), array_values($filter->options)),
            ], $offeredFilters),
            // The Views columns (issue 609): views over 7 and 30 days for each row from the figures cache; collecting false draws no column and a hint in the Columns menu.
            'figures' => [
                'collecting' => $figures->collecting(),
                'week' => $figures->viewsFor(array_column($page['rows'], 'id'), 7),
                'month' => $figures->viewsFor(array_column($page['rows'], 'id'), 30),
            ],
            'pluginCells' => $cells->values,
            'pluginColumnProblems' => $cells->problems,
        ]);
    }

    public function store(Request $request, string $type, CreateDraft $createDraft, SaveWarnings $saveWarnings): RedirectResponse
    {
        $draft = $createDraft->execute(new CreateDraftInput(
            type: $this->type($type)->key,
            title: $request->string('title')->toString(),
            document: ['type' => 'doc', 'content' => []],
            fields: [],
            actorId: (string) $request->user()?->getAuthIdentifier(),
        ));

        $warnings = $saveWarnings->take();

        if ($warnings !== []) {
            Inertia::flash('toast', ['type' => 'success', 'message' => implode(' ', $warnings)]);
        }

        // The editor opening is the confirmation (I-425).
        return to_route('content.edit', ['content' => $draft->id]);
    }

    /**
     * Keeps the filters and the order the person chose on the list itself,
     * for when they come back (issue 1375). A link from another screen, such
     * as a count on Home, is a look at something else and is not kept, nor
     * is the trash.
     *
     * @param  array<string, string>  $left  what is kept now
     */
    private function keep(Request $request, ContentType $type, ContentListFilters $filters, array $left, UpdatePreferences $update): void
    {
        $from = parse_url((string) $request->headers->get('referer'));

        if ($request->user() === null || $request->query() === [] || $filters->tab() === 'trash'
            || ($from['host'] ?? null) !== $request->getHost() || ($from['path'] ?? null) !== $request->getPathInfo()) {
            return;
        }

        $chosen = $filters->values;

        if ($filters->tab() === 'all') {
            unset($chosen['tab']);
        }

        ksort($chosen);
        ksort($left);

        // Too long to keep, such as a very long search: the list still answers it.
        if ($chosen === $left || array_filter($chosen, fn (string $value): bool => mb_strlen($value) > 200) !== []) {
            return;
        }

        $update->execute(new UpdatePreferencesInput(["lists.{$type->key}.kept_filters" => $chosen], (string) $request->user()->getAuthIdentifier()));
    }

    /**
     * The Date control's months, each count kept only while the list is
     * narrowed by nothing but the Date (I-140).
     *
     * @param  array{by: 'updated'|'published'|'shown', months: list<array{month: string, count: int}>}  $months
     *
     * @return array{by: 'updated'|'published'|'shown', months: list<array{month: string, count: int|null}>}
     */
    private function dates(array $months, bool $counted): array
    {
        return [
            'by' => $months['by'],
            'months' => array_map(
                fn (array $row): array => ['month' => $row['month'], 'count' => $counted ? $row['count'] : null],
                $months['months'],
            ),
        ];
    }

    /**
     * One line per reason the type's held schedules cannot run, or none.
     *
     * @return list<string>
     */
    private function scheduleWarning(string $type): array
    {
        $held = HeldSchedules::forType($type);
        $lines = [];

        foreach ([
            'removed' => 'the account of the person who scheduled them was removed',
            'cannotPublish' => 'the person who scheduled them may no longer publish',
        ] as $reason => $why) {
            $count = $held[$reason];

            if ($count > 0) {
                $items = $count === 1 ? '1 scheduled item' : "{$count} scheduled items";
                $lines[] = __(":items can't publish: :why. :again", ['items' => $items, 'why' => $why, 'again' => $count === 1 ? __('Reschedule it.') : __('Reschedule them.')]);
            }
        }

        return $lines;
    }

    private function type(string $segment): ContentType
    {
        return app(ContentTypeRegistry::class)->bySegment($segment) ?? abort(404);
    }

    private function optional(Request $request, string $key): ?string
    {
        $value = $request->string($key)->toString();

        return $value === '' ? null : $value;
    }

    /**
     * The name of the term each flat taxonomy's filter names, by the
     * taxonomy's key, leaving out a term that is gone or isn't of that
     * taxonomy. A nesting taxonomy's select shows its own.
     *
     * @param  list<Taxonomy>  $typeTaxonomies
     * @param  array<string, string>  $terms  the term filters in force, by taxonomy key
     *
     * @return array<string, string>
     */
    private function chosenTerms(array $typeTaxonomies, array $terms, TermPicker $termPicker): array
    {
        $chosen = [];

        foreach ($typeTaxonomies as $taxonomy) {
            if ($taxonomy->hierarchical || ! isset($terms[$taxonomy->key])) {
                continue;
            }

            $name = $termPicker->name($taxonomy->key, $terms[$taxonomy->key]);

            if ($name !== null) {
                $chosen[$taxonomy->key] = $name;
            }
        }

        return $chosen;
    }

    /**
     * The site's languages in order, each with its tag and English name,
     * when the type has versions in them; none otherwise.
     *
     * @return list<array{tag: string, name: string}>
     */
    private function languages(string $type): array
    {
        $languages = app(SiteLanguages::class);

        if (! $languages->isMultilingual() || ! $languages->translates($type)) {
            return [];
        }

        // compact(): the key is a language's tag, never the taxonomy (NoTypeLiteralsTest).
        return array_map(fn (string $tag): array => compact('tag') + ['name' => $languages->label($tag)], $languages->all());
    }
}
