import { Link } from '@inertiajs/react';
import type { CSSProperties, ReactNode } from 'react';
import { ScrollArea } from '@/components/ui/scroll-area';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetClose,
    SheetContent,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { StatusPill } from '@/components/ui/status-pill';
import { costWords, secondsWords, whenWords } from '@/lib/ai-cost';
import { refusalSentence, stateOf } from '@/components/ai/proposal-words';
import { __ } from '@/lib/i18n';
import { edit } from '@/routes/content';
import type { AiActivityRow, AiRunCall } from '@/types';

/** What each way a request ends says in the drawer, when its own words don't, looked up as it is drawn. */
function outcomeWords(key: string): string | undefined {
    const words: Record<string, string> = {
        suggested: __(
            'AI made a suggestion. It hasn’t been used or discarded.',
        ),
        applied: __('The suggestion was used.'),
        discarded: __('The suggestion was discarded.'),
        stale: __(
            'The text changed after the suggestion was made, so it wasn’t used.',
        ),
    };

    return words[key];
}

/** The drawer's two columns from the small breakpoint up. */
const FACTS = { '--facts-cols': '8rem 1fr' } as CSSProperties;

/**
 * How a request ended, as a status pill. The words carry the meaning; the
 * tone only helps.
 */
export function OutcomeBadge({
    outcome,
}: {
    outcome: AiActivityRow['outcome'];
}) {
    const tone =
        outcome.key === 'applied'
            ? 'ok'
            : outcome.key === 'failed' || outcome.key === 'refused'
              ? 'danger'
              : outcome.key === 'suggested'
                ? 'info'
                : 'neutral';

    return <StatusPill tone={tone}>{outcome.label}</StatusPill>;
}

/**
 * What a request was about: the item's title, a link while it can be opened,
 * and what kind it is beneath; or that it has gone.
 */
export function AiSubject({ subject }: { subject: AiActivityRow['subject'] }) {
    if (subject.state === 'gone') {
        return (
            <span className="text-ink-2">
                {subject.kind === 'media'
                    ? __('A deleted image')
                    : __('A deleted item')}
            </span>
        );
    }

    const title =
        subject.title === null || subject.title === ''
            ? __('Untitled')
            : subject.title;
    const openable = subject.kind === 'content' && subject.state === 'present';

    return (
        <>
            {openable ? (
                <Link
                    href={edit(subject.id)}
                    className="underline-offset-2 hover:underline"
                >
                    {title}
                </Link>
            ) : (
                title
            )}
            <span className="text-ink-2 text-caption block">
                {subject.state === 'trashed'
                    ? __(':kind, in the trash', { kind: subject.kindLabel })
                    : subject.kindLabel}
            </span>
        </>
    );
}

function Row({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div
            className="text-body grid gap-x-3 gap-y-1 sm:grid-cols-(--facts-cols)"
            style={FACTS}
        >
            <dt className="text-small text-ink-2">{label}</dt>
            <dd className="min-w-0 break-words">{children}</dd>
        </div>
    );
}

/** What a call came to, as a pill and, for a refusal, the sentence saying why. */
function CallOutcome({
    call,
    where,
}: {
    call: AiRunCall;
    where: string | null;
}) {
    if (call.outcome === 'refused') {
        return (
            <>
                <StatusPill tone="danger">{__('Refused')}</StatusPill>
                <span className="text-ink-2 text-caption block">
                    {refusalSentence(call.refusal)}
                </span>
            </>
        );
    }

    if (call.outcome === 'proposed' && call.proposal !== null) {
        const proposal = call.proposal;
        const state = stateOf(proposal.state);
        const label =
            proposal.state === 'waiting'
                ? __('Proposal waiting')
                : proposal.state === 'used'
                  ? __('Proposal used')
                  : state.label;

        return (
            <>
                <StatusPill tone={state.tone}>{label}</StatusPill>
                {proposal.state === 'waiting' && where !== null && (
                    <Link
                        href={where}
                        className="text-small block underline-offset-2 hover:underline"
                    >
                        {__('See where you decide')}
                    </Link>
                )}
                {proposal.state === 'used' && (
                    <span className="text-small block">
                        {proposal.kind === 'draft'
                            ? proposal.contentId !== null && (
                                  <Link
                                      href={edit(proposal.contentId)}
                                      className="underline-offset-2 hover:underline"
                                  >
                                      {__('Made the draft :title', {
                                          title:
                                              proposal.madeTitle ??
                                              proposal.title,
                                      })}
                                  </Link>
                              )
                            : proposal.contentId !== null && (
                                  <Link
                                      href={edit(proposal.contentId, {
                                          query: { history: 1 },
                                      })}
                                      className="underline-offset-2 hover:underline"
                                      data-test="ai-run-call-history"
                                  >
                                      {__('In the item’s history')}
                                  </Link>
                              )}
                    </span>
                )}
            </>
        );
    }

    return <StatusPill tone="ok">{__('Answered')}</StatusPill>;
}

/** The tools a run called, in order: figures only. */
function RunCalls({
    calls,
    where,
}: {
    calls: AiRunCall[];
    where: string | null;
}) {
    return (
        <section
            className="mt-4 grid gap-2"
            aria-labelledby="ai-run-calls"
            data-test="ai-run-calls"
        >
            <h3 id="ai-run-calls" className="text-body font-semibold">
                {__('Tools it called')}{' '}
                <span className="text-ink-2 font-normal">{calls.length}</span>
            </h3>
            <ol className="grid gap-2">
                {calls.map((call) => (
                    <li
                        key={call.position}
                        className="border-line grid gap-1 rounded-md border p-3"
                        data-test={`ai-run-call-${call.position}`}
                    >
                        <span className="flex flex-wrap items-center gap-2">
                            <span className="text-ink-2 text-small tabular-nums">
                                {call.position}
                            </span>
                            <span className="text-small font-mono">
                                {call.tool}
                            </span>
                            <StatusPill tone="neutral">
                                {call.kind === 'reads'
                                    ? __('Reads')
                                    : __('Proposes')}
                            </StatusPill>
                            <span className="text-ink-2 text-caption">
                                {__('Round :count', { count: call.round })}
                            </span>
                        </span>
                        {(call.itemId !== null || call.count !== null) && (
                            <span className="text-small">
                                {call.itemId !== null ? (
                                    <Link
                                        href={edit(call.itemId)}
                                        className="underline-offset-2 hover:underline"
                                    >
                                        {call.itemTitle === null ||
                                        call.itemTitle === ''
                                            ? __('Untitled')
                                            : call.itemTitle}
                                    </Link>
                                ) : (
                                    __(':count found', {
                                        count: call.count ?? 0,
                                    })
                                )}
                            </span>
                        )}
                        <span>
                            <CallOutcome call={call} where={where} />
                        </span>
                    </li>
                ))}
            </ol>
        </section>
    );
}

/**
 * One request in full, in a drawer the list or an address opens: how it
 * ended and why, what it was about, which model answered, the four token
 * counts, the time and the cost.
 */
export function AiActivityDetails({
    details,
    siteTimezone,
    onClose,
}: {
    details: AiActivityRow | null;
    siteTimezone: string;
    onClose: () => void;
}) {
    const cost =
        details === null
            ? null
            : costWords(details.costMicrounits, details.tokens);
    const failed =
        details !== null &&
        (details.outcome.key === 'failed' || details.outcome.key === 'refused');

    return (
        <Sheet
            open={details !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <SheetContent
                // The drawer's own title says what it is.
                aria-describedby={undefined}
                data-test="ai-activity-details"
            >
                {details && cost && (
                    <>
                        <SheetHeader>
                            <SheetTitle>
                                {details.run !== null && details.plugin !== null
                                    ? __(':plugin run', {
                                          plugin: details.plugin.label,
                                      })
                                    : __(':task request', {
                                          task: details.task.label,
                                      })}
                            </SheetTitle>
                        </SheetHeader>
                        <ScrollArea className="px-6 pb-4">
                            <dl className="grid gap-2">
                                <Row label={__('Result')}>
                                    <OutcomeBadge outcome={details.outcome} />
                                    <span className="mt-1 block">
                                        {failed
                                            ? __(':why Nothing was changed.', {
                                                  why: details.why ?? '',
                                              }).trim()
                                            : outcomeWords(details.outcome.key)}
                                    </span>
                                </Row>
                                <Row label={__('When')}>
                                    {whenWords(details.at, siteTimezone)}
                                </Row>
                                <Row label={__('Person')}>
                                    {details.person.name ?? (
                                        <span className="text-ink-2">
                                            {__('A removed person')}
                                        </span>
                                    )}
                                </Row>
                                <Row label={__('Task')}>
                                    {details.variant === null
                                        ? details.task.label
                                        : `${details.task.label} · ${details.variant.label}`}
                                </Row>
                                <Row label={__('On')}>
                                    <AiSubject subject={details.subject} />
                                </Row>
                                <Row label={__('Model')}>
                                    {details.model === null ? (
                                        <span className="text-ink-2">
                                            {__('None')}
                                        </span>
                                    ) : (
                                        <>
                                            <span className="text-small font-mono">
                                                {details.model}
                                            </span>
                                            {details.provider !== null && (
                                                <span className="text-ink-2 text-caption block">
                                                    {details.provider}
                                                </span>
                                            )}
                                        </>
                                    )}
                                </Row>
                                <Row label={__('Prompt')}>
                                    {__(':key, version :version', {
                                        key: details.prompt.key,
                                        version: details.prompt.version,
                                    })}
                                </Row>
                                <Row label={__('Tokens in')}>
                                    {details.tokens.input.toLocaleString()}
                                </Row>
                                <Row label={__('Tokens out')}>
                                    {details.tokens.output.toLocaleString()}
                                </Row>
                                <Row label={__('Read from the cache')}>
                                    {details.tokens.cacheRead.toLocaleString()}
                                </Row>
                                <Row label={__('Written to the cache')}>
                                    {details.tokens.cacheWrite.toLocaleString()}
                                </Row>
                                {details.searches > 0 && (
                                    <Row label={__('Web searches')}>
                                        {details.searches.toLocaleString()}
                                    </Row>
                                )}
                                {details.run !== null && (
                                    <Row label={__('Rounds')}>
                                        {__(':count of :max allowed', {
                                            count: details.run.rounds,
                                            max: details.run.max,
                                        })}
                                    </Row>
                                )}
                                <Row label={__('Time taken')}>
                                    {secondsWords(details.latencyMs)}
                                </Row>
                                <Row label={__('Cost')}>
                                    <span
                                        className={
                                            cost.known
                                                ? undefined
                                                : 'text-ink-2'
                                        }
                                    >
                                        {cost.text}
                                    </span>
                                    {details.run !== null && (
                                        <span className="text-ink-2 text-caption block">
                                            {__('All :count rounds together', {
                                                count: details.run.rounds,
                                            })}
                                        </span>
                                    )}
                                    {details.costMicrounits === null && (
                                        <span className="text-ink-2 text-caption block">
                                            {__(
                                                'No price is set for this model, so this request isn’t counted in the month’s spend.',
                                            )}
                                        </span>
                                    )}
                                </Row>
                                {details.altText && (
                                    <>
                                        <Row label={__('Alt text before')}>
                                            {details.altText.before ?? (
                                                <span className="text-ink-2">
                                                    {__('None')}
                                                </span>
                                            )}
                                            <span className="text-ink-2 text-caption block">
                                                {details.altText.before === null
                                                    ? __(
                                                          'The image had none. To put that back, clear its alt text in Media.',
                                                      )
                                                    : __(
                                                          'To put it back, copy it into the image’s alt text in Media.',
                                                      )}
                                            </span>
                                        </Row>
                                        <Row label={__('Alt text after')}>
                                            {details.altText.after}
                                        </Row>
                                    </>
                                )}
                            </dl>
                            {details.run?.calls !== undefined && (
                                <RunCalls
                                    calls={details.run.calls}
                                    where={details.run.where ?? null}
                                />
                            )}
                            <p className="text-ink-2 text-small mt-4">
                                {details.run === null
                                    ? __(
                                          'Teme keeps these figures, never the text sent or the answer.',
                                      )
                                    : __(
                                          'Teme keeps these figures, never what the assistant asked the tools for, what they answered, or the text sent.',
                                      )}
                            </p>
                        </ScrollArea>
                        <SheetFooter className="mt-auto flex-row border-t">
                            <SheetClose asChild>
                                <Button type="button" variant="outline">
                                    {__('Close')}
                                </Button>
                            </SheetClose>
                        </SheetFooter>
                    </>
                )}
            </SheetContent>
        </Sheet>
    );
}
