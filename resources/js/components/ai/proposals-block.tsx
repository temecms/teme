import { Link } from '@inertiajs/react';
import {
    ChevronDown,
    CircleCheck,
    CircleX,
    FileSearch,
    FilePlus2,
    FilePen,
    ListTree,
    Search,
    ShieldCheck,
} from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { ProposalCard } from '@/components/ai/proposal-card';
import { runFigures, stepSentence } from '@/components/ai/proposal-words';
import { send } from '@/components/editor/editor-http';
import { showToast } from '@/components/flash-toast';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { ErrorState } from '@/components/ui/error-state';
import { Notice } from '@/components/ui/notice';
import { Panel, PanelBody, PanelHeader } from '@/components/ui/panel';
import { Skeleton } from '@/components/ui/skeleton';
import { StatusPill } from '@/components/ui/status-pill';
import { formatDateTime } from '@/lib/dates';
import { __ } from '@/lib/i18n';
import { index as proposalsIndex, destroy, use } from '@/routes/ai/proposals';
import { index as activityIndex } from '@/routes/tools/ai-activity';
import { index as revisions, restore } from '@/routes/content/revisions';
import type {
    Proposal,
    ProposalList,
    ProposalRun,
    RunStep,
} from '@/types/ai-proposals';

/** How long a discard can be taken back before it is sent. */
const UNDO_MS = 8_000;

/** The icon a step of a run gets, by its tool. */
function StepIcon({ step }: { step: RunStep }) {
    if (step.outcome === 'refused') {
        return (
            <CircleX aria-hidden="true" className="text-danger-ink size-4" />
        );
    }

    const Icon =
        step.tool === 'content.search'
            ? Search
            : step.tool === 'content.read'
              ? FileSearch
              : step.tool === 'terms.list'
                ? ListTree
                : step.tool === 'content.propose_draft'
                  ? FilePlus2
                  : FilePen;

    return <Icon aria-hidden="true" className="text-ink-3 size-4" />;
}

/** What a run looked at: its figures, and each step as a sentence with the item it was about. */
function LookedAt({ run }: { run: ProposalRun }) {
    return (
        <Collapsible data-test="proposal-run-steps">
            <CollapsibleTrigger className="group text-small text-ink-2 focus-visible:outline-ring flex w-full items-center gap-2 rounded-md py-1 text-start font-medium outline-none focus-visible:outline-2">
                <ChevronDown
                    aria-hidden="true"
                    className="size-4 transition-transform group-data-[state=open]:rotate-180"
                />
                {__('What it looked at')}
                <span className="text-ink-3 font-normal">
                    {runFigures(run)}
                </span>
            </CollapsibleTrigger>
            <CollapsibleContent>
                <ol className="mt-2 grid gap-2">
                    {run.calls.map((step) => (
                        <li
                            key={step.position}
                            className="text-small flex items-start gap-2"
                            data-outcome={step.outcome}
                        >
                            <StepIcon step={step} />
                            <span>
                                {stepSentence(step)}
                                {step.itemId !== null &&
                                step.outcome !== 'refused' ? (
                                    <>
                                        {' '}
                                        <Link
                                            href={`/admin/content/${step.itemId}/edit`}
                                            className="text-accent-ink underline"
                                        >
                                            {__('Open')}
                                        </Link>
                                    </>
                                ) : null}
                            </span>
                        </li>
                    ))}
                </ol>
                <p className="text-small text-ink-3 mt-2 flex items-start gap-2">
                    <ShieldCheck aria-hidden="true" className="mt-1 size-3.5" />
                    <span>
                        {__(
                            'Each step ran as you, so it could only see and propose what you may.',
                        )}{' '}
                        <Link
                            href={activityIndex.url({ query: { runs: 1 } })}
                            className="text-accent-ink underline"
                            data-test="proposal-run-activity"
                        >
                            {__('See this run in AI activity')}
                        </Link>
                    </span>
                </p>
            </CollapsibleContent>
        </Collapsible>
    );
}

/**
 * Core's approval block (issue 976): a person's own proposals from one
 * plugin, newest run first. Each run says what it looked at, each proposal
 * is a card the person decides on. A plugin never draws it, so what the
 * person approves can't be made to say something else. Use writes through
 * the server at once, and Discard waits a few seconds so it can be taken back.
 */
export function ProposalsBlock({
    plugin,
}: {
    plugin: { code: string; name: string };
}) {
    const [data, setData] = useState<ProposalList | null>(null);
    const [failed, setFailed] = useState(false);
    const [hidden, setHidden] = useState(false);
    const [busy, setBusy] = useState<string | null>(null);
    const [pending, setPending] = useState<string[]>([]);
    const timers = useRef<Map<string, number>>(new Map());

    const load = useCallback(async () => {
        const answer = await send(
            proposalsIndex({ query: { plugin: plugin.code } }),
        );

        if (answer.status === 403) {
            setHidden(true);

            return;
        }

        if (answer.status !== 200) {
            setFailed(true);

            return;
        }

        setFailed(false);
        setData(answer.body as unknown as ProposalList);
    }, [plugin.code]);

    useEffect(() => {
        const running = timers.current;
        void load();

        // Leaving the page sends the discards still waiting, as they were meant.
        return () => {
            running.forEach((timer, id) => {
                window.clearTimeout(timer);
                void send(destroy(id));
            });
            running.clear();
        };
    }, [load]);

    if (hidden) {
        return null;
    }

    const undoUse = async (
        proposal: Proposal,
        contentId: string | null,
        revisionId: string | null,
    ) => {
        if (
            contentId === null ||
            revisionId === null ||
            proposal.baseRevisionId === null
        ) {
            return;
        }

        // Only while nothing else was saved since: the newest revision is still the one it wrote.
        const history = await send(revisions(contentId));
        const rows = Array.isArray(history.body.rows)
            ? (history.body.rows as { id: string }[])
            : [];

        if (rows[0]?.id !== revisionId) {
            showToast({
                type: 'error',
                message: __(
                    'This was saved again since, so it can’t be undone here.',
                ),
            });

            return;
        }

        const restored = await send(
            restore({ content: contentId, revision: proposal.baseRevisionId }),
        );

        showToast({
            type: restored.status < 400 ? 'success' : 'error',
            message:
                restored.status < 400
                    ? __('The change is undone.')
                    : __('The change couldn’t be undone.'),
        });
        await load();
    };

    const useIt = async (proposal: Proposal) => {
        setBusy(proposal.id);
        const answer = await send(use(proposal.id));
        setBusy(null);

        if (answer.status >= 400 && answer.status !== 409) {
            showToast({
                type: 'error',
                message:
                    typeof answer.body.message === 'string'
                        ? answer.body.message
                        : __('That couldn’t be used. Nothing was changed.'),
            });
            await load();

            return;
        }

        const state = answer.body.state;
        const contentId =
            typeof answer.body.contentId === 'string'
                ? answer.body.contentId
                : null;
        const revisionId =
            typeof answer.body.revisionId === 'string'
                ? answer.body.revisionId
                : null;

        if (state === 'used') {
            showToast({
                type: 'success',
                message:
                    proposal.kind === 'draft'
                        ? __('The draft is made.')
                        : __('The change is saved as a new revision.'),
                action:
                    proposal.kind === 'change'
                        ? {
                              label: __('Undo'),
                              onClick: () =>
                                  void undoUse(proposal, contentId, revisionId),
                          }
                        : undefined,
            });
        } else if (state === 'stale') {
            showToast({
                type: 'error',
                message: __('It was saved since, so nothing was changed.'),
            });
        } else if (state === 'denied') {
            showToast({
                type: 'error',
                message: __(
                    'You can no longer make this change, so nothing was changed.',
                ),
            });
        } else if (answer.status === 409) {
            showToast({
                type: 'error',
                message: __(
                    'That was already settled, so nothing was changed.',
                ),
            });
        } else {
            showToast({
                type: 'error',
                message: __('That had lapsed, so nothing was changed.'),
            });
        }

        await load();
    };

    const discard = (proposal: Proposal) => {
        setPending((now) => [...now, proposal.id]);
        const timer = window.setTimeout(async () => {
            timers.current.delete(proposal.id);
            await send(destroy(proposal.id));
            setPending((now) => now.filter((id) => id !== proposal.id));
            await load();
        }, UNDO_MS);

        timers.current.set(proposal.id, timer);
        showToast({
            type: 'success',
            message: __('Proposal discarded.'),
            action: {
                label: __('Undo'),
                onClick: () => {
                    window.clearTimeout(timers.current.get(proposal.id));
                    timers.current.delete(proposal.id);
                    setPending((now) => now.filter((id) => id !== proposal.id));
                },
            },
        });
    };

    return (
        <Panel data-test="proposals-block" aria-labelledby="proposals-heading">
            <PanelHeader>
                <h2 id="proposals-heading">{__('Proposals')}</h2>
                {data !== null && data.waiting > 0 ? (
                    <StatusPill tone="info" data-test="proposals-waiting">
                        {data.waiting === 1
                            ? __('1 waiting')
                            : __(':count waiting', { count: data.waiting })}
                    </StatusPill>
                ) : null}
            </PanelHeader>
            <PanelBody>
                {failed ? (
                    <ErrorState
                        message={__(
                            'Couldn’t show the proposals. Nothing was changed.',
                        )}
                        onRetry={() => void load()}
                        className="pt-2"
                    />
                ) : data === null ? (
                    <Skeleton
                        className="h-32 rounded-lg"
                        data-test="proposals-skeleton"
                    />
                ) : data.runs.length === 0 ? (
                    <p
                        className="text-small text-ink-3"
                        data-test="proposals-empty"
                    >
                        {__(
                            'Nothing is waiting. When :plugin asks AI to propose changes, they wait here for you to approve.',
                            { plugin: plugin.name },
                        )}
                    </p>
                ) : (
                    data.runs.map((run) => {
                        const shown = run.proposals.filter(
                            (one) => !pending.includes(one.id),
                        );

                        return (
                            <section
                                key={run.id}
                                className="grid gap-3"
                                data-test="proposal-run"
                                aria-label={__('Run at :time', {
                                    time: formatDateTime(run.createdAt),
                                })}
                            >
                                {run.stop === 'limit' ? (
                                    <Notice
                                        tone="warn"
                                        data-test="proposal-run-limit"
                                    >
                                        {__(
                                            'This run stopped at its limit of :count rounds. What it found so far is below.',
                                            { count: run.rounds },
                                        )}
                                    </Notice>
                                ) : null}
                                {run.stop === 'time' ? (
                                    <Notice
                                        tone="warn"
                                        data-test="proposal-run-time"
                                    >
                                        {__(
                                            'This run stopped because it ran out of time. What it found so far is below.',
                                        )}
                                    </Notice>
                                ) : null}
                                {run.stop === 'budget' ? (
                                    <Notice
                                        tone="warn"
                                        data-test="proposal-run-budget"
                                    >
                                        {__(
                                            'This run stopped because the budget ran out. What it found so far is below.',
                                        )}
                                    </Notice>
                                ) : null}
                                <LookedAt run={run} />
                                {shown.map((proposal) => (
                                    <ProposalCard
                                        key={proposal.id}
                                        proposal={proposal}
                                        plugin={plugin.name}
                                        busy={busy === proposal.id}
                                        onUse={() => void useIt(proposal)}
                                        onDiscard={() => discard(proposal)}
                                    />
                                ))}
                            </section>
                        );
                    })
                )}
                <p className="text-small text-ink-3 flex items-center gap-2">
                    <CircleCheck aria-hidden="true" className="size-3.5" />
                    {__(
                        'A proposal waits 7 days. Nothing changes until you use it.',
                    )}
                </p>
            </PanelBody>
        </Panel>
    );
}
