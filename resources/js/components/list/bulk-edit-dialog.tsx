import { useHttp } from '@inertiajs/react';
import { X } from 'lucide-react';
import { useId, useState } from 'react';
import BulkContentController from '@/actions/App/Http/Admin/Contents/BulkContentController';
import {
    BulkChoice,
    BulkEditRow,
    BulkPerson,
    BulkTerms,
} from '@/components/list/bulk-edit-fields';
import type { TriState } from '@/components/list/bulk-edit-fields';
import { TermPicker } from '@/components/term-picker';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { ScrollArea } from '@/components/ui/scroll-area';
import { DISCUSSION_CHOICES } from '@/lib/discussion';
import { __, __n } from '@/lib/i18n';
import { shownTitle } from '@/lib/titles';
import type { ContentIndexPage, ContentRow, TermChip } from '@/types';

/**
 * Items per request. Each costs about one quick-edit save (150 ms, I-148),
 * so a batch stays within a few seconds; the server takes up to 100.
 */
const BULK_EDIT_BATCH = 25;

type Item = { id: string; title: string };

type Answer = {
    done: number;
    changed: { id: string; title: string; summary: string }[];
    skipped: { id: string; title: string; reason: string }[];
    /** What each item was before, for the undo; nothing for one left as it was. */
    was: Record<string, unknown>;
};

/** What an edit changes, as the server takes it; a null author leaves each one's. */
export type BulkChanges = {
    add_terms: string[];
    remove_terms: string[];
    status: string;
    discussion: string;
    author_id: number | null;
};

/** One report for the whole edit, added up from its batches. */
export type BulkEditReport = Answer & {
    /** Items never sent, because a request before them failed. */
    notSent: Item[];
};

/**
 * Sends items in batches, one after another, and adds their answers up. It
 * stops at a failed request: what was sent is reported, and what wasn't is
 * named.
 */
export function useBulkBatches(
    type: string,
): (
    items: Item[],
    body: object,
    onSent?: (sent: number) => void,
) => Promise<BulkEditReport> {
    const http = useHttp<{ ids: string[] }, Answer>({ ids: [] });

    return async (items, body, onSent) => {
        const report: BulkEditReport = {
            done: 0,
            changed: [],
            skipped: [],
            was: {},
            notSent: [],
        };

        for (let start = 0; start < items.length; start += BULK_EDIT_BATCH) {
            const batch = items.slice(start, start + BULK_EDIT_BATCH);
            http.transform(() => ({
                ids: batch.map((item) => item.id),
                titles: Object.fromEntries(
                    batch.map((item) => [item.id, item.title]),
                ),
                ...body,
            }));

            try {
                const answer = await http.post(
                    BulkContentController.url({ type }),
                );

                if (typeof answer?.done !== 'number') {
                    throw new Error('Not a bulk edit report.');
                }

                report.done += answer.done;
                report.changed.push(...answer.changed);
                report.skipped.push(...answer.skipped);
                Object.assign(report.was, answer.was);
                onSent?.(start + batch.length);
            } catch {
                report.notSent = items
                    .slice(start)
                    .map(({ id, title }) => ({ id, title }));
                break;
            }
        }

        return report;
    };
}

/** The titles of the items chosen, each to leave out. */
function Chosen({
    items,
    disabled,
    onLeaveOut,
}: {
    items: ContentRow[];
    disabled: boolean;
    onLeaveOut: (id: string) => void;
}) {
    return (
        <ul aria-label={__('What is chosen')} data-test="bulk-edit-chosen">
            {items.map((item) => (
                <li
                    key={item.id}
                    className="border-line flex min-h-10 items-center gap-2 border-t ps-6 pe-4 first:border-t-0"
                >
                    <span className="text-body min-w-0 flex-1 break-words">
                        {shownTitle(item.title)}
                    </span>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        disabled={disabled || items.length === 1}
                        aria-label={__('Leave out “:title”', {
                            title: shownTitle(item.title),
                        })}
                        onClick={() => onLeaveOut(item.id)}
                    >
                        <X aria-hidden="true" />
                    </Button>
                </li>
            ))}
        </ul>
    );
}

/** The words for what a status does to those of the items that are scheduled. */
function scheduleNote(scheduled: number, status: string): string | undefined {
    if (scheduled === 0) {
        return undefined;
    }

    if (status === 'draft') {
        return __n(
            ':count is scheduled. Draft takes it off the schedule, so it doesn’t go live by itself.|:count are scheduled. Draft takes them off the schedule, so none goes live by itself.',
            scheduled,
        );
    }

    return status === 'published'
        ? __n(
              ':count is scheduled. It goes live at once, instead of at its own time.|:count are scheduled. They go live at once, instead of at their own times.',
              scheduled,
          )
        : __n(
              ':count is scheduled, and keeps its time unless you choose here.|:count are scheduled, and keep their times unless you choose here.',
              scheduled,
          );
}

/** The label of the choice with this value, or nothing for none. */
const labelOf = (
    options: { value: string | number; label: string }[],
    value: string,
): string =>
    options.find((option) => String(option.value) === value)?.label ?? '';

/**
 * Bulk edit (I-204, issue 2046): one line for each thing that can change, on
 * every selected item, each through its own Operations on the server. The
 * titles show when asked for, only the middle scrolls, and the foot says
 * what will change before anything does. A selection goes in batches; every
 * match goes as a run in the background.
 */
export function BulkEditDialog({
    page,
    rows,
    onClose,
    onFinished,
    matching,
}: {
    page: ContentIndexPage;
    /** The items on screen: what is edited, or with `matching`, a taste of it. */
    rows: ContentRow[];
    onClose: () => void;
    onFinished: (report: BulkEditReport) => void;
    /** Edits every match in the background instead of these rows (issue 1376); the count is null past what the pager counts. */
    matching?: {
        count: number | null;
        processing: boolean;
        error: string | null;
        onApply: (changes: BulkChanges) => void;
    };
}) {
    const id = useId();
    const send = useBulkBatches(page.type);
    const [items, setItems] = useState(rows);
    const [showing, setShowing] = useState(false);
    const [open, setOpen] = useState<string | null>(null);
    const [boxes, setBoxes] = useState<Record<string, TriState>>({});
    const [added, setAdded] = useState<Record<string, TermChip[]>>({});
    const [author, setAuthor] = useState('');
    const [status, setStatus] = useState('');
    const [discussion, setDiscussion] = useState('');
    const [sent, setSent] = useState<number | null>(null);

    const working = sent !== null || matching?.processing === true;
    const plural = page.labels.plural.toLowerCase();
    const total = matching === undefined ? items.length : matching.count;
    const many =
        total === null
            ? null
            : `${total.toLocaleString()} ${total === 1 ? page.labels.singular.toLowerCase() : plural}`;

    // What the selection has now, per term: what an untouched box shows.
    const initialOf = (taxonomy: string, termId: string): TriState => {
        // Most of the matches are on other pages, so nobody knows who has it.
        if (matching !== undefined) {
            return 'mixed';
        }

        const having = items.filter((row) =>
            (row.terms[taxonomy] ?? []).some((term) => term.id === termId),
        ).length;

        return having === 0 ? 'off' : having === items.length ? 'on' : 'mixed';
    };

    // A box goes round: added to all, removed from all where some have it, and back to each as it is.
    const press = (taxonomy: string, termId: string) => {
        const key = `${taxonomy}:${termId}`;
        const { [key]: now, ...rest } = boxes;
        const initial = initialOf(taxonomy, termId);
        const next: TriState | null =
            now === undefined
                ? initial === 'on'
                    ? 'off'
                    : 'on'
                : now === 'on' && initial === 'mixed'
                  ? 'off'
                  : null;

        setBoxes(next === null ? rest : { ...rest, [key]: next });
    };
    const pressed = (taxonomy: string, state: TriState): string[] =>
        Object.entries(boxes)
            .filter(
                ([key, box]) => key.startsWith(`${taxonomy}:`) && box === state,
            )
            .map(([key]) => key.slice(taxonomy.length + 1));
    const termsSaid = (taxonomy: string): string => {
        const named = (state: TriState) =>
            pressed(taxonomy, state)
                .map((termId) =>
                    (page.termTrees[taxonomy] ?? []).find(
                        (term) => term.id === termId,
                    ),
                )
                .map((term) => term?.name ?? '')
                .join(', ');
        const on = named('on');
        const off = named('off');

        return [
            on === '' ? null : __('Add :names', { names: on }),
            off === '' ? null : __('Remove :names', { names: off }),
        ]
            .filter((words) => words !== null)
            .join('. ');
    };

    const scheduled =
        matching === undefined
            ? items.filter((item) => item.status === 'scheduled').length
            : page.filters.tab === 'scheduled'
              ? (matching.count ?? rows.length)
              : 0;
    const statuses = [
        { value: 'draft', label: __('Draft') },
        ...(page.can.publish
            ? [{ value: 'published', label: __('Published now') }]
            : []),
    ];

    // Every line, in the order shown.
    const lines = [
        {
            key: 'status',
            name: __('Status'),
            change: labelOf(statuses, status),
            body: (
                <BulkChoice
                    id={`${id}-status`}
                    name={__('Status')}
                    value={status}
                    options={statuses}
                    note={scheduleNote(scheduled, status)}
                    disabled={working}
                    onChange={setStatus}
                />
            ),
        },
        ...page.typeTaxonomies.map((taxonomy) => {
            const chips = added[taxonomy.key] ?? [];

            return taxonomy.hierarchical
                ? {
                      key: taxonomy.key,
                      name: taxonomy.plural,
                      change: termsSaid(taxonomy.key),
                      body: (
                          <BulkTerms
                              id={id}
                              name={taxonomy.plural}
                              terms={page.termTrees[taxonomy.key] ?? []}
                              stateOf={(termId) =>
                                  boxes[`${taxonomy.key}:${termId}`] ??
                                  initialOf(taxonomy.key, termId)
                              }
                              touched={(termId) =>
                                  `${taxonomy.key}:${termId}` in boxes
                              }
                              known={matching === undefined}
                              disabled={working}
                              onPress={(termId) => press(taxonomy.key, termId)}
                          />
                      ),
                  }
                : {
                      key: taxonomy.key,
                      name: taxonomy.plural,
                      change:
                          chips.length === 0
                              ? ''
                              : __('Add :names', {
                                    names: chips
                                        .map((term) => term.name)
                                        .join(', '),
                                }),
                      body: (
                          <>
                              <TermPicker
                                  taxonomy={taxonomy.key}
                                  singular={taxonomy.singular}
                                  label={taxonomy.plural}
                                  canCreate={taxonomy.canCreate}
                                  segment={taxonomy.segment}
                                  value={chips}
                                  onChange={(value) =>
                                      setAdded((current) => ({
                                          ...current,
                                          [taxonomy.key]: value,
                                      }))
                                  }
                              />
                              <p className="text-small text-ink-3">
                                  {__(
                                      'Added to every one. Those they have stay.',
                                  )}
                              </p>
                          </>
                      ),
                  };
        }),
        ...(page.can.changeAuthor
            ? [
                  {
                      key: 'author',
                      name: __('Author'),
                      change: labelOf(page.authors, author),
                      body: (
                          <BulkPerson
                              id={`${id}-author`}
                              name={__('Author')}
                              people={page.authors}
                              value={author}
                              disabled={working}
                              onChange={setAuthor}
                          />
                      ),
                  },
              ]
            : []),
        ...(page.takesComments && page.can.publish
            ? [
                  {
                      key: 'discussion',
                      name: __('Comments'),
                      change: labelOf(DISCUSSION_CHOICES, discussion),
                      body: (
                          <BulkChoice
                              id={`${id}-discussion`}
                              name={__('Comments')}
                              value={discussion}
                              options={DISCUSSION_CHOICES}
                              note={
                                  DISCUSSION_CHOICES.find(
                                      (choice) => choice.value === discussion,
                                  )?.meaning
                              }
                              disabled={working}
                              onChange={setDiscussion}
                          />
                      ),
                  },
              ]
            : []),
    ];
    const count = lines.filter((line) => line.change !== '').length;

    const apply = async () => {
        const chosen: BulkChanges = {
            add_terms: [
                ...page.typeTaxonomies.flatMap(({ key }) => pressed(key, 'on')),
                ...Object.values(added)
                    .flat()
                    .map((term) => term.id),
            ],
            remove_terms: page.typeTaxonomies.flatMap(({ key }) =>
                pressed(key, 'off'),
            ),
            status: status === '' ? 'keep' : status,
            discussion: discussion === '' ? 'keep' : discussion,
            author_id: author === '' ? null : Number(author),
        };

        if (matching !== undefined) {
            matching.onApply(chosen);

            return;
        }

        setSent(0);
        onFinished(await send(items, { action: 'edit', ...chosen }, setSent));
    };

    const about =
        matching !== undefined
            ? __(
                  'On this page and the others. It runs in the background, and any you may not change are skipped.',
              )
            : showing
              ? __('Leave out any you don’t want to change.')
              : __('What you leave alone stays as it is.');
    const foot =
        sent !== null
            ? __('Changed :sent of :count…', {
                  sent: sent.toLocaleString(),
                  count: items.length.toLocaleString(),
              })
            : count === 0
              ? __('Nothing changed yet')
              : many === null
                ? __n(':count change|:count changes', count)
                : __n(':count change to :many|:count changes to :many', count, {
                      many,
                  });

    return (
        <Dialog open onOpenChange={(next) => !next && !working && onClose()}>
            <DialogContent
                size="md"
                data-test="bulk-edit"
                className="flex max-h-(--dialog-xl-h) flex-col gap-0 px-0 pt-4 pb-0"
            >
                <DialogHeader className="border-line border-b ps-6 pe-12 pb-4">
                    <DialogTitle>
                        {many === null
                            ? __('Edit all matching :noun', { noun: plural })
                            : __('Edit :many', { many })}
                    </DialogTitle>
                    <DialogDescription>{about}</DialogDescription>
                    {matching === undefined && (
                        <Button
                            type="button"
                            variant="neutral"
                            size="sm"
                            className="mt-1 self-start"
                            aria-expanded={showing}
                            data-test="bulk-edit-show"
                            onClick={() => setShowing(!showing)}
                        >
                            {showing ? __('Hide them') : __('Show them')}
                        </Button>
                    )}
                </DialogHeader>

                <ScrollArea
                    className="flex-1"
                    label={
                        showing ? __('What is chosen') : __('What to change')
                    }
                >
                    {showing ? (
                        <Chosen
                            items={items}
                            disabled={working}
                            onLeaveOut={(gone) =>
                                setItems(
                                    items.filter((item) => item.id !== gone),
                                )
                            }
                        />
                    ) : (
                        lines.map((line) => (
                            <BulkEditRow
                                key={line.key}
                                testId={line.key}
                                name={line.name}
                                change={line.change}
                                open={open === line.key}
                                onOpen={(next) =>
                                    setOpen(next ? line.key : null)
                                }
                            >
                                {line.body}
                            </BulkEditRow>
                        ))
                    )}
                </ScrollArea>

                {/* In a row at every width: on a phone the count has the first line to itself. */}
                <DialogFooter className="border-line flex-row flex-wrap items-center justify-end border-t px-6 py-4">
                    <p
                        role="status"
                        className="text-body text-ink-2 basis-full sm:me-auto sm:basis-auto"
                    >
                        {foot}
                    </p>
                    <InputError message={matching?.error ?? undefined} />
                    <Button
                        type="button"
                        variant="ghost"
                        disabled={working}
                        onClick={onClose}
                    >
                        {__('Cancel')}
                    </Button>
                    <Button
                        type="button"
                        loading={working}
                        disabled={working || count === 0}
                        data-test="bulk-edit-apply"
                        onClick={() => void apply()}
                    >
                        {many === null
                            ? __('Change them all')
                            : __('Change :many', { many })}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
