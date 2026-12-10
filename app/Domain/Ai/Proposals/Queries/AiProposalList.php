<?php

/**
 * A person's own proposals for one plugin, grouped by the run that made
 * them, newest run first: those waiting, and those settled in the last seven
 * days, each run with its figures and the steps it took, and each waiting
 * proposal with what it would change set beside what the item holds now.
 * Nobody else's are ever read.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Proposals\Queries;

use App\Domain\Ai\Proposals\ProposalChecks;
use App\Domain\Ai\Proposals\ProposalState;
use App\Domain\Contents\Queries\RevisionAuthor;
use App\Domain\Fields\FieldRegistry;
use App\Domain\Types\ContentTypeRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class AiProposalList
{
    /** The days a settled proposal stays on the list. */
    public const int DAYS = 7;

    /** Past this many pairs of blocks, a change's blocks are matched by position. */
    public const int MOST_PAIRS = 250_000;

    /** Past this many pairs within one run of changed blocks, the run is matched by position. */
    public const int MOST_RUN_PAIRS = 2_500;

    /** The paragraphs of a new draft shown before it is made. */
    private const int PARAGRAPHS = 3;

    /**
     * @param  int  $mostPairs  the pairs of blocks past which a change's blocks are matched by position
     * @param  int  $mostRunPairs  the pairs within one run of blocks past which the run is matched by position
     */
    public function __construct(private readonly int $mostPairs = self::MOST_PAIRS, private readonly int $mostRunPairs = self::MOST_RUN_PAIRS) {}

    /**
     * Returns the person's proposals for the plugin by run, newest first, and how many wait.
     *
     * @return array{waiting: int, runs: list<array<string, mixed>>}
     */
    public function for(int $userId, string $plugin): array
    {
        $since = CarbonImmutable::now()->subDays(self::DAYS);

        $rows = DB::table('ai_proposals')
            ->where('user_id', $userId)
            ->where('plugin', $plugin)
            ->where(fn ($query) => $query->where('state', 'waiting')->orWhere('settled_at', '>=', $since->toDateTimeString()))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        if ($rows->isEmpty()) {
            return ['waiting' => 0, 'runs' => []];
        }

        $activities = DB::table('ai_activity')->whereIn('id', $rows->pluck('activity_id')->unique())->get()->keyBy('id');
        $calls = DB::table('ai_tool_calls')->whereIn('activity_id', $activities->keys())->orderBy('activity_id')->orderBy('position')->get()->groupBy('activity_id');
        $titles = $this->titles($rows->pluck('content_id')->merge($calls->flatten(1)->pluck('item_id'))->filter()->unique()->values()->all());
        $runs = [];

        foreach ($rows->groupBy('activity_id') as $activityId => $group) {
            $activity = $activities[$activityId] ?? null;

            if ($activity === null) {
                continue;
            }

            $steps = [];
            $made = [];

            foreach ($calls[$activityId] ?? [] as $call) {
                $steps[] = [
                    'position' => (int) $call->position,
                    'round' => (int) $call->round,
                    'tool' => (string) $call->tool,
                    'outcome' => (string) $call->outcome,
                    'refusal' => $call->refusal,
                    'count' => $call->count === null ? null : (int) $call->count,
                    'itemId' => $call->item_id === null ? null : (string) $call->item_id,
                    'itemTitle' => $call->item_id === null || $call->outcome === 'refused' ? null : ($titles[$call->item_id] ?? null),
                ];
            }

            foreach ($group as $row) {
                $made[] = $this->proposal($row, $titles);
            }

            $runs[] = [
                'id' => (string) $activityId,
                'createdAt' => CarbonImmutable::parse((string) $activity->created_at)->toIso8601String(),
                'rounds' => (int) $activity->rounds,
                'stop' => $activity->stop,
                'costMicrounits' => $activity->cost_microunits === null ? null : (int) $activity->cost_microunits,
                'calls' => $steps,
                'proposals' => $made,
            ];
        }

        return [
            'waiting' => $rows->where('state', 'waiting')->count(),
            'runs' => $runs,
        ];
    }

    /**
     * Whether the proposal is this person's own.
     */
    public function owns(int $userId, string $proposalId): bool
    {
        return DB::table('ai_proposals')->where('id', $proposalId)->where('user_id', $userId)->exists();
    }

    /**
     * @param  array<string, string>  $titles
     *
     * @return array<string, mixed>
     */
    private function proposal(object $row, array $titles): array
    {
        $summary = (array) json_decode((string) $row->summary, true);
        $waiting = $row->state === ProposalState::Waiting->value;
        $changes = $row->changes === null ? null : (array) json_decode((string) $row->changes, true);
        // Saved since it was proposed: using it would settle it as out of date.
        $current = $row->content_id === null || $row->kind !== 'change' ? null : DB::table('contents')->where('id', $row->content_id)->value('working_revision_id');
        $outOfDate = $waiting && $current !== null && $row->base_revision_id !== null && (string) $current !== (string) $row->base_revision_id;

        return [
            'id' => (string) $row->id,
            'kind' => (string) $row->kind,
            'state' => (string) $row->state,
            'contentType' => (string) $row->content_type,
            // The type's singular name in lower case, for "Open the page"; null when the type is gone.
            'contentLabel' => $this->label((string) $row->content_type),
            'contentId' => $row->content_id === null ? null : (string) $row->content_id,
            'title' => (string) ($summary['title'] ?? ''),
            'itemTitle' => $row->content_id === null ? null : ($titles[$row->content_id] ?? null),
            'parts' => array_values((array) ($summary['parts'] ?? [])),
            'words' => (int) ($summary['words'] ?? 0),
            'revisionId' => $row->revision_id === null ? null : (string) $row->revision_id,
            'baseRevisionId' => $row->base_revision_id === null ? null : (string) $row->base_revision_id,
            'createdAt' => CarbonImmutable::parse((string) $row->created_at)->toIso8601String(),
            'settledAt' => $row->settled_at === null ? null : CarbonImmutable::parse((string) $row->settled_at)->toIso8601String(),
            'undoneAt' => $row->undone_at === null ? null : CarbonImmutable::parse((string) $row->undone_at)->toIso8601String(),
            'expiresAt' => CarbonImmutable::parse((string) $row->expires_at)->toIso8601String(),
            // Only a waiting proposal still has its text to show.
            'view' => $waiting && $changes !== null ? $this->view($row, $changes) : null,
            'outOfDate' => $outOfDate,
            // Who saved the item since, for the out-of-date notice.
            'newer' => ($row->state === ProposalState::Stale->value || $outOfDate) && $row->content_id !== null ? $this->newer((string) $row->content_id) : null,
        ];
    }

    /**
     * A type's singular name in lower case, or null when no such type is registered.
     */
    private function label(string $type): ?string
    {
        $types = app(ContentTypeRegistry::class);

        return $types->has($type) ? mb_strtolower($types->get($type)->singular) : null;
    }

    /**
     * What a waiting proposal would change, beside what the item holds now.
     *
     * @param  array<string, mixed>  $changes
     *
     * @return array<string, mixed>
     */
    private function view(object $row, array $changes): array
    {
        $base = $row->base_revision_id === null ? null : DB::table('content_revisions')->where('id', $row->base_revision_id)->first(['title', 'fields', 'terms', 'document']);
        $handles = $this->handles((string) $row->content_type);
        $before = $base === null ? [] : (array) json_decode((string) $base->fields, true);
        $after = (array) ($changes['fields'] ?? []);
        $fields = [];

        foreach ($handles as $key => $handle) {
            if (($after[$key] ?? '') !== ($before[$key] ?? '') && is_string($after[$key] ?? null)) {
                $fields[$handle] = ['before' => (string) ($before[$key] ?? ''), 'after' => $after[$key]];
            }
        }

        $kept = $base === null ? [] : array_values((array) json_decode((string) $base->terms, true));
        $new = array_values((array) ($changes['terms'] ?? []));
        $names = DB::table('terms')->whereIn('id', [...$kept, ...$new])->pluck('name', 'id');
        $term = fn (string $id): array => ['id' => $id, 'name' => (string) ($names[$id] ?? $id)];

        return [
            'title' => $base !== null && (string) $base->title !== (string) ($changes['title'] ?? '') ? ['before' => (string) $base->title, 'after' => (string) ($changes['title'] ?? '')] : null,
            'fields' => $fields,
            'terms' => [
                'kept' => array_map($term, array_values(array_intersect($new, $kept))),
                'added' => array_map($term, array_values(array_diff($new, $kept))),
                'removed' => array_map($term, array_values(array_diff($kept, $new))),
            ],
            'paragraphs' => $this->paragraphs((array) ($changes['document'] ?? [])),
            'text' => $row->kind === 'change' && $base !== null ? $this->textChanges((array) json_decode((string) $base->document, true), (array) ($changes['document'] ?? [])) : [],
        ];
    }

    /**
     * The first paragraphs of the proposed text, as plain text.
     *
     * @param  array<mixed>  $document
     *
     * @return list<string>
     */
    private function paragraphs(array $document): array
    {
        $paragraphs = [];

        foreach ((array) ($document['content'] ?? []) as $block) {
            if (! is_array($block) || ($block['type'] ?? null) !== 'paragraph') {
                continue;
            }

            $text = trim(implode('', array_map(fn ($node): string => is_array($node) ? (string) ($node['text'] ?? '') : '', (array) ($block['content'] ?? []))));

            if ($text !== '') {
                $paragraphs[] = mb_substr($text, 0, 600);
            }

            if (count($paragraphs) === self::PARAGRAPHS) {
                break;
            }
        }

        return $paragraphs;
    }

    /**
     * What a change would do to the item's blocks, beside what it holds: the
     * blocks that differ, in order, found by their longest common run so one
     * block added or taken away does not move the rest. A block with words
     * gives its words now and as proposed ('' where it is added or taken
     * away); any other block, or a change of formatting alone, gives a short
     * note instead.
     *
     * @param  array<mixed>  $before  the item's document
     * @param  array<mixed>  $after  the document the change would save
     *
     * @return list<array{before: string, after: string, note: string|null}>
     */
    private function textChanges(array $before, array $after): array
    {
        $old = $this->blocks($before);
        $new = $this->blocks($after);

        if ($old === [] && $new === []) {
            return [];
        }

        // The runs of blocks between common ones: those taken away, and those added.
        $runs = [];
        $removed = [];
        $added = [];

        $rows = count($old);
        $columns = count($new);

        // Past this many pairs the blocks are matched by position instead.
        if ($rows * $columns > $this->mostPairs) {
            return $this->runChanges($old, $new, true);
        }

        // common[i][j]: the longest common run of old from i and new from j.
        $common = array_fill(0, $rows + 1, array_fill(0, $columns + 1, 0));

        for ($i = $rows - 1; $i >= 0; $i--) {
            for ($j = $columns - 1; $j >= 0; $j--) {
                $common[$i][$j] = $old[$i]['sig'] === $new[$j]['sig']
                    ? $common[$i + 1][$j + 1] + 1
                    : max($common[$i + 1][$j], $common[$i][$j + 1]);
            }
        }

        $i = 0;
        $j = 0;

        while ($i < $rows && $j < $columns) {
            if ($old[$i]['sig'] === $new[$j]['sig']) {
                $runs[] = [$removed, $added];
                $removed = [];
                $added = [];
                $i++;
                $j++;
            } elseif ($common[$i + 1][$j] >= $common[$i][$j + 1]) {
                $removed[] = $old[$i++];
            } else {
                $added[] = $new[$j++];
            }
        }

        array_push($removed, ...array_slice($old, $i));
        array_push($added, ...array_slice($new, $j));
        $runs[] = [$removed, $added];

        return array_merge(...array_map(fn (array $run): array => $this->runChanges($run[0], $run[1]), $runs));
    }

    /**
     * What a run of blocks between two common ones shows: each block taken
     * away is paired with the added block it shares most words with (best
     * pairs first), and the rest are shown as removed or added. By position
     * when asked, or when the run has too many pairs to score.
     *
     * @param  list<array{sig: string, type: string, text: string}>  $removed
     * @param  list<array{sig: string, type: string, text: string}>  $added
     *
     * @return list<array{before: string, after: string, note: string|null}>
     */
    private function runChanges(array $removed, array $added, bool $byPosition = false): array
    {
        if ($removed === [] && $added === []) {
            return [];
        }

        $partner = [];
        $taken = [];

        if ($byPosition || count($removed) * count($added) > $this->mostRunPairs) {
            foreach (range(0, min(count($removed), count($added)) - 1) as $i) {
                $partner[$i] = $i;
                $taken[$i] = true;
            }
        } else {
            // Each block's distinct words, found once.
            $was = array_map($this->wordSet(...), $removed);
            $now = array_map($this->wordSet(...), $added);
            $scores = [];

            foreach ($removed as $i => $one) {
                foreach ($added as $j => $two) {
                    $score = $one['text'] === '' || $two['text'] === ''
                        ? ($one['text'] === $two['text'] && $one['type'] === $two['type'] ? 1 : 0)
                        : count(array_intersect_key($was[$i], $now[$j]));

                    if ($score > 0) {
                        $scores[] = [$score, $i, $j];
                    }
                }
            }

            // Best first; ties go to the earlier blocks.
            usort($scores, fn (array $a, array $b): int => [$b[0], $a[1], $a[2]] <=> [$a[0], $b[1], $b[2]]);

            foreach ($scores as [, $i, $j]) {
                if (! isset($partner[$i]) && ! isset($taken[$j])) {
                    $partner[$i] = $j;
                    $taken[$j] = true;
                }
            }
        }

        $changes = [];
        $next = 0;

        foreach ($removed as $i => $was) {
            if (! isset($partner[$i])) {
                array_push($changes, ...$this->blockChange($was, null));

                continue;
            }

            // Blocks added before its partner come first.
            for (; $next < $partner[$i]; $next++) {
                if (! isset($taken[$next])) {
                    array_push($changes, ...$this->blockChange(null, $added[$next]));
                }
            }

            array_push($changes, ...$this->blockChange($was, $added[$partner[$i]]));
            $next = max($next, $partner[$i] + 1);
        }

        for (; $next < count($added); $next++) {
            if (! isset($taken[$next])) {
                array_push($changes, ...$this->blockChange(null, $added[$next]));
            }
        }

        return $changes;
    }

    /**
     * The distinct words of a block, as keys.
     *
     * @param  array{sig: string, type: string, text: string}  $block
     *
     * @return array<string, true>
     */
    private function wordSet(array $block): array
    {
        preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower($block['text']), $found);

        return array_fill_keys($found[0], true);
    }

    /**
     * What one block, or the block that took its place, shows.
     *
     * @param  array{sig: string, type: string, text: string}|null  $was
     * @param  array{sig: string, type: string, text: string}|null  $now
     *
     * @return list<array{before: string, after: string, note: string|null}>
     */
    private function blockChange(?array $was, ?array $now): array
    {
        if ($was !== null && $now !== null && $was['sig'] === $now['sig']) {
            return [];
        }

        if ($was !== null && $now !== null && $was['type'] === $now['type'] && ($was['text'] === '') === ($now['text'] === '')) {
            if ($was['text'] === '') {
                return [['before' => '', 'after' => '', 'note' => __(':block is changed', ['block' => $this->blockName($now['type'])])]];
            }

            return [$was['text'] === $now['text']
                ? ['before' => '', 'after' => '', 'note' => __('Formatting changes')]
                : ['before' => $was['text'], 'after' => $now['text'], 'note' => null]];
        }

        $changes = [];

        if ($was !== null) {
            $changes[] = $was['text'] !== ''
                ? ['before' => $was['text'], 'after' => '', 'note' => null]
                : ['before' => '', 'after' => '', 'note' => __(':block is removed', ['block' => $this->blockName($was['type'])])];
        }

        if ($now !== null) {
            $changes[] = $now['text'] !== ''
                ? ['before' => '', 'after' => $now['text'], 'note' => null]
                : ['before' => '', 'after' => '', 'note' => __(':block is added', ['block' => $this->blockName($now['type'])])];
        }

        return $changes;
    }

    /**
     * What a block with no words is called in a note.
     */
    private function blockName(string $type): string
    {
        return $type === 'image' ? __('An image') : __('A block');
    }

    /**
     * A document's blocks, in order: what makes each one the same as another,
     * its kind, and its words as plain text. Empty paragraphs and headings
     * are left out.
     *
     * @param  array<mixed>  $document
     *
     * @return list<array{sig: string, type: string, text: string}>
     */
    private function blocks(array $document): array
    {
        $blocks = [];

        foreach ((array) ($document['content'] ?? []) as $block) {
            if (! is_array($block)) {
                continue;
            }

            $type = (string) ($block['type'] ?? '');
            $text = trim($this->words($block));

            if ($text === '' && in_array($type, ['paragraph', 'heading'], true)) {
                continue;
            }

            $blocks[] = ['sig' => (string) json_encode($block), 'type' => $type, 'text' => $text];
        }

        return $blocks;
    }

    /**
     * All the text under a node, joined, with a space between blocks and at breaks.
     *
     * @param  array<mixed>  $node
     */
    private function words(array $node): string
    {
        if (($node['type'] ?? '') === 'hardBreak') {
            return ' ';
        }

        $text = (string) ($node['text'] ?? '');
        $children = array_filter((array) ($node['content'] ?? []), 'is_array');
        $inline = array_filter($children, fn (array $child): bool => isset($child['text']) || ($child['type'] ?? '') === 'hardBreak');

        // A node of inline pieces runs them together; one of blocks (a list, an item) keeps them apart.
        $parts = array_map(fn (array $child): string => $this->words($child), array_values($children));
        $text .= count($inline) === count($children) ? implode('', $parts) : implode(' ', array_filter($parts, fn (string $part): bool => trim($part) !== ''));

        return $text;
    }

    /**
     * The proposable fields' keys and handles for a type.
     *
     * @return array<string, string>
     */
    private function handles(string $type): array
    {
        $handles = [];

        foreach (app(FieldRegistry::class)->forType($type) as $field) {
            if (in_array($field->handle, ProposalChecks::FIELDS, true)) {
                $handles[$field->key] = $field->handle;
            }
        }

        return $handles;
    }

    /**
     * Who last saved the item and when, from its working revision.
     *
     * @return array{name: string, at: string}|null
     */
    private function newer(string $contentId): ?array
    {
        return RevisionAuthor::of(DB::table('contents')->where('id', $contentId)->value('working_revision_id'));
    }

    /**
     * Titles of items, by id.
     *
     * @param  list<string>  $ids
     *
     * @return array<string, string>
     */
    private function titles(array $ids): array
    {
        return $ids === [] ? [] : DB::table('contents')->whereIn('id', $ids)->pluck('title', 'id')->map(fn ($title): string => (string) $title)->all();
    }
}
