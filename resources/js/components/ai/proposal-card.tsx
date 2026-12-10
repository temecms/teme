import { Link } from '@inertiajs/react';
import { ExternalLink, Sparkles } from 'lucide-react';
import { wordDiff } from '@/components/ai/word-diff';
import { stateOf } from '@/components/ai/proposal-words';
import { Button } from '@/components/ui/button';
import { Notice } from '@/components/ui/notice';
import { PluginMark } from '@/components/ui/plugin-mark';
import { StatusPill } from '@/components/ui/status-pill';
import { formatDateTime } from '@/lib/dates';
import { __ } from '@/lib/i18n';
import { edit } from '@/routes/content';
import type { Proposal } from '@/types/ai-proposals';

/** A field's handle, as the person reads it. */
function fieldLabel(handle: string): string {
    return handle === 'excerpt'
        ? __('Excerpt')
        : handle === 'meta_description'
          ? __('Meta description')
          : handle;
}

/** The words a change adds and removes, the way the assistant shows a suggestion. */
function Diff({ before, after }: { before: string; after: string }) {
    const { removed, added } = wordDiff(before, after);

    return (
        <div className="grid gap-1">
            {before !== '' && (
                <p>
                    <span className="sr-only">{__('Now:')} </span>
                    {removed.map((part, index) =>
                        part.changed ? (
                            <del
                                key={index}
                                className="bg-danger-soft text-danger-ink line-through"
                            >
                                {part.text}
                            </del>
                        ) : (
                            <span key={index}>{part.text}</span>
                        ),
                    )}
                </p>
            )}
            <p>
                <span className="sr-only">{__('Proposed:')} </span>
                {added.map((part, index) =>
                    part.changed ? (
                        <ins
                            key={index}
                            className="bg-ok-soft text-ok-ink underline"
                        >
                            {part.text}
                        </ins>
                    ) : (
                        <span key={index}>{part.text}</span>
                    ),
                )}
            </p>
        </div>
    );
}

/**
 * One proposal (issue 976): what it is, who proposed it, its state, what it
 * would change set beside what the item holds, and Use, Discard and Open in
 * the editor while it waits. Drawn by core, so a plugin never draws what a
 * person approves.
 */
export function ProposalCard({
    proposal,
    plugin,
    busy,
    onUse,
    onDiscard,
}: {
    proposal: Proposal;
    plugin: string;
    busy: boolean;
    onUse: () => void;
    onDiscard: () => void;
}) {
    const state = stateOf(
        proposal.state === 'waiting' && proposal.outOfDate
            ? 'stale'
            : proposal.state,
    );
    const waiting = proposal.state === 'waiting';
    const draft = proposal.kind === 'draft';
    const title = draft
        ? proposal.title
        : (proposal.itemTitle ?? proposal.title);
    const view = proposal.view;
    const editor =
        proposal.contentId === null
            ? null
            : edit.url({ content: proposal.contentId });

    return (
        <article
            data-test="proposal"
            data-state={proposal.state}
            aria-label={title === '' ? __('Untitled') : title}
            className="bg-surface-2 grid gap-3 rounded-lg p-4"
        >
            <header className="flex flex-wrap items-center gap-2">
                <span className="text-small text-ink-2 font-medium">
                    {draft ? __('A new draft') : __('A change')}
                </span>
                <span className="text-small text-ink-3">
                    {__('proposed by')}
                </span>
                <PluginMark name={plugin} />
                <StatusPill
                    tone={state.tone}
                    className="ms-auto"
                    data-test="proposal-state"
                >
                    {state.label}
                </StatusPill>
            </header>
            <h3 className="text-body font-semibold">
                {title === '' ? __('Untitled') : title}
            </h3>

            {proposal.state === 'stale' || proposal.outOfDate ? (
                <Notice tone="warn" data-test="proposal-out-of-date">
                    {proposal.newer === null
                        ? __(
                              'This was saved after it was proposed, so it can’t be used as it is.',
                          )
                        : __(
                              ':name saved this at :time, after it was proposed, so it can’t be used as it is.',
                              {
                                  name: proposal.newer.name,
                                  time: formatDateTime(proposal.newer.at),
                              },
                          )}
                </Notice>
            ) : null}
            {proposal.state === 'denied' ? (
                <Notice tone="danger" data-test="proposal-denied">
                    {__(
                        'You can no longer make this change, so it wasn’t made.',
                    )}
                </Notice>
            ) : null}

            {waiting && view !== null ? (
                <dl className="grid gap-2" data-test="proposal-changes">
                    {view.title !== null && (
                        <div className="grid gap-1">
                            <dt className="text-small text-ink-3 font-medium">
                                {__('Title')}
                            </dt>
                            <dd>
                                <Diff
                                    before={view.title.before}
                                    after={view.title.after}
                                />
                            </dd>
                        </div>
                    )}
                    {Object.entries(view.fields).map(([handle, change]) => (
                        <div key={handle} className="grid gap-1">
                            <dt className="text-small text-ink-3 font-medium">
                                {fieldLabel(handle)}
                            </dt>
                            <dd>
                                <Diff
                                    before={change.before}
                                    after={change.after}
                                />
                            </dd>
                        </div>
                    ))}
                    {(view.terms.added.length > 0 ||
                        view.terms.removed.length > 0 ||
                        (draft && view.terms.kept.length > 0)) && (
                        <div className="grid gap-1">
                            <dt className="text-small text-ink-3 font-medium">
                                {__('Categories')}
                            </dt>
                            <dd className="flex flex-wrap gap-2">
                                {view.terms.kept.map((term) => (
                                    <StatusPill
                                        key={term.id}
                                        tone="neutral"
                                        flat
                                    >
                                        {term.name}
                                    </StatusPill>
                                ))}
                                {view.terms.added.map((term) => (
                                    <StatusPill key={term.id} tone="ok" flat>
                                        <span className="sr-only">
                                            {__('Added:')}{' '}
                                        </span>
                                        + {term.name}
                                    </StatusPill>
                                ))}
                                {view.terms.removed.map((term) => (
                                    <StatusPill
                                        key={term.id}
                                        tone="danger"
                                        flat
                                    >
                                        <span className="sr-only">
                                            {__('Taken off:')}{' '}
                                        </span>
                                        <del>{term.name}</del>
                                    </StatusPill>
                                ))}
                            </dd>
                        </div>
                    )}
                    {proposal.parts.includes('text') && (
                        <div className="grid gap-1">
                            <dt className="text-small text-ink-3 font-medium">
                                {draft ? __('Text') : __('Text changes')}
                            </dt>
                            <dd className="grid gap-2">
                                {draft
                                    ? view.paragraphs.map(
                                          (paragraph, index) => (
                                              <p key={index}>{paragraph}</p>
                                          ),
                                      )
                                    : view.text.map((change, index) => (
                                          <div
                                              key={index}
                                              data-test="proposal-text"
                                          >
                                              {change.note !== null ? (
                                                  <p>{change.note}</p>
                                              ) : (
                                                  <Diff
                                                      before={change.before}
                                                      after={change.after}
                                                  />
                                              )}
                                          </div>
                                      ))}
                                <span className="text-small text-ink-3">
                                    {proposal.words === 1
                                        ? __('1 word')
                                        : __(':count words', {
                                              count: proposal.words,
                                          })}
                                    {draft ? ` · ${proposal.contentType}` : ''}
                                </span>
                            </dd>
                        </div>
                    )}
                </dl>
            ) : null}

            {proposal.state === 'used' && proposal.settledAt !== null ? (
                <p className="text-small text-ink-2" data-test="proposal-used">
                    {__('Used at :time.', {
                        time: formatDateTime(proposal.settledAt),
                    })}{' '}
                    {proposal.undoneAt !== null ? (
                        <>{__('The change is undone.')} </>
                    ) : null}
                    {editor !== null && (
                        <Link
                            href={editor}
                            className="text-accent-ink underline"
                            data-test="proposal-open-used"
                        >
                            {draft
                                ? __('Open the draft')
                                : proposal.contentLabel === null
                                  ? __('Open it')
                                  : __('Open the :type', {
                                        type: proposal.contentLabel,
                                    })}
                        </Link>
                    )}
                    {!draft && editor !== null && (
                        <>
                            {' · '}
                            <Link
                                href={edit.url(
                                    { content: proposal.contentId ?? '' },
                                    { query: { history: 1 } },
                                )}
                                className="text-accent-ink underline"
                                data-test="proposal-used-history"
                            >
                                {__('In its history')}
                            </Link>
                        </>
                    )}
                </p>
            ) : null}
            {proposal.state === 'discarded' ? (
                <p className="text-small text-ink-2">
                    {__('Put aside. Nothing was changed.')}
                </p>
            ) : null}
            {proposal.state === 'expired' ? (
                <p className="text-small text-ink-2">
                    {__('Nobody used it within seven days, so it lapsed.')}
                </p>
            ) : null}

            <p className="text-small text-ink-3 flex items-center gap-2">
                <Sparkles aria-hidden="true" className="size-3.5" />
                {__('Written by AI, through :plugin, for you', { plugin })}
            </p>

            {waiting ? (
                <div className="flex flex-wrap items-center gap-2">
                    {proposal.outOfDate ? null : (
                        <Button
                            type="button"
                            size="sm"
                            variant="primary"
                            disabled={busy}
                            aria-busy={busy}
                            data-test="proposal-use"
                            onClick={onUse}
                        >
                            {draft ? __('Make the draft') : __('Use')}
                        </Button>
                    )}
                    <Button
                        type="button"
                        size="sm"
                        variant="neutral"
                        disabled={busy}
                        data-test="proposal-discard"
                        onClick={onDiscard}
                    >
                        {__('Discard')}
                    </Button>
                    {!draft && editor !== null && (
                        <Button asChild size="sm" variant="ghost">
                            <Link href={editor} data-test="proposal-open">
                                {__('Open in the editor')}
                                <ExternalLink aria-hidden="true" />
                            </Link>
                        </Button>
                    )}
                </div>
            ) : null}
        </article>
    );
}
