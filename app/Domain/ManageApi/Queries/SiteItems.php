<?php

/**
 * The site's items as an outside tool finds and reads them (issue 1880),
 * for the person it acts as: their drafts where they may edit the item, and
 * otherwise only what any reader sees of it. An item they may not read is
 * answered as one that doesn't exist. The theme's regions are never here:
 * they may hold the site's own code.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\ManageApi\Queries;

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Contents\Queries\ContentAbilities;
use App\Domain\Contents\Queries\RevisionHistory;
use App\Domain\Contents\Visibility;
use App\Domain\Languages\SiteLanguages;
use App\Domain\ManageApi\ApiAbility;
use App\Domain\ManageApi\ApiCaller;
use App\Domain\ManageApi\ApiItems;
use App\Domain\ManageApi\ItemParts;
use App\Domain\ManageApi\ManageApiProblem;
use App\Domain\ManageApi\ManageApiWords;
use App\Domain\People\Credit;
use App\Domain\People\Credits;
use App\Domain\Support\Queries\Cursor;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class SiteItems
{
    /** The most items one answer lists. */
    public const int MOST = 50;

    /** The states an item can be looked for in. */
    public const array STATUSES = ['draft', 'review', 'scheduled', 'published', 'trash'];

    public function __construct(private ItemParts $parts, private SiteLanguages $languages, private Credits $credits) {}

    /**
     * One page of the items that match, the last changed first, and the
     * cursor of the next while more follow. Words are looked for in titles.
     *
     * @param  array{type?: string, status?: string, search?: string, author?: int, term?: string, language?: string}  $wanted
     *
     * @return array{items: list<array<string, mixed>>, next: string|null}
     */
    public function find(ApiCaller $caller, array $wanted, int $limit = 20, ?string $after = null): array
    {
        $caller->need(ApiAbility::ContentRead);
        $person = self::person($caller);
        $limit = max(1, min(self::MOST, $limit));
        $types = $this->parts->types();

        if (isset($wanted['type'])) {
            $this->parts->requireType($wanted['type']);
            $types = array_values(array_intersect($types, [$wanted['type']]));
        }

        $items = DB::table('contents')
            ->leftJoin('users', 'users.id', '=', 'contents.author_id')
            ->where(function (Builder $any) use ($types, $person): void {
                $any->whereRaw('false');

                foreach ($types as $type) {
                    [$mayEdit, $bindings] = ContentAbilities::forUser($person, $type)->canEditSql('contents.author_id', (int) $person->id);
                    $any->orWhere(fn (Builder $own) => $own->where('contents.type', $type)
                        ->where(fn (Builder $seen) => $seen->whereRaw($mayEdit, $bindings)->orWhere(fn (Builder $public) => self::public($public))));
                }
            });

        ($wanted['status'] ?? null) === 'trash' ? $items->whereNotNull('contents.deleted_at') : $items->whereNull('contents.deleted_at');

        if (isset($wanted['status']) && $wanted['status'] !== 'trash') {
            $items->where('contents.status', $wanted['status']);
        }

        if (isset($wanted['search']) && trim($wanted['search']) !== '') {
            $items->where('contents.title', 'ilike', '%'.addcslashes(trim($wanted['search']), '%_\\').'%');
        }

        if (isset($wanted['author'])) {
            $items->where('contents.author_id', $wanted['author']);
        }

        if (isset($wanted['term'])) {
            $items->whereExists(fn (Builder $filed) => $filed->selectRaw('1')->from('content_terms')
                ->whereColumn('content_terms.content_id', 'contents.id')->where('content_terms.scope', 'working')->where('content_terms.term_id', $wanted['term']));
        }

        if (isset($wanted['language'])) {
            if (! $this->languages->has($wanted['language'])) {
                throw ManageApiProblem::invalid(['language' => __('language must be one of this site’s, from /languages.')]);
            }

            $stored = $this->languages->stored($wanted['language']);
            $stored === null ? $items->whereNull('contents.language') : $items->where('contents.language', $stored);
        }

        $from = Cursor::moment($after, 2);

        if ($after !== null && $after !== '' && $from === null) {
            throw ManageApiProblem::invalid(['after' => __('after must be the next value of the answer before.')]);
        }

        if ($from !== null) {
            $items->whereRaw('(contents.updated_at, contents.id) < (?::timestamptz, ?)', $from);
        }

        $rows = $items->orderByDesc('contents.updated_at')->orderByDesc('contents.id')->limit($limit + 1)
            ->get(['contents.id', 'contents.type', 'contents.title', 'contents.status', 'contents.deleted_at', 'contents.slug', 'contents.language', 'contents.author_id', 'contents.updated_at', 'contents.published_at', 'contents.scheduled_for', 'users.name as author']);
        $more = $rows->count() > $limit;
        $rows = $rows->take($limit);
        $last = $rows->last();

        return [
            'items' => $rows->map(fn (object $row): array => [
                'id' => (string) $row->id,
                'type' => (string) $row->type,
                'status' => $row->deleted_at === null ? (string) $row->status : 'trash',
                'title' => (string) $row->title,
                'slug' => (string) $row->slug,
                'language' => $this->languages->of($row->language),
                'author' => $row->author_id === null ? null : ['id' => (int) $row->author_id, 'name' => (string) $row->author],
                'updated_at' => self::moment($row->updated_at),
                'published_at' => self::moment($row->published_at),
                'scheduled_for' => self::moment($row->scheduled_for),
            ])->values()->all(),
            'next' => $more && $last !== null ? Cursor::encode([(string) $last->updated_at, (string) $last->id]) : null,
        ];
    }

    /**
     * One item whole: its working revision for someone who may edit it, else
     * what is live.
     *
     * @return array<string, mixed>
     */
    public function read(ApiCaller $caller, string $id): array
    {
        $caller->need(ApiAbility::ContentRead);
        [$content, $mayEdit] = $this->seen($caller, $id);
        $revision = ContentRevision::query()->findOrFail($mayEdit ? $content->working_revision_id : $content->published_revision_id);

        return [
            ...ApiItems::shape($content, $content->trashed() ? 'trash' : (string) $content->status),
            'title' => (string) $revision->title,
            'visibility' => $content->visibility->value,
            'language' => $this->languages->of($content->language),
            'author' => $content->author_id === null ? null : ['id' => (int) $content->author_id, 'name' => (string) User::query()->whereKey($content->author_id)->value('name')],
            // Everyone it credits, in order; a writer with no account has no ID here.
            'authors' => array_map(fn (object $one): array => [
                'id' => $one->kind === Credit::ACCOUNT ? (int) $one->id : null, 'name' => $one->name,
            ], $this->credits->shown([(string) $content->id])[(string) $content->id] ?? []),
            'translations' => $this->translations($caller, $content),
            // What a change is made from: sent back as based_on.
            'revision' => (string) $revision->id,
            'has_unpublished_changes' => $mayEdit && $content->published_revision_id !== null && $content->published_revision_id !== $content->working_revision_id,
            'may_edit' => $mayEdit,
            'updated_at' => self::moment($content->updated_at),
            'published_at' => self::moment($content->published_at),
            'scheduled_for' => self::moment($content->scheduled_for),
            ...$this->written($content, $revision),
        ];
    }

    /**
     * The item's versions in the site's other languages, those the caller's
     * person may see.
     *
     * @return list<array{id: string, language: string}>
     */
    private function translations(ApiCaller $caller, Content $content): array
    {
        if ($content->translation_group === null) {
            return [];
        }

        $found = [];

        foreach (Content::query()->where('translation_group', $content->translation_group)->whereKeyNot($content->id)->orderBy('language')->get(['id', 'language']) as $version) {
            try {
                $this->seen($caller, (string) $version->id);
                $found[] = ['id' => (string) $version->id, 'language' => $this->languages->of($version->language)];
            } catch (ManageApiProblem) {
                // Someone else's draft: left out, as from any list.
            }
        }

        return $found;
    }

    /**
     * The item's revisions, the newest first, 25 to an answer, and the
     * cursor of the older ones.
     *
     * @return array{revisions: list<array<string, mixed>>, next: string|null}
     */
    public function revisions(ApiCaller $caller, string $id, ?string $after = null): array
    {
        $caller->need(ApiAbility::ContentRead);
        [$content, $mayEdit] = $this->seen($caller, $id);
        $page = $mayEdit && ! $content->trashed() ? RevisionHistory::for((string) $content->id, self::person($caller), $after) : null;

        if ($page === null) {
            throw ManageApiProblem::notPermitted();
        }

        return [
            'revisions' => array_map(fn (array $row): array => [
                'id' => $row['id'],
                'kind' => $row['kind'],
                'author' => $row['author'],
                'words' => $row['wordCount'],
                'created_at' => $row['createdAt'],
                'is_published' => $row['isPublished'],
                'is_working' => $row['isWorking'],
            ], $page->rows),
            'next' => $page->older,
        ];
    }

    /**
     * One of the item's revisions whole.
     *
     * @return array<string, mixed>
     */
    public function revision(ApiCaller $caller, string $id, string $revisionId): array
    {
        $caller->need(ApiAbility::ContentRead);
        [$content, $mayEdit] = $this->seen($caller, $id);

        if (! $mayEdit) {
            throw ManageApiProblem::notPermitted();
        }

        $revision = ContentRevision::query()->where('content_id', $content->id)->find($revisionId);

        if ($revision === null) {
            throw ManageApiProblem::notFound(ManageApiWords::noRevision($revisionId));
        }

        return [
            'id' => (string) $revision->id,
            'item' => (string) $content->id,
            'title' => (string) $revision->title,
            'created_at' => self::moment($revision->created_at),
            'is_published' => $revision->id === $content->published_revision_id,
            'is_working' => $revision->id === $content->working_revision_id,
            ...$this->written($content, $revision),
        ];
    }

    /**
     * The item, and whether the caller's person may edit it; refused as
     * unknown when they may not even read it.
     *
     * @return array{0: Content, 1: bool}
     */
    public function seen(ApiCaller $caller, string $id): array
    {
        $content = Content::withTrashed()->find($id);

        if ($content !== null && in_array((string) $content->type, $this->parts->types(), true)) {
            $mayEdit = Gate::forUser(self::person($caller))->allows('update', $content);

            if ($mayEdit || DB::table('contents')->where('id', $content->id)->whereNull('deleted_at')->where(fn (Builder $public) => self::public($public))->exists()) {
                return [$content, $mayEdit];
            }
        }

        throw ManageApiProblem::notFound(ManageApiWords::noItem($id));
    }

    /** Narrows to what any reader of the site sees. */
    private static function public(Builder $items): Builder
    {
        return $items->where('contents.status', 'published')
            ->where('contents.visibility', Visibility::Public->value)
            ->whereNull('contents.deleted_at')
            ->where('contents.published_at', '<=', now());
    }

    /**
     * What a revision holds: its body, as a document and as plain text, its
     * terms by taxonomy and its fields by handle.
     *
     * @return array{body: array<mixed>, text: string, terms: array<string, list<array{id: string, name: string}>>|object, fields: array<string, mixed>|object}
     */
    private function written(Content $content, ContentRevision $revision): array
    {
        $ids = array_map(strval(...), (array) $revision->terms);
        $terms = [];
        $rows = $ids === [] ? collect() : DB::table('terms')->whereIn('id', $ids)->get(['id', 'name', 'taxonomy'])->keyBy('id');

        foreach ($ids as $id) {
            if ($rows->has($id)) {
                $terms[(string) $rows[$id]->taxonomy][] = ['id' => $id, 'name' => (string) $rows[$id]->name];
            }
        }

        $fields = $this->parts->byHandle((string) $content->type, (array) $revision->fields);

        return [
            'body' => (array) $revision->document,
            'text' => (string) $revision->plain_text,
            'terms' => $terms === [] ? (object) [] : $terms,
            'fields' => $fields === [] ? (object) [] : $fields,
        ];
    }

    private static function person(ApiCaller $caller): User
    {
        return $caller->person() ?? throw ManageApiProblem::unauthorized();
    }

    private static function moment(mixed $at): ?string
    {
        return $at === null ? null : CarbonImmutable::parse($at)->utc()->format('Y-m-d\TH:i:s\Z');
    }
}
