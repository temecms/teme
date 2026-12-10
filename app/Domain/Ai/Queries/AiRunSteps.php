<?php

/**
 * What a run with tools did, for Tools › AI activity: the figures of its
 * rounds and calls, the items it looked at and proposed for, and what became
 * of each proposal. Read from the figures the record keeps; no words of the
 * run are stored, so none are shown.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Queries;

use App\Domain\Ai\Agent\RunTools;
use App\Domain\Ai\Agent\ToolKind;
use App\Domain\Ai\Plugins\PluginSiteAiRuns;
use App\Domain\Ai\Proposals\Queries\ProposalPlaces;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class AiRunSteps
{
    public function __construct(private RunTools $tools, private ProposalPlaces $places) {}

    /**
     * Returns each run's summary by its row's id: its rounds and the most
     * it was held to, how it stopped, how many tools it called, up to two of the
     * items it read or proposed for, how many items it looked at, and a line
     * a proposal or refused proposal; with $full, every call in order and
     * where the person sees the proposals.
     *
     * @param  list<stdClass>  $rows  the activity rows of runs
     *
     * @return array<string, array<string, mixed>>
     */
    public function of(array $rows, bool $full): array
    {
        if ($rows === []) {
            return [];
        }

        $ids = array_map(fn (stdClass $row): string => (string) $row->id, $rows);
        $calls = DB::table('ai_tool_calls')->whereIn('activity_id', $ids)->orderBy('activity_id')->orderBy('position')->get()->groupBy('activity_id');
        $proposals = DB::table('ai_proposals')->whereIn('activity_id', $ids)->orderBy('created_at')->orderBy('id')->get()->groupBy('activity_id');
        $titles = $this->titles(collect($calls->flatten(1))->pluck('item_id')->merge(collect($proposals->flatten(1))->pluck('content_id'))->filter()->unique()->values()->all());
        $kinds = [];

        foreach ($this->tools->all() as $tool) {
            $kinds[$tool->id()] = $tool->kind();
        }

        $now = PluginSiteAiRuns::mostRounds();   // only for a row from before the limit was recorded
        $summary = [];

        foreach ($rows as $row) {
            $id = (string) $row->id;
            $made = [];

            foreach ($proposals[$id] ?? [] as $proposal) {
                $made[(string) $proposal->id] = $proposal;
            }

            $run = [];
            $items = [];
            $looked = [];
            $lines = [];

            foreach ($calls[$id] ?? [] as $call) {
                $kind = ($kinds[(string) $call->tool] ?? ToolKind::Reads) === ToolKind::Proposes ? 'proposes' : 'reads';

                if ($call->item_id !== null) {
                    $items[(string) $call->item_id] = true;
                }

                if ($call->item_id !== null && $call->tool === 'content.read' && $call->outcome === 'answered') {
                    $looked[(string) $call->item_id] = true;
                }

                if ($call->outcome === 'refused' && $kind === 'proposes') {
                    $lines[] = ['state' => 'refused', 'title' => $call->item_id === null ? null : ($titles[(string) $call->item_id] ?? null)];
                }

                if ($full) {
                    $proposal = $call->proposal_id === null ? null : ($made[(string) $call->proposal_id] ?? null);
                    $run[] = [
                        'position' => (int) $call->position,
                        'tool' => (string) $call->tool,
                        'kind' => $kind,
                        'round' => (int) $call->round,
                        'itemId' => $call->item_id === null ? null : (string) $call->item_id,
                        'itemTitle' => $call->item_id === null ? null : ($titles[(string) $call->item_id] ?? null),
                        'count' => $call->count === null ? null : (int) $call->count,
                        'outcome' => (string) $call->outcome,
                        'refusal' => $call->refusal,
                        'proposal' => $proposal === null ? null : $this->proposal($proposal, $titles),
                    ];
                }
            }

            foreach ($made as $proposal) {
                $lines[] = ['state' => (string) $proposal->state, 'title' => (string) (((array) json_decode((string) $proposal->summary, true))['title'] ?? '')];
            }

            $itemIds = array_keys($items);
            $summary[$id] = [
                'rounds' => (int) $row->rounds,
                'max' => $row->max_rounds === null ? $now : (int) $row->max_rounds,
                'stop' => $row->stop === null ? null : (string) $row->stop,
                'tools' => count($calls[$id] ?? []),
                'items' => array_map(fn (string $item): array => ['id' => $item, 'title' => $titles[$item] ?? null], array_slice($itemIds, 0, 2)),
                'moreItems' => max(0, count($itemIds) - 2),
                'looked' => count($looked),
                'lines' => $lines,
                ...($full ? ['calls' => $run, 'where' => $row->plugin === null ? null : $this->places->address((string) $row->plugin)] : []),
            ];
        }

        return $summary;
    }

    /**
     * A proposal as a call's row shows it: where it stands and what it became.
     *
     * @param  array<string, string>  $titles
     *
     * @return array<string, mixed>
     */
    private function proposal(stdClass $proposal, array $titles): array
    {
        $summary = (array) json_decode((string) $proposal->summary, true);

        return [
            'id' => (string) $proposal->id,
            'kind' => (string) $proposal->kind,
            'state' => (string) $proposal->state,
            'title' => (string) ($summary['title'] ?? ''),
            'contentId' => $proposal->content_id === null ? null : (string) $proposal->content_id,
            'madeTitle' => $proposal->kind === 'draft' && $proposal->content_id !== null ? ($titles[(string) $proposal->content_id] ?? (string) ($summary['title'] ?? '')) : null,
            'revisionId' => $proposal->revision_id === null ? null : (string) $proposal->revision_id,
        ];
    }

    /**
     * Titles of items now, by id.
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
