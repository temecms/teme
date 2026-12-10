/** What the server gives a person's proposals for one plugin (issue 976). */

export type ProposalState =
    | 'waiting'
    | 'used'
    | 'discarded'
    | 'stale'
    | 'denied'
    | 'expired';

export type ProposalTerm = { id: string; name: string };

/** What a waiting proposal would change, beside what the item holds now. */
export type ProposalView = {
    title: { before: string; after: string } | null;
    fields: Record<string, { before: string; after: string }>;
    terms: {
        kept: ProposalTerm[];
        added: ProposalTerm[];
        removed: ProposalTerm[];
    };
    paragraphs: string[];
    /** For a change: the blocks of text that differ, now and as proposed. */
    text: { before: string; after: string; note: string | null }[];
};

export type Proposal = {
    id: string;
    kind: 'draft' | 'change';
    state: ProposalState;
    contentType: string;
    contentLabel: string | null;
    contentId: string | null;
    title: string;
    itemTitle: string | null;
    parts: string[];
    words: number;
    revisionId: string | null;
    baseRevisionId: string | null;
    createdAt: string;
    settledAt: string | null;
    undoneAt: string | null;
    expiresAt: string;
    view: ProposalView | null;
    outOfDate: boolean;
    newer: { name: string; at: string } | null;
};

/** One step a run took, as a figure: which tool, in which round, for which item. */
export type RunStep = {
    position: number;
    round: number;
    tool: string;
    outcome: 'answered' | 'refused' | 'proposed';
    refusal: 'not-allowed' | 'not-found' | 'limit' | 'invalid' | null;
    count: number | null;
    itemId: string | null;
    itemTitle: string | null;
};

export type ProposalRun = {
    id: string;
    createdAt: string;
    rounds: number;
    stop: 'finished' | 'limit' | 'time' | 'budget' | null;
    costMicrounits: number | null;
    calls: RunStep[];
    proposals: Proposal[];
};

export type ProposalList = { waiting: number; runs: ProposalRun[] };
