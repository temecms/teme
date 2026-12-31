<?php

/**
 * Each redirect's state now, for the redirect list (I-857, I-858): a
 * statement for the rows, one for what answers their exact sources, one for
 * their items and one for their files, whatever their number.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Redirects\Queries;

use App\Domain\Addresses\AddressSettings;
use App\Domain\Addresses\Paths;
use App\Domain\Addresses\TypeArchives;
use App\Domain\Languages\SiteLanguages;
use App\Domain\Media\MediaCopies;
use App\Domain\Media\MediaUrls;
use App\Domain\Media\Models\Media;
use App\Domain\Redirects\RedirectState;
use App\Domain\Redirects\RedirectTarget;
use App\Domain\Types\ContentTypeRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

final readonly class RedirectStates
{
    public function __construct(private ContentTypeRegistry $types, private SiteLanguages $languages) {}

    /**
     * Returns each known redirect's state and its words, by ID; an unknown
     * ID is left out. A switched-off redirect is Off whatever else is true;
     * then a live page or old address at its source makes it wait; then its
     * item or file.
     *
     * @param  list<string>  $ids
     *
     * @return array<string, array{state: RedirectState, label: string}>
     */
    public function of(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $rows = DB::table('redirects')->whereIn('id', $ids)->get(['id', 'source', 'kind', 'enabled', 'target_kind', 'target']);
        $answered = $this->answered($rows->where('kind', 'exact')->pluck('source')->map(strval(...))->all());
        $items = $this->items($rows->where('target_kind', RedirectTarget::CONTENT)->pluck('target')->map(strval(...))->all());
        // Not files(): the architecture tests read that name as listing a folder.
        $files = $this->mediaStates($rows->where('target_kind', RedirectTarget::MEDIA)->pluck('target')->map(strval(...))->all());
        $states = [];

        foreach ($rows as $row) {
            [$state, $singular] = match (true) {
                ! (bool) $row->enabled => [RedirectState::Off, null],
                isset($answered[$row->source]) => [$answered[$row->source], null],
                $row->target_kind === RedirectTarget::CONTENT => $items[$row->target] ?? [RedirectState::ItemDeleted, null],
                $row->target_kind === RedirectTarget::MEDIA => [$files[$row->target] ?? RedirectState::FileDeleted, null],
                default => [RedirectState::On, null],
            };

            $states[(string) $row->id] = ['state' => $state, 'label' => $state->label($singular)];
        }

        return $states;
    }

    /**
     * Which of these exact sources the site answers itself, and how: a
     * current address whose item is live, a term's or an author's, with an
     * account or without, a date archive or a content type's own archive
     * page, makes a redirect wait for a page; an old address of those kinds
     * whose target has a current one readers can open, for that old address
     * (I-858). A kind a later release adds, which
     * Paths::KINDS doesn't list, or an account's row whose ID is no
     * account's (Paths::account()), is not found here, so a redirect there
     * answers.
     *
     * @param  list<string>  $sources
     *
     * @return array<string, RedirectState>
     */
    private function answered(array $sources): array
    {
        $answered = [];

        foreach ($sources as $source) {
            $rest = $this->withoutPrefix($source);

            // PathResolver answers a valid year, month or day, even with nothing in it.
            if (preg_match('#^(\d{4})(?:/(\d{2})(?:/(\d{2}))?)?$#', $rest, $date) === 1
                && (! isset($date[2]) || ((int) $date[2] >= 1 && (int) $date[2] <= 12))
                && (! isset($date[3]) || checkdate((int) $date[2], (int) $date[3], (int) $date[1]))) {
                $answered[$source] = RedirectState::WaitingForPage;
            }

            // An archive page has no row in the path table, and comes before an old address (issue 1554).
            // A language's home page has none either.
            if ($rest === '' || TypeArchives::at($rest) !== null) {
                $answered[$source] = RedirectState::WaitingForPage;
            }
        }

        if ($sources === []) {
            return $answered;
        }

        $rows = DB::table('paths as p')
            ->whereIn('p.path', $sources)
            // Whole in parentheses: a raw clause is added as written, and its OR would otherwise leave the path list behind.
            // A live row of each kind of Paths::KINDS that has one, by kind; an old row of any of them.
            // One placeholder per kind, written from the list, so a kind a later release adds joins it.
            ->whereRaw(sprintf(<<<'SQL'
                ((p.is_current AND (p.target_type = 'term' OR p.target_type = 'user' AND p.target_id ~ ? OR p.target_type = 'person' OR p.target_type = 'content' AND EXISTS (
                    SELECT 1 FROM contents c
                    WHERE c.id = p.target_id AND c.status = 'published' AND c.deleted_at IS NULL
                      AND c.published_revision_id IS NOT NULL AND c.published_at <= ?::timestamptz
                )))
                OR (NOT p.is_current AND p.target_type IN (%s) AND (p.target_type <> 'user' OR p.target_id ~ ?)))
                SQL, implode(', ', array_fill(0, count(Paths::KINDS), '?'))), [Paths::ACCOUNT_ID, CarbonImmutable::now()->format('Y-m-d H:i:s.uP'), ...Paths::KINDS, Paths::ACCOUNT_ID])
            ->select(['p.path', 'p.is_current', 'p.target_type', 'p.target_id'])
            ->selectRaw('(SELECT q.path FROM paths q WHERE NOT p.is_current AND q.target_type = p.target_type AND q.target_id = p.target_id AND q.is_current LIMIT 1) AS now_at')
            ->get();

        foreach ($rows as $row) {
            // Where it leads now: an archive page has no current row, only its setting (issue 1554).
            $leadsTo = $row->target_type === TypeArchives::TARGET ? TypeArchives::path((string) $row->target_id) : $row->now_at;

            if ((bool) $row->is_current) {
                $answered[(string) $row->path] = RedirectState::WaitingForPage;
            } elseif ($leadsTo !== null && ! $this->languages->isHiddenPath((string) $leadsTo)) {
                $answered[(string) $row->path] ??= RedirectState::WaitingForOldAddress;
            }
        }

        // Nothing answers in a hidden language, so a redirect from an address in one does (issue 1553).
        return array_filter($answered, fn (string|int $path): bool => ! $this->languages->isHiddenPath((string) $path), ARRAY_FILTER_USE_KEY);
    }

    /**
     * An address without the prefix of the language it is in, as
     * PathResolver reads one: '' for that language's own home page.
     */
    private function withoutPrefix(string $source): string
    {
        [$first, $rest] = [...explode('/', $source, 2), ''];

        return $this->languages->byPrefix($first) === null ? $source : $rest;
    }

    /**
     * Each of these items that still exists: On while it is live, waiting
     * for its language while that is hidden, else waiting for it, with its
     * type's singular.
     *
     * @param  list<string>  $ids
     *
     * @return array<string, array{0: RedirectState, 1: string|null}>
     */
    private function items(array $ids): array
    {
        $items = [];
        $now = CarbonImmutable::now();

        $settings = AddressSettings::current();
        $rows = DB::table('contents as c')
            // As text, as paths.target_id is, so the join reads its index rather than every address.
            ->leftJoin('paths as p', fn (JoinClause $join): JoinClause => $join->on('p.target_id', '=', DB::raw('c.id::text'))->where('p.target_type', RedirectTarget::CONTENT)->where('p.is_current', true))
            ->whereIn('c.id', $ids)
            ->get(['c.id', 'c.type', 'c.status', 'c.deleted_at', 'c.published_revision_id', 'c.published_at', 'p.path']);

        foreach ($rows as $row) {
            $live = $row->status === 'published' && $row->deleted_at === null && $row->published_revision_id !== null
                && $row->published_at !== null && CarbonImmutable::parse((string) $row->published_at)->lessThanOrEqualTo($now);
            $type = (string) $row->type;

            // The page chosen as the home page is at the site's own address, in no language's folder.
            $front = $settings->frontShows === AddressSettings::FRONT_PAGE && $settings->frontPageId === (string) $row->id;

            $items[(string) $row->id] = match (true) {
                ! $live => [RedirectState::WaitingForItem, $this->types->has($type) ? $this->types->get($type)->singular : null],
                ! $front && $this->languages->isHiddenPath((string) $row->path) => [RedirectState::WaitingForLanguage, null],
                default => [RedirectState::On, null],
            };
        }

        return $items;
    }

    /**
     * Each of these files that still exists: On while it has a public file,
     * else waiting for it.
     *
     * @param  list<string>  $ids
     *
     * @return array<string, RedirectState>
     */
    private function mediaStates(array $ids): array
    {
        $files = [];

        foreach (Media::withTrashed()->whereIn('id', $ids)->get() as $media) {
            $public = ! $media->trashed() && (! $media->isImage() || MediaUrls::largest(MediaCopies::forModel($media)) !== null);
            $files[$media->id] = $public ? RedirectState::On : RedirectState::WaitingForFile;
        }

        return $files;
    }
}
