import { formatCost } from '@/lib/ai-cost';
import { __ } from '@/lib/i18n';
import type { ProposalRun, ProposalState, RunStep } from '@/types/ai-proposals';

/** The word and the tone of a proposal's state. */
export function stateOf(state: ProposalState): {
    label: string;
    tone: 'info' | 'ok' | 'neutral' | 'warn' | 'danger';
} {
    switch (state) {
        case 'waiting':
            return { label: __('Waiting for you'), tone: 'info' };
        case 'used':
            return { label: __('Used'), tone: 'ok' };
        case 'discarded':
            return { label: __('Discarded'), tone: 'neutral' };
        case 'stale':
            return { label: __('Out of date'), tone: 'warn' };
        case 'denied':
            return { label: __('Not permitted'), tone: 'danger' };
        case 'expired':
            return { label: __('Expired'), tone: 'neutral' };
    }
}

/** What a tool's refusal means, in a sentence for the person. */
export function refusalSentence(refusal: RunStep['refusal']): string {
    switch (refusal) {
        case 'not-allowed':
            return __('You aren’t allowed to do that, so it wasn’t done.');
        case 'not-found':
            return __('It wasn’t there to find.');
        case 'limit':
            return __('It had asked for as many as one run may.');
        default:
            return __('What it asked for wasn’t accepted.');
    }
}

/** One step of a run, in a sentence a person reads. */
export function stepSentence(step: RunStep): string {
    const item =
        step.itemTitle !== null && step.itemTitle !== ''
            ? step.itemTitle
            : null;

    if (step.outcome === 'refused') {
        return refusalSentence(step.refusal);
    }

    switch (step.tool) {
        case 'content.search':
            return __('Searched your posts and pages: :count found.', {
                count: step.count ?? 0,
            });
        case 'content.read':
            return item === null
                ? __('Read a post or page.')
                : __('Read “:title”.', { title: item });
        case 'terms.list':
            return __('Looked through the categories and tags.');
        case 'content.propose_change':
            return item === null
                ? __('Proposed a change.')
                : __('Proposed a change to “:title”.', { title: item });
        case 'content.propose_draft':
            return __('Proposed a new draft.');
        default:
            return __('Used a tool.');
    }
}

/** A run's figures on one line: rounds, tools and what it cost. */
export function runFigures(run: ProposalRun): string {
    const parts = [
        run.rounds === 1
            ? __('1 round')
            : __(':count rounds', { count: run.rounds }),
        run.calls.length === 1
            ? __('1 tool')
            : __(':count tools', { count: run.calls.length }),
    ];

    if (run.costMicrounits !== null) {
        parts.push(formatCost(run.costMicrounits));
    }

    return parts.join(' · ');
}
