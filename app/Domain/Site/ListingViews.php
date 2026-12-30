<?php

/**
 * Listings as their templates see them (I-250): a term's, an author's, a
 * date's or a type's own items of the types each lists (I-3298), newest first, a page at a
 * time, each with its published title, never a newer draft's. Items are
 * built in a few queries for the whole page, never one per item.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site;

use App\Domain\Addresses\Addresses;
use App\Domain\Addresses\ListingTypes;
use App\Domain\Cache\PageTags;
use App\Domain\Cache\RenderRecord;
use App\Domain\Cards\CardMedia;
use App\Domain\Cards\CardProse;
use App\Domain\Cards\LinkResolver;
use App\Domain\Cards\RenderContext;
use App\Domain\Contents\ContentCounts;
use App\Domain\Fields\BuiltInFields;
use App\Domain\Fields\Types\MediaField;
use App\Domain\Figures\ListSorts;
use App\Domain\Languages\SiteLanguages;
use App\Domain\People\Credit;
use App\Domain\People\Credits;
use App\Domain\People\Pictures\PeoplePictures;
use App\Domain\People\PublicProfile;
use App\Domain\People\PublicProfiles;
use App\Domain\People\Queries\People;
use App\Domain\People\Queries\Writers;
use App\Domain\Site\Insertions\PageInsertions;
use App\Domain\Site\ViewModels\ImageRef;
use App\Domain\Site\ViewModels\ListingItem;
use App\Domain\Site\ViewModels\ListingView;
use App\Domain\Site\ViewModels\Pagination;
use App\Domain\Site\ViewModels\Person;
use App\Domain\Site\ViewModels\Subject;
use App\Domain\Site\ViewModels\TermLink;
use App\Domain\Site\ViewModels\Writer;
use App\Domain\Taxonomy\Models\Term;
use App\Domain\Taxonomy\PrimaryCategory;
use App\Domain\Taxonomy\Queries\TermTree;
use App\Domain\Taxonomy\TermCounts;
use App\Domain\Themes\ActiveTheme;
use App\Domain\Themes\Manifest;
use App\Domain\Types\ContentTypeRegistry;
use App\Domain\Types\Taxonomy;
use App\Domain\Types\TaxonomyRegistry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Settings\SettingsReader;

final readonly class ListingViews
{
    /** How many of a category's newest items its topics are read from. */
    private const int TOPICS_FROM = 1000;

    /** The most topics a category's page gets. */
    private const int MOST_TOPICS = 12;

    public function __construct(
        private TaxonomyRegistry $taxonomies,
        private SiteLanguage $language,
        private ActiveTheme $active,
        private CardMedia $media,
        private Breadcrumbs $trail,
        private SettingsReader $settings,
        private FieldViews $fieldViews,
    ) {}

    /**
     * One page of every public type that uses this term's taxonomy, filed
     * under it or, in a hierarchical taxonomy, a term beneath it (issue 1891).
     */
    public function forTerm(Term $term, int $page): ListingView
    {
        // What is filed under it, and the term, whose name heads the page (I-263).
        app(RenderRecord::class)->tag(PageTags::filedUnder((string) $term->taxonomy, (string) $term->id), PageTags::term((string) $term->id));
        $types = ListingTypes::usingTaxonomy((string) $term->taxonomy);
        $within = app(TermTree::class)->within((string) $term->taxonomy, (string) $term->id);
        $items = self::filedUnder(self::inLanguage(self::archive($types), $term->language), $within);

        $url = Addresses::relativeUrl($term);
        $nests = $this->taxonomies->has((string) $term->taxonomy) && $this->taxonomies->get((string) $term->taxonomy)->hierarchical;
        $count = $this->countWithin((string) $term->taxonomy, $within, $types, $term->language);

        return new ListingView(
            new Subject(
                'term',
                (string) $term->name,
                self::text($term->description),
                url: $url,
                taxonomy: (string) $term->taxonomy,
                parent: $nests && $term->parent_id !== null ? $this->term((string) $term->parent_id) : null,
                children: $nests ? $this->under((string) $term->taxonomy, (string) $term->id, $types) : [],
                later: $nests ? [
                    'siblings' => new Deferred(fn (): array => $term->parent_id === null ? [] : $this->under((string) $term->taxonomy, (string) $term->parent_id, $types)),
                    'topics' => new Deferred(fn (): array => $this->topics(clone $items, $types)),
                ] : [],
            ),
            $this->page(clone $items, $page, 'archives'),
            $this->pagination($page, $count, $url ?? '/', ListSorts::query('archives')),
            breadcrumbs: $this->trail->wanted() ? $this->trail->toTerm((string) $term->id, $term->language) : null,
            total: $count,
            sorts: ListSorts::view('archives', $url ?? '/'),
        );
    }

    /**
     * The terms under this one in a hierarchical taxonomy whose own pages
     * list a published item of these types (I-3348, issue 1891), by name, at
     * most 100, each at its address now, in one statement. What is filed
     * under each is recorded, listed or not.
     *
     * @param  list<string>  $types  the types the taxonomy's pages list
     *
     * @return list<TermLink>
     */
    private function under(string $taxonomy, string $parentId, array $types): array
    {
        $children = [];

        if ($types !== []) {
            // A taxonomy that isn't translated links a child for the default language's items its archive lists (countsInDefault()).
            $listed = self::countsInDefault($taxonomy)
                ? self::archive($types)->selectRaw('1')
                    ->whereNull('contents.language')
                    ->join('content_terms', 'content_terms.content_id', '=', 'contents.id')
                    ->where('content_terms.scope', 'published')
                    ->whereRaw('content_terms.term_id in (select id from beneath)')
                : DB::table('term_counts')->selectRaw('1')
                    ->whereRaw('term_counts.term_id in (select id from beneath)')
                    ->whereIn('term_counts.type', $types)
                    ->where('term_counts.published', '>', 0);
            // The child and every term under it, as its own page lists them.
            $beneath = 'with recursive beneath as (select terms.id union select below.id from terms below join beneath on below.parent_id = beneath.id) ';

            // Every child comes back, so a page leaving one out still
            // changes when it gains its first published item.
            foreach (self::termsWithPaths()
                ->where('terms.taxonomy', $taxonomy)
                ->where('terms.parent_id', $parentId)
                ->selectRaw('exists('.$beneath.$listed->toSql().') as listed', $listed->getBindings())
                ->orderByDesc('listed')
                ->orderBy('terms.name')
                ->orderBy('terms.id')
                ->limit(100)
                ->addSelect(['terms.id', 'terms.name', 'terms.taxonomy', 'paths.path'])
                ->get() as $row) {
                app(RenderRecord::class)->tag(PageTags::filedUnder($taxonomy, (string) $row->id));

                if ($row->listed) {
                    $children[] = self::linkOf($row);
                }
            }
        }

        return $children;
    }

    /**
     * The terms of these types' flat taxonomies that the newest of these
     * items carry most, the most carried first (issue 1984). Only the newest
     * TOPICS_FROM are looked at, so a category of any size costs the same.
     *
     * @param  Builder  $items  the items the term's page lists
     * @param  list<string>  $types
     *
     * @return list<TermLink>
     */
    private function topics(Builder $items, array $types): array
    {
        $flat = array_values(array_unique(array_merge(...array_map($this->flatTaxonomies(...), $types) ?: [[]])));

        if ($flat === []) {
            return [];
        }

        $ids = DB::query()
            ->fromSub($items->select('contents.id')->orderByDesc('contents.published_at')->orderByDesc('contents.id')->limit(self::TOPICS_FROM), 'newest')
            ->join('content_terms', 'content_terms.content_id', '=', 'newest.id')
            ->join('terms', 'terms.id', '=', 'content_terms.term_id')
            ->where('content_terms.scope', 'published')
            ->whereIn('terms.taxonomy', $flat)
            ->groupBy('terms.id', 'terms.name')
            ->orderByRaw('count(*) desc')
            ->orderBy('terms.name')
            ->orderBy('terms.id')
            ->limit(self::MOST_TOPICS)
            ->pluck('terms.id')->map(fn (mixed $id): string => (string) $id)->all();
        $links = $this->termLinks($ids);

        return array_values(array_filter(array_map(fn (string $id): ?TermLink => $links[$id] ?? null, $ids)));
    }

    /**
     * Terms with each one's current address, compared as text as items' are.
     */
    private static function termsWithPaths(): Builder
    {
        return DB::table('terms')->leftJoin('paths', fn ($join) => $join->on('paths.target_id', '=', DB::raw('terms.id::text'))->where('paths.target_type', 'term')->where('paths.is_current', true));
    }

    /**
     * The people the published items credit, as their author pages show them (issue 1404).
     *
     * @param  'name'|'published'  $order
     *
     * @return list<Writer>
     *
     * @since 3.1.0
     */
    public function writers(int $limit, string $order, ?string $language): array
    {
        $found = app(Writers::class)->first($limit, $order, $language);
        $people = $this->people(array_column($found, 'shown'), $this->picturesOf(array_column($found, 'shown')), $language);
        $writers = [];

        foreach ($found as $index => $one) {
            $profile = PublicProfile::shown($one['shown']->profile ?? []);
            $writers[] = new Writer($people[$index], $one['published'], $profile['role'], $profile['coverage'], $profile['links']);
        }

        return $writers;
    }

    /**
     * How many items a term's page lists.
     *
     * @since 3.1.0
     */
    public function countFiled(string $taxonomy, string $id): int
    {
        $within = app(TermTree::class)->within($taxonomy, $id);
        $language = count($within) > 1 && app(SiteLanguages::class)->isMultilingual() ? DB::table('terms')->where('id', $id)->value('language') : null;

        return $this->countWithin($taxonomy, $within, ListingTypes::usingTaxonomy($taxonomy), is_string($language) ? $language : null);
    }

    /**
     * What countFiled() gives for each of these terms of one taxonomy, by
     * term ID, in three statements however many there are (issue 1949): what
     * is under each, the ones with nothing under them from the stored counts,
     * and the others counted together.
     *
     * @param  list<string>  $ids
     *
     * @return array<string, int>
     *
     * @since next
     */
    public function countFiledEach(string $taxonomy, array $ids): array
    {
        $types = ListingTypes::usingTaxonomy($taxonomy);
        $counts = array_fill_keys($ids, 0);

        if ($types === []) {
            return $counts;
        }

        $alone = [];
        $roots = [];
        $under = [];

        foreach (app(TermTree::class)->withinEach($taxonomy, $ids) as $id => $within) {
            if (count($within) === 1) {
                $alone[] = (string) $id;

                continue;
            }

            foreach ($within as $one) {
                $roots[] = (string) $id;
                $under[] = $one;
            }
        }

        $counts = [...$counts, ...(self::countsInDefault($taxonomy) ? self::listedInDefault($alone, $types) : app(TermCounts::class)->publishedEach($alone, $types))];

        if ($roots === []) {
            return $counts;
        }

        $items = self::archive($types)
            ->join('content_terms', 'content_terms.content_id', '=', 'contents.id')
            ->join(DB::raw('unnest(?::bpchar[], ?::bpchar[]) as filed(root, term)'), DB::raw('filed.term'), '=', 'content_terms.term_id')
            ->addBinding(['{'.implode(',', $roots).'}', '{'.implode(',', $under).'}'], 'join')
            ->where('content_terms.scope', 'published');

        // Each term's page lists the items of its own language (inLanguage()).
        if (app(SiteLanguages::class)->isMultilingual()) {
            $items->join('terms as root_terms', 'root_terms.id', '=', DB::raw('filed.root'))->whereRaw('contents.language is not distinct from root_terms.language');
        }

        foreach ($items->groupBy(DB::raw('filed.root'))->selectRaw('filed.root, count(distinct contents.id) as listed')->get() as $row) {
            $counts[(string) $row->root] = (int) $row->listed;
        }

        return $counts;
    }

    /**
     * How many items of these types are filed under any of these terms, an
     * item under two of them once: one term's from the stored counts, several
     * terms' counted, since the stored counts would count such an item twice.
     *
     * @param  list<string>  $termIds
     * @param  list<string>  $types
     */
    private function countWithin(string $taxonomy, array $termIds, array $types, ?string $language): int
    {
        if (count($termIds) > 1) {
            return $types === [] ? 0 : self::filedUnder(self::inLanguage(self::archive($types), $language), $termIds)->count();
        }

        $id = $termIds[0] ?? '';

        return self::countsInDefault($taxonomy) ? (self::listedInDefault([$id], $types)[$id] ?? 0) : app(TermCounts::class)->published($id, ...$types);
    }

    /**
     * These items narrowed to those filed under any of these terms; one is
     * compared with `=`, so its list keeps the plan it always had.
     *
     * @param  list<string>  $termIds
     *
     * @since 4.12.5
     */
    public static function filedUnder(Builder $items, array $termIds): Builder
    {
        return $items->whereExists(function (Builder $filed) use ($termIds): void {
            $filed->selectRaw('1')
                ->from('content_terms')
                ->whereColumn('content_terms.content_id', 'contents.id')
                ->where('content_terms.scope', 'published');
            count($termIds) === 1
                ? $filed->where('content_terms.term_id', $termIds[0])
                : $filed->whereIn('content_terms.term_id', $termIds);
        });
    }

    /**
     * A link to the term with this ID, or null when there is none.
     *
     * @since 3.1.0
     */
    public function term(string $id): ?TermLink
    {
        $row = self::termsWithPaths()->where('terms.id', $id)->first(['terms.id', 'terms.name', 'terms.taxonomy', 'paths.path']);

        return $row === null ? null : self::linkOf($row);
    }

    /**
     * A link to a term read with its address, its page tag recorded so the
     * page changes when the term does.
     */
    private static function linkOf(object $row): TermLink
    {
        app(RenderRecord::class)->tag(PageTags::term((string) $row->id));

        return PublishedCounts::link((string) $row->id, (string) $row->name, $row->path === null ? '' : Addresses::toUrl((string) $row->path), (string) $row->taxonomy);
    }

    /**
     * One page of a type's own archive page (I-3304): its published items, newest first.
     */
    public function forType(string $type, string $path, int $page, ?string $language = null): ListingView
    {
        app(RenderRecord::class)->tag(PageTags::listOf($type));
        $url = Addresses::toUrl($path);
        $definition = app(ContentTypeRegistry::class)->get($type);
        $plural = $definition->plural;
        $heading = $definition->archiveHeading !== null && trim($definition->archiveHeading) !== '' ? trim($definition->archiveHeading) : $plural;
        $intro = $definition->archiveIntro === null ? '' : CardProse::html($definition->archiveIntro, new RenderContext(app(LinkResolver::class)));
        $items = self::inLanguage(self::archive([$type]), $language);
        $listed = $this->page(clone $items, $page, 'archives');
        [$count, $exact] = $this->count(clone $items, [$type], $language);

        return new ListingView(
            new Subject('type', $heading, url: $url),
            $listed,
            $this->pagination($page, $count, $url, ListSorts::query('archives')),
            breadcrumbs: $this->trail->wanted() ? $this->trail->to($plural, $url, $language) : null,
            total: $exact ? $count : null,
            heading: $heading,
            introHtml: $intro === '' ? null : $intro,
            sorts: ListSorts::view('archives', $url),
        );
    }

    /**
     * One page of the public types with an archive that credit this person:
     * an account or a person with no account, as People::shown() gives them
     * (an account given as itself is read that way first). While no byline
     * touches an account, its list is read as before bylines, straight from
     * its index, and counted from the stored counts (I-3366).
     *
     * @param  User|object{kind: string, id: string, name: string, slug: string, bio: string|null, path: string|null, profile?: array<mixed>|null}  $shown
     */
    public function forAuthor(object $shown, int $page, ?string $language = null): ListingView
    {
        if ($shown instanceof User) {
            $shown = app(People::class)->shown([Credit::account((int) $shown->id)])[Credit::account((int) $shown->id)->key()];
        }

        $credit = $shown->kind === Credit::ACCOUNT ? Credit::account((int) $shown->id) : Credit::person($shown->id);
        // What they're credited on, and the person, whose name and bio head the page.
        app(RenderRecord::class)->tag(PageTags::author($credit->id), PageTags::person($credit->id));
        // Plugins granted pages.insert are told whose archive this is (docs/plans/plugin-sockets-2.md).
        app(PageInsertions::class)->author((string) $shown->id);
        $types = ListingTypes::withArchive();
        $url = $shown->path === null ? null : Addresses::toUrl($shown->path);
        // An author has one address, the default language's; their list in another language is it after the prefix (I-3360).
        $url = $url === null || $language === null ? $url : Addresses::toUrl(self::prefixed($language, ltrim($url, '/')));
        $owned = $credit->kind === Credit::ACCOUNT && ! app(Credits::class)->bylinesTouch((int) $credit->id);

        if ($owned) {
            $items = self::inLanguage(self::archive($types)->where('contents.author_id', (int) $credit->id), $language);
            [$count, $exact] = $this->count(clone $items, $types, $language, (int) $credit->id);
        } else {
            [$sql, $bindings] = app(Credits::class)->itemIdsSql($credit);
            $items = self::inLanguage(self::archive($types)->whereRaw("contents.id IN ({$sql})", $bindings), $language);
            [$count, $exact] = $this->capped(clone $items);
        }

        // Only an account has a profile to fill; the count is left out when it stopped at the page limit.
        $profile = $credit->kind === Credit::ACCOUNT ? PublicProfile::shown(is_array($shown->profile ?? null) ? $shown->profile : []) : ['role' => null, 'coverage' => null, 'links' => []];
        $exact = $count < PathResolver::LAST_PAGE * $this->perPage() ? $count : null;

        return new ListingView(
            new Subject('author', $shown->name, $shown->bio, url: $url, role: $profile['role'], coverage: $profile['coverage'], links: $profile['links'], publishedCount: $exact, later: ['picture' => new Deferred(fn (): ?array => $this->picturesOf([$shown])[(int) $credit->id] ?? null)]),
            $this->page(clone $items, $page, 'authors'),
            $this->pagination($page, $count, $url ?? '/', ListSorts::query('authors')),
            breadcrumbs: $this->trail->wanted() ? $this->trail->to($shown->name, $url ?? '', $language) : null,
            total: $exact ? $count : null,
            sorts: ListSorts::view('authors', $url ?? '/'),
        );
    }

    /**
     * One page of the public types with an archive published in this year, month or day, on the site's clock.
     */
    public function forDate(int $year, ?int $month, ?int $day, int $page, ?string $language = null): ListingView
    {
        // A day's archive lists part of its month's, which a change dated in it purges.
        app(RenderRecord::class)->tag($month === null ? PageTags::year($year) : PageTags::month($year, $month));
        $zone = SiteDates::inSite('now')->getTimezone();
        $start = CarbonImmutable::create($year, $month ?? 1, $day ?? 1, 0, 0, 0, $zone);
        $end = $day !== null ? $start->addDay() : ($month !== null ? $start->addMonthNoOverflow() : $start->addYear());
        $items = self::inLanguage(self::archive(ListingTypes::withArchive()), $language)
            ->where('contents.published_at', '>=', $start->utc()->toIso8601String())
            ->where('contents.published_at', '<', $end->utc()->toIso8601String());

        $title = match (true) {
            $day !== null => SiteDates::show($start, $this->language->tag()),
            $month !== null => SiteDates::show($start, $this->language->tag(), 'MMMM YYYY'),
            default => (string) $year,
        };
        $path = self::prefixed($language, implode('/', array_filter([sprintf('%04d', $year), $month === null ? null : sprintf('%02d', $month), $day === null ? null : sprintf('%02d', $day)])));
        $url = Addresses::toUrl($path);

        $listed = $this->page(clone $items, $page, 'archives');
        [$count, $exact] = $this->capped(clone $items);

        return new ListingView(
            new Subject('date', $title, url: $url),
            $listed,
            $this->pagination($page, $count, $url, ListSorts::query('archives')),
            breadcrumbs: $this->trail->wanted() ? $this->trail->to($title, $url, $language) : null,
            total: $exact ? $count : null,
            sorts: ListSorts::view('archives', $url),
        );
    }

    /**
     * How many items a listing page shows: the site's Posts per page, else
     * the active theme's own number, else the default when no theme is
     * usable (I-440).
     */
    public function perPage(): int
    {
        $site = $this->settings->int('reading', 'posts_per_page');

        return $site > 0 ? $site : ($this->active->get()?->manifest?->perPage() ?? Manifest::PER_PAGE);
    }

    /**
     * A listing's pages, from its item count and its address.
     */
    public function pagination(int $page, int $count, string $base, string $query = ''): Pagination
    {
        $total = max(1, (int) ceil($count / $this->perPage()));

        // $query is the sort a reader chose, kept on every page of the list (ListSorts::query).
        return new Pagination(
            $page,
            $total,
            $page > 1 ? Pagination::urlFor($base, $page - 1).$query : null,
            $page < $total ? Pagination::urlFor($base, $page + 1).$query : null,
            $base,
            $query,
        );
    }

    /**
     * The items with these IDs, in this order, from their published
     * revisions; an ID that isn't published and live is left out.
     *
     * @param  list<string>  $ids
     *
     * @return list<ListingItem>
     */
    public function items(array $ids): array
    {
        return array_values($this->itemsById($ids));
    }

    /**
     * The same items, keyed by ID, for a caller that pairs each with something of its own.
     *
     * @param  list<string>  $ids
     *
     * @return array<string, ListingItem>
     */
    public function itemsById(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        // Each item asked for, shown or not (D2).
        app(RenderRecord::class)->tag(...array_map(PageTags::content(...), $ids));

        // Compared as text: contents.id is char(26) and paths.target_id
        // varchar(26), and compared as char the cast falls on paths, whose
        // index then can't answer the join (1.6h's benchmark).
        $rows = DB::table('contents')
            ->join('content_revisions', 'content_revisions.id', '=', 'contents.published_revision_id')
            ->leftJoin('paths', fn ($join) => $join->on('paths.target_id', '=', DB::raw('contents.id::text'))->where('paths.target_type', 'content')->where('paths.is_current', true))
            ->whereIn('contents.id', $ids)
            ->where('contents.status', 'published')
            ->whereNull('contents.deleted_at')
            // Private items are read in the admin, never here (I-1700).
            ->where('contents.visibility', '<>', 'private')
            ->get(['contents.id', 'contents.type', 'contents.language', 'contents.author_id', 'contents.published_at', 'contents.fields', 'content_revisions.title', 'content_revisions.word_count', 'content_revisions.created_at as saved_at', 'paths.path', 'contents.visibility'])
            ->keyBy('id');

        $fields = $rows->map(fn (object $row): array => (array) json_decode((string) $row->fields, true))->all();
        $kickers = $this->kickers($rows->all(), $fields);
        $tags = $this->tagsOf($rows->all());
        $authors = $this->authorsOf($rows->map(fn (object $row): ?string => $row->language === null ? null : (string) $row->language)->all());
        $imageIds = array_values(array_filter(array_map(fn (array $item): ?string => is_array($item[BuiltInFields::FEATURED_IMAGE] ?? null) ? (string) ($item[BuiltInFields::FEATURED_IMAGE]['id'] ?? '') : null, $fields)));
        // A protected item's card shows none of its fields (I-1700).
        $cards = [];

        foreach ($rows as $id => $row) {
            if ($row->visibility !== 'protected') {
                $cards[] = ['id' => (string) $id, 'type' => (string) $row->type, 'fields' => $fields[$id], 'language' => $row->language];
            }
        }

        // Every card's image and every image its fields name in one
        // statement, remembered for the rest of the request, so each card's
        // <x-teme::image> draws it from memory (issue 30).
        $images = array_keys($this->media->forIds([...$imageIds, ...$this->fieldViews->mediaIds($cards)]));
        $views = $this->fieldViews->forCards($cards);
        $opening = app(OpeningWords::class);
        $opening->listed(array_column($cards, 'id'));
        $items = [];

        foreach ($ids as $id) {
            $row = $rows->get($id);

            if ($row === null) {
                continue;
            }

            $published = SiteDates::forView((string) $row->published_at);
            $protected = $row->visibility === 'protected';
            $updated = $protected ? null : SiteDates::updated((string) $row->published_at, (string) $row->saved_at);
            $featured = $fields[$id][BuiltInFields::FEATURED_IMAGE] ?? null;

            $items[(string) $id] = new ListingItem(
                title: (string) $row->title,
                url: $row->path === null ? '' : Addresses::toUrl((string) $row->path, (string) $row->type),
                // A protected item's card shows its title, never its words or picture (I-1700).
                standfirst: $protected ? null : self::text($fields[$id][BuiltInFields::EXCERPT] ?? null),
                kicker: $kickers[$id] ?? null,
                authors: $authors[(string) $id] ?? [],
                published: $published,
                publishedText: SiteDates::show($published, $this->language->of($row->language)),
                image: match (true) {
                    $protected => null,
                    is_array($featured) && in_array((string) ($featured['id'] ?? ''), $images, true) => new ImageRef((string) $featured['id'], self::text($featured['alt'] ?? null), (bool) ($featured['decorative'] ?? false), ...$this->media->sizeOf((string) $featured['id']), colour: $this->media->colourOf((string) $featured['id'])),
                    // An outside picture, while an import copies its file (#716).
                    default => MediaField::outside($featured),
                },
                type: (string) $row->type,
                fieldViews: $views[(string) $id] ?? [],
                // From the revision's stored word count, as the article's is; a protected item's length is no more shown than its words.
                readingMinutes: $protected ? null : ReadingTime::minutes((int) $row->word_count),
                tags: $tags[(string) $id] ?? [],
                opening: $protected ? null : fn (): ?string => $opening->of((string) $id),
                updated: $updated === null ? null : SiteDates::forView($updated),
                updatedText: $updated === null ? null : SiteDates::show($updated, $this->language->of($row->language)),
            );
        }

        // Every list of a page is made here, so a later one can leave these out (issues 1413 and 1910).
        app(ShownItems::class)->add(...array_map(strval(...), array_keys($items)));

        return $items;
    }

    /**
     * Each item's credits as pages show them, by content ID, in order, read
     * in one statement (Credits::shown()): a name, the address of their
     * articles in the item's language, and their bio, or null. An item that
     * credits no one has none.
     *
     * @param  array<string, string|null>  $languages  each item's stored language, by content ID
     *
     * @return array<string, list<Person>>
     */
    private function authorsOf(array $languages): array
    {
        $shown = app(Credits::class)->shown(array_map(strval(...), array_keys($languages)));
        // Every credited account's picture in one read, not one per item.
        $pictures = $this->picturesOf(array_merge(...array_values($shown) ?: [[]]));
        $authors = [];

        foreach ($shown as $id => $credits) {
            $authors[$id] = $this->people($credits, $pictures, $languages[$id] ?? null);
        }

        return $authors;
    }

    /**
     * Credits::shown()'s rows for one item as pages show them, each at the
     * address of their articles in the item's language, which lists that item
     * at least (issue 1992).
     *
     * @param  list<object{kind: string, id: string, name: string, slug: string, bio: string|null, path: string|null}>  $shown
     * @param  array<int, array{url: string, alt: string}>|null  $pictures  each account's picture, when the caller already read them; read here when null
     * @param  string|null  $language  the stored language of what credits them; null is the default
     *
     * @return list<Person>
     */
    public function people(array $shown, ?array $pictures = null, ?string $language = null): array
    {
        $pictures ??= $this->picturesOf($shown);
        // So the first question about what any of them shows of themselves answers for them all.
        app(PublicProfiles::class)->named(...array_map(fn (object $person): int => (int) $person->id, array_values(array_filter($shown, fn (object $person): bool => $person->kind === Credit::ACCOUNT))));

        return array_map(fn (object $person): Person => new Person(
            $person->name,
            $person->path === null ? '' : Addresses::toUrl(self::prefixed($language, $person->path)),
            $person->bio,
            $person->kind === Credit::ACCOUNT ? ($pictures[(int) $person->id] ?? null) : null,
            $person->kind === Credit::ACCOUNT ? (int) $person->id : null,
        ), $shown);
    }

    /**
     * The pictures of the accounts among these credits, by account ID; a person with no account has none.
     *
     * @param  list<object{kind: string, id: string, name: string}>  $shown
     *
     * @return array<int, array{url: string, alt: string}>
     */
    private function picturesOf(array $shown): array
    {
        $names = [];

        foreach ($shown as $person) {
            if ($person->kind === 'user') {
                $names[(int) $person->id] = (string) $person->name;
            }
        }

        return app(PeoplePictures::class)->for($names);
    }

    /**
     * Links to these terms, keyed by ID, each at its address.
     *
     * @param  list<string>  $ids
     *
     * @return array<string, TermLink>
     */
    public function termLinks(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        app(RenderRecord::class)->tag(...array_map(PageTags::term(...), $ids));

        $paths = DB::table('paths')->where('target_type', 'term')->whereIn('target_id', $ids)->where('is_current', true)->pluck('path', 'target_id');
        $links = [];

        foreach (DB::table('terms')->whereIn('id', $ids)->get(['id', 'name', 'taxonomy', 'parent_id']) as $term) {
            $path = $paths[$term->id] ?? null;
            $links[(string) $term->id] = PublishedCounts::link((string) $term->id, (string) $term->name, $path === null ? '' : Addresses::toUrl((string) $path), (string) $term->taxonomy, $term->parent_id === null);
        }

        return $links;
    }

    /**
     * The first hierarchical taxonomy a type uses, whose first term is its items' kicker.
     */
    public function kickerTaxonomy(string $type): ?string
    {
        return PrimaryCategory::taxonomyFor($type);
    }

    /**
     * The flat taxonomies a type uses, whose terms are its items' tags.
     *
     * @return list<string>
     */
    public function flatTaxonomies(string $type): array
    {
        return array_values(array_map(fn (Taxonomy $taxonomy): string => $taxonomy->key, array_filter($this->taxonomies->forType($type), fn (Taxonomy $taxonomy): bool => ! $taxonomy->hierarchical)));
    }

    /**
     * The published, live items of these types. One type is compared with
     * `=`, as it always was, so a listing of one type keeps the plans its
     * indexes were built for; several with IN; none matches nothing.
     *
     * @param  list<string>  $types
     */
    public static function archive(array $types): Builder
    {
        $items = DB::table('contents');

        if (count($types) === 1) {
            $items->where('contents.type', $types[0]);
        } else {
            $items->whereIn('contents.type', $types);
        }

        return $items
            ->where('contents.status', 'published')
            ->whereNull('contents.deleted_at')
            ->where('contents.published_at', '<=', now())
            // Private items are read in the admin, never here (I-1700).
            ->where('contents.visibility', '<>', 'private');
    }

    /**
     * Whether a term of this taxonomy is counted from the items its archive
     * lists rather than from term_counts (I-3360): a taxonomy that isn't
     * translated files every language's items under one term, and
     * term_counts counts them all, while its archive lists the default's.
     */
    public static function countsInDefault(string $taxonomy): bool
    {
        $languages = app(SiteLanguages::class);

        return $languages->isMultilingual() && ! $languages->translatesTaxonomy($taxonomy);
    }

    /**
     * Each term's live public items of these types in the default language,
     * as its archive lists them, by term ID; one statement.
     *
     * @param  list<string>  $termIds
     * @param  list<string>  $types
     *
     * @return array<string, int>
     */
    public static function listedInDefault(array $termIds, array $types): array
    {
        if ($termIds === [] || $types === []) {
            return [];
        }

        return self::archive($types)
            ->whereNull('contents.language')
            ->join('content_terms', 'content_terms.content_id', '=', 'contents.id')
            ->where('content_terms.scope', 'published')
            ->whereIn('content_terms.term_id', $termIds)
            ->groupBy('content_terms.term_id')
            ->selectRaw('content_terms.term_id, COUNT(*) AS listed')
            ->pluck('listed', 'term_id')
            ->map(fn (mixed $listed): int => (int) $listed)
            ->all();
    }

    /**
     * These items narrowed to one language's (D1): the default's are those
     * with no language, another's those with its tag. While the site has one
     * language every item is the default's, since a language is removed only
     * once it holds none, so the default's list is left as it was and keeps
     * the plans its indexes were built for.
     */
    public static function inLanguage(Builder $items, ?string $language): Builder
    {
        if ($language !== null) {
            return $items->where('contents.language', $language);
        }

        return app(SiteLanguages::class)->isMultilingual() ? $items->whereNull('contents.language') : $items;
    }

    /**
     * A path after a language's prefix; the default language's path as it is.
     */
    public static function prefixed(?string $language, string $path): string
    {
        if ($language === null) {
            return $path;
        }

        $prefix = app(SiteLanguages::class)->prefix($language);

        return $path === '' ? $prefix : $prefix.'/'.$path;
    }

    /**
     * How many of a listing's items there are: the stored count while the
     * site has one language, which holds every item, else counted (D1).
     * Whether the number is exact comes with it: a count stops at the
     * deepest page served, and says so by not being exact.
     *
     * @param  list<string>  $types
     *
     * @return array{0: int, 1: bool}
     */
    private function count(Builder $items, array $types, ?string $language, int $authorId = 0): array
    {
        if ($language === null && ! app(SiteLanguages::class)->isMultilingual()) {
            return [ContentCounts::published($types, $authorId), true];
        }

        return $this->capped($items);
    }

    /**
     * Each item's tags, the published terms in its type's flat taxonomies in their order, by content ID, read in one statement for all the items; a protected item's are shown as its title is.
     *
     * @param  array<string, object>  $rows
     *
     * @return array<string, list<TermLink>>
     */
    private function tagsOf(array $rows): array
    {
        $flat = [];

        foreach ($rows as $id => $row) {
            $flat[$id] = $this->flatTaxonomies((string) $row->type);
        }

        $taxonomies = array_values(array_unique(array_merge(...array_values($flat) ?: [[]])));

        if ($taxonomies === []) {
            return [];
        }

        $tags = [];

        foreach (DB::table('content_terms')
            ->join('terms', 'terms.id', '=', 'content_terms.term_id')
            ->leftJoin('paths', fn ($join) => $join->on('paths.target_id', '=', DB::raw('terms.id::text'))->where('paths.target_type', 'term')->where('paths.is_current', true))
            ->whereIn('content_terms.content_id', array_keys($rows))
            ->where('content_terms.scope', 'published')
            ->whereIn('terms.taxonomy', $taxonomies)
            ->orderBy('content_terms.position')
            ->get(['content_terms.content_id', 'terms.id', 'terms.name', 'terms.taxonomy', 'paths.path']) as $term) {
            if (! in_array($term->taxonomy, $flat[$term->content_id] ?? [], true)) {
                continue;
            }

            app(RenderRecord::class)->tag(PageTags::term((string) $term->id));
            $tags[(string) $term->content_id][] = PublishedCounts::link((string) $term->id, (string) $term->name, $term->path === null ? '' : Addresses::toUrl((string) $term->path), (string) $term->taxonomy);
        }

        return $tags;
    }

    /**
     * How many of these items there are, counted no further than the deepest
     * page served, and whether that is the whole of them.
     *
     * @return array{0: int, 1: bool}
     */
    private function capped(Builder $items): array
    {
        $most = PathResolver::LAST_PAGE * $this->perPage();
        $count = self::countUpTo($items, $most);

        return [$count, $count < $most];
    }

    /**
     * One page of these items, newest first, by offset; never past page 1,000, which PathResolver refuses.
     *
     * @return list<ListingItem>
     */
    private function page(Builder $items, int $page, string $list = 'archives'): array
    {
        $perPage = $this->perPage();

        return $this->items(ListSorts::order($items, $list)
            ->offset(($page - 1) * $perPage)->limit($perPage)
            ->pluck('contents.id')->map(fn (mixed $id): string => (string) $id)->all());
    }

    /**
     * Each item's kicker, its primary category (I-869): the chosen one while it is among its published terms in its type's first hierarchical taxonomy, else the first of those.
     *
     * @param  array<string, object>  $rows
     * @param  array<string, array<string, mixed>>  $fields  each item's published fields, by its ID
     *
     * @return array<string, TermLink>
     */
    private function kickers(array $rows, array $fields): array
    {
        $taxonomyOf = [];

        foreach ($rows as $id => $row) {
            $taxonomyOf[$id] = $this->kickerTaxonomy((string) $row->type);
        }

        $taxonomies = array_values(array_unique(array_filter($taxonomyOf)));

        if ($taxonomies === []) {
            return [];
        }

        $sections = [];

        foreach (DB::table('content_terms')
            ->join('terms', 'terms.id', '=', 'content_terms.term_id')
            ->whereIn('content_terms.content_id', array_keys($rows))
            ->where('content_terms.scope', 'published')
            ->whereIn('terms.taxonomy', $taxonomies)
            ->orderBy('content_terms.position')
            ->get(['content_terms.content_id', 'terms.id', 'terms.taxonomy']) as $term) {
            if ($term->taxonomy === $taxonomyOf[$term->content_id]) {
                $sections[(string) $term->content_id][] = (string) $term->id;
            }
        }

        $chosen = [];

        foreach ($sections as $id => $ids) {
            $pick = PrimaryCategory::pick($ids, $fields[$id][BuiltInFields::PRIMARY_CATEGORY] ?? null);

            if ($pick !== null) {
                $chosen[(string) $id] = $pick;
            }
        }

        $links = $this->termLinks(array_values(array_unique($chosen)));

        return array_filter(array_map(fn (string $termId): ?TermLink => $links[$termId] ?? null, $chosen));
    }

    /**
     * How many of these items there are, counted no further than $most: a
     * date's range can hold much of a site, and no page past the deepest one
     * served needs counting (1.6h), as search caps its total.
     */
    private static function countUpTo(Builder $items, int $most): int
    {
        return (int) DB::query()->fromSub($items->select('contents.id')->limit($most), 'counted')->count();
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
