<?php

/**
 * A person's own proposals for one plugin, grouped by the run that made
 * them, newest run first: those waiting, and those settled in the last seven
 * days, each run with its figures and the steps it took, and each waiting
 * proposal with what it would change set beside what the item holds now.
 * Nobody else's are ever read.
 *
 * @package Teme
 * @since   next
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

    /** The paragraphs of a new draft shown before it is made. */
    private const int PARAGRAPHS = 3;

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
        $base = $row->base_revision_id === null ? null : DB::table('content_revisions')->where('id', $row->base_revision_id)->first(['title', 'fields', 'terms']);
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
