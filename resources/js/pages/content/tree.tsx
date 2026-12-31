import { Head, Link, router, setLayoutProps } from '@inertiajs/react';
import { Form } from '@/components/form';
import { ChevronRight, FileText, GripVertical, Plus } from 'lucide-react';
import { useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import type { KeyboardEvent, PointerEvent } from 'react';
import ContentListController from '@/actions/App/Http/Admin/Contents/ContentListController';
import { MoveUnderDialog } from '@/components/content/move-under-dialog';
import { TreeMenu } from '@/components/content/tree-menu';
import { ListTreeSwitch } from '@/components/list/list-tree-switch';
import { SearchField } from '@/components/list/search-field';
import { ListPage } from '@/components/patterns/list-page';
import { Button } from '@/components/ui/button';
import { Panel } from '@/components/ui/panel';
import { StatusPill } from '@/components/ui/status-pill';
import { useSectionCrumb } from '@/lib/crumbs';
import { __, __n } from '@/lib/i18n';
import {
    dropOn,
    isWithin,
    matches,
    movesOf,
    parentIds,
    spotOf,
    under,
} from '@/lib/page-tree';
import type { TreeMove, TreeMoves, TreeNode } from '@/lib/page-tree';
import { shownTitle } from '@/lib/titles';
import { cn } from '@/lib/utils';
import {
    edit as contentEdit,
    index as contentIndex,
    place as contentPlace,
    tree as contentTree,
} from '@/routes/content';

type TreePage = {
    type: string;
    labels: { singular: string; plural: string };
    nodes: TreeNode[];
    /** Whether items were left out past `most`. */
    cut: boolean;
    most: number;
    /** Whether this person may move items: whoever may edit everyone's. */
    canMove: boolean;
    /** Whether an address is its parents' and then its own last part. */
    addressFollows: boolean;
};

/** Where a held page would land: before or after the page under the pointer, or under it. */
type Landing = { id: string; how: 'before' | 'after' | 'in' };

/** A page being dragged: where the pointer is, and where the page would land. */
type Drag = { id: string; x: number; y: number; landing: Landing | null };

/** How far a press goes before it is a drag. */
const HOLD = 5;

/** An item's state on its pill, as the list draws it; its dot alone on a phone. */
function TreeStatus({ status }: { status: string }) {
    const [tone, word] =
        status === 'published'
            ? (['ok', __('Published')] as const)
            : status === 'scheduled'
              ? (['info', __('Scheduled')] as const)
              : status === 'review'
                ? (['warn', __('In review')] as const)
                : (['neutral', __('Draft')] as const);

    return (
        <StatusPill
            tone={tone}
            className="max-sm:w-6 max-sm:justify-center max-sm:gap-0 max-sm:px-0 max-sm:[&>:last-child]:sr-only"
        >
            {word}
        </StatusPill>
    );
}

/**
 * The Pages tree (issue 57): a nesting type's items under their parents, each
 * with its address and state. A page is moved by dragging its handle before,
 * after or onto another, with the arrow keys from the handle, or from its
 * menu; its address, and those of the pages under it, follow. It folds and
 * finds too.
 */
export default function ContentTree(page: TreePage) {
    const { nodes, canMove } = page;
    const canOrder = !page.cut;
    const [words, setWords] = useState('');
    const [closed, setClosed] = useState<Set<string>>(new Set());
    const [drag, setDrag] = useState<Drag | null>(null);
    const [moving, setMoving] = useState<string | null>(null);
    const [choosing, setChoosing] = useState<string | null>(null);
    const list = useRef<HTMLUListElement>(null);
    // Where the pointer went down, until it moves far enough to be a drag.
    const press = useRef<{ id: string; x: number; y: number } | null>(null);
    // What takes the focus once a move is drawn: the browser drops it when the page changes place.
    const focusNext = useRef<{ id: string; on: 'grip' | 'more' } | null>(null);
    const allParents = useMemo(() => parentIds(nodes), [nodes]);
    const singular = page.labels.singular.toLowerCase();
    const title = __(':plural tree', { plural: page.labels.plural });
    const finding = words.trim().toLowerCase();

    const contentCrumb = useSectionCrumb('content');

    setLayoutProps({
        breadcrumbs: [
            contentCrumb,
            {
                title: page.labels.plural,
                href: contentIndex({ type: page.type }),
            },
            { title, href: contentTree({ type: page.type }) },
        ],
    });

    const fold = (id: string, shut: boolean) =>
        setClosed((current) => {
            const next = new Set(current);

            if (shut) {
                next.add(id);
            } else {
                next.delete(id);
            }

            return next;
        });

    useLayoutEffect(() => {
        const next = focusNext.current;

        if (next !== null && moving === null) {
            focusNext.current = null;
            list.current
                ?.querySelector<HTMLButtonElement>(
                    `[data-node="${CSS.escape(next.id)}"] [data-tree="${next.on}"]`,
                )
                ?.focus({ preventScroll: true });
        }
    });

    const move = (id: string, to: TreeMove | null, on: 'grip' | 'more') => {
        if (to === null || moving !== null) {
            return;
        }

        router.post(
            contentPlace({ type: page.type, content: id }).url,
            { parent: to.parent ?? '', after: to.after },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setMoving(id),
                onSuccess: () => {
                    // What it went under opens, so it is seen there.
                    if (to.parent !== null) {
                        fold(to.parent, false);
                    }
                },
                onFinish: () => {
                    focusNext.current = { id, on };
                    setMoving(null);
                },
            },
        );
    };

    /** The page under the pointer, and which part of its row. */
    const landingAt = (id: string, y: number): Landing | null => {
        const held = spotOf(nodes, id);
        const row = [
            ...(list.current?.querySelectorAll<HTMLElement>(
                `div[data-node]`,
            ) ?? []),
        ].find((each) => {
            const box = each.getBoundingClientRect();

            return y >= box.top && y < box.bottom;
        });
        const over = row?.dataset.node;

        if (
            row === undefined ||
            over === undefined ||
            held === null ||
            isWithin(held.node, over)
        ) {
            return null;
        }

        const box = row.getBoundingClientRect();
        const part = (y - box.top) / box.height;

        return {
            id: over,
            how: part < 0.28 ? 'before' : part > 0.72 ? 'after' : 'in',
        };
    };

    // What the listeners below use, as it is when they are called.
    const now = useRef({ drag, landingAt, move, nodes });

    useEffect(() => {
        now.current = { drag, landingAt, move, nodes };
    });

    useEffect(() => {
        const onMove = (event: globalThis.PointerEvent) => {
            const from = press.current;

            if (
                from === null ||
                (now.current.drag === null &&
                    Math.hypot(event.clientX - from.x, event.clientY - from.y) <
                        HOLD)
            ) {
                return;
            }

            setDrag({
                id: from.id,
                x: event.clientX,
                y: event.clientY,
                landing: now.current.landingAt(from.id, event.clientY),
            });
        };
        const stop = () => {
            press.current = null;
            setDrag(null);
        };
        const onDrop = () => {
            const held = now.current.drag;
            stop();

            if (held !== null && held.landing !== null) {
                now.current.move(
                    held.id,
                    dropOn(
                        now.current.nodes,
                        held.id,
                        held.landing.id,
                        held.landing.how,
                    ),
                    'grip',
                );
            }
        };
        const onKey = (event: globalThis.KeyboardEvent) => {
            // Put back, and nothing around the list hears the key.
            if (event.key === 'Escape' && now.current.drag !== null) {
                event.preventDefault();
                event.stopPropagation();
                stop();
            }
        };

        document.addEventListener('pointermove', onMove);
        document.addEventListener('pointerup', onDrop);
        document.addEventListener('pointercancel', stop);
        document.addEventListener('keydown', onKey, true);

        return () => {
            document.removeEventListener('pointermove', onMove);
            document.removeEventListener('pointerup', onDrop);
            document.removeEventListener('pointercancel', stop);
            document.removeEventListener('keydown', onKey, true);
        };
    }, []);

    const take = (event: PointerEvent<HTMLButtonElement>, id: string) => {
        if (event.button !== 0 || moving !== null) {
            return;
        }

        // No text is selected on the way; the focus a press gives is given here instead.
        event.preventDefault();
        event.currentTarget.focus({ preventScroll: true });
        press.current = { id, x: event.clientX, y: event.clientY };
    };

    const onGripKey = (
        event: KeyboardEvent<HTMLButtonElement>,
        moves: TreeMoves,
        id: string,
    ) => {
        const rtl = getComputedStyle(event.currentTarget).direction === 'rtl';
        const to = {
            ArrowUp: moves.up,
            ArrowDown: moves.down,
            ArrowRight: rtl ? moves.out : moves.into,
            ArrowLeft: rtl ? moves.into : moves.out,
        }[event.key];

        if (to !== undefined) {
            event.preventDefault();
            move(id, to, 'grip');
        }
    };

    const rows = (siblings: TreeNode[], parents: TreeNode[]) =>
        siblings.map((node, at) => {
            if (finding !== '' && !matches(node, finding)) {
                return null;
            }

            const count = under(node);
            const open = finding !== '' || !closed.has(node.id);
            const dim =
                finding !== '' && !node.title.toLowerCase().includes(finding);
            const name = shownTitle(node.title);
            const spot = { node, list: siblings, at, parents };
            const moves = movesOf(spot);
            const landing =
                drag?.landing?.id === node.id ? drag.landing.how : null;
            const pages = __n(':count page|:count pages', count);

            return (
                <li key={node.id}>
                    <div
                        data-test="tree-row"
                        data-node={node.id}
                        data-landing={landing ?? undefined}
                        aria-busy={moving === node.id || undefined}
                        className={cn(
                            'hover:bg-surface-2 relative flex min-h-12 items-center gap-1 rounded-md py-1 pe-1 sm:gap-2 sm:pe-2',
                            landing === 'in' &&
                                'bg-accent-soft inset-ring-accent inset-ring-2',
                            (drag?.id === node.id || moving === node.id) &&
                                'opacity-50',
                        )}
                    >
                        {landing !== null && landing !== 'in' && (
                            <span
                                aria-hidden="true"
                                className={cn(
                                    'bg-accent pointer-events-none absolute inset-x-0 h-0.5',
                                    landing === 'before' ? 'top-0' : 'bottom-0',
                                )}
                            />
                        )}
                        {canMove && canOrder && (
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon-sm"
                                data-tree="grip"
                                aria-label={__(
                                    'Move :title. Up and down keys reorder it; right puts it under the page above, left takes it out.',
                                    { title: name },
                                )}
                                className="text-ink-3 cursor-grab touch-none"
                                onPointerDown={(event) => take(event, node.id)}
                                onKeyDown={(event) =>
                                    onGripKey(event, moves, node.id)
                                }
                            >
                                <GripVertical aria-hidden="true" />
                            </Button>
                        )}
                        <span className="grid w-7 shrink-0 place-items-center">
                            {count > 0 && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon-xs"
                                    aria-expanded={open}
                                    aria-label={
                                        open
                                            ? __(
                                                  'Hide the :count under :title',
                                                  { count: pages, title: name },
                                              )
                                            : __(
                                                  'Show the :count under :title',
                                                  { count: pages, title: name },
                                              )
                                    }
                                    onClick={() => fold(node.id, open)}
                                >
                                    <ChevronRight
                                        aria-hidden="true"
                                        className={cn(
                                            'transition-[rotate] duration-(--dur-1)',
                                            open
                                                ? 'rotate-90'
                                                : 'rtl:rotate-180',
                                        )}
                                    />
                                </Button>
                            )}
                        </span>
                        <Link
                            href={contentEdit(node.id).url}
                            className={cn(
                                'text-body focus-visible:outline-ring min-w-0 truncate rounded-sm font-semibold hover:underline focus-visible:outline-2 focus-visible:outline-offset-2',
                                dim ? 'text-ink-3' : 'text-ink',
                            )}
                        >
                            {name}
                        </Link>
                        {count > 0 && (
                            <span className="bg-surface-3 text-caption text-ink-2 inline-flex h-5 shrink-0 items-center rounded-full px-2 font-medium">
                                <span className="max-sm:hidden">
                                    {__n(
                                        ':count page under it|:count pages under it',
                                        count,
                                    )}
                                </span>
                                <span className="sm:hidden">{pages}</span>
                            </span>
                        )}
                        <span className="text-small text-ink-3 min-w-0 truncate font-mono max-md:hidden">
                            {node.address ?? __('No address yet')}
                        </span>
                        <span className="flex-1" />
                        <TreeStatus status={node.status} />
                        <TreeMenu
                            spot={spot}
                            moves={moves}
                            canMove={canMove}
                            canOrder={canOrder}
                            onMove={(to) => move(node.id, to, 'more')}
                            onMoveUnder={() => setChoosing(node.id)}
                        />
                    </div>
                    {count > 0 && open && (
                        <ul className="grid grid-cols-1 ps-4 sm:ps-7">
                            {rows(node.children, [...parents, node])}
                        </ul>
                    )}
                </li>
            );
        });

    const held = drag === null ? null : spotOf(nodes, drag.id);
    const chosen = choosing === null ? null : spotOf(nodes, choosing);

    return (
        <ListPage
            title={title}
            description={__(
                'Pages nested under their parents. A page’s address follows its parents, so moving one under another changes it.',
            )}
            actions={
                <Form
                    {...ContentListController.store.form({ type: page.type })}
                >
                    {({ processing }) => (
                        <Button
                            type="submit"
                            variant="primary"
                            disabled={processing}
                        >
                            <Plus aria-hidden="true" />
                            {__('New :singular', { singular })}
                        </Button>
                    )}
                </Form>
            }
        >
            <Head title={title} />

            <div className="flex flex-wrap items-center gap-2">
                <ListTreeSwitch
                    listHref={contentIndex({ type: page.type }).url}
                    treeHref={contentTree({ type: page.type }).url}
                    current="tree"
                />
                <SearchField
                    value={words}
                    onChange={(event) => setWords(event.target.value)}
                    placeholder={__('Find a page')}
                    aria-label={__('Find a page in the tree')}
                    className="w-full sm:w-70"
                />
                <span className="flex-1 max-sm:hidden" />
                <Button
                    type="button"
                    variant="ghost"
                    onClick={() => setClosed(new Set())}
                >
                    {__('Show everything')}
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    onClick={() => setClosed(new Set(allParents))}
                >
                    {__('Hide the nested pages')}
                </Button>
            </div>

            <Panel aria-label={page.labels.plural}>
                {nodes.length === 0 ? (
                    <div className="grid justify-items-center gap-2 px-6 py-12 text-center">
                        <FileText
                            aria-hidden="true"
                            className="text-ink-3 size-6"
                        />
                        <h2 className="text-body text-ink font-semibold">
                            {__('No pages yet')}
                        </h2>
                        <p className="text-body text-ink-2">
                            {__(
                                'Fixed pages such as About and Contact are made here.',
                            )}
                        </p>
                    </div>
                ) : finding !== '' &&
                  !nodes.some((node) => matches(node, finding)) ? (
                    <p className="text-body text-ink-2 px-6 py-8 text-center">
                        {__('No page has those words.')}
                    </p>
                ) : (
                    <ul
                        ref={list}
                        aria-label={page.labels.plural}
                        className={cn(
                            'grid grid-cols-1 p-2',
                            drag !== null && 'cursor-grabbing select-none',
                        )}
                    >
                        {rows(nodes, [])}
                    </ul>
                )}
            </Panel>

            {page.cut && (
                <p className="text-small text-ink-3">
                    {canMove
                        ? __(
                              'The first :most pages are shown. You can move them under one another, but not put them in order. Find the rest in the list.',
                              { most: page.most },
                          )
                        : __(
                              'The first :most pages are shown. Find the rest in the list.',
                              { most: page.most },
                          )}
                </p>
            )}

            {/* The held page's name, by the pointer. */}
            {drag !== null && held !== null && (
                <div
                    aria-hidden="true"
                    data-test="tree-held"
                    style={{
                        transform: `translate(${drag.x + 12}px, ${drag.y + 10}px)`,
                    }}
                    className="bg-surface text-body text-ink shadow-float pointer-events-none fixed top-0 left-0 z-(--z-sticky) rounded-md px-3 py-2 font-semibold"
                >
                    {shownTitle(held.node.title)}
                </div>
            )}

            {chosen !== null && (
                <MoveUnderDialog
                    nodes={nodes}
                    node={chosen.node}
                    addressFollows={page.addressFollows}
                    onClose={() => {
                        focusNext.current = { id: chosen.node.id, on: 'more' };
                        setChoosing(null);
                    }}
                    onMove={(parent) => {
                        setChoosing(null);
                        move(chosen.node.id, { parent, after: 'last' }, 'more');
                    }}
                />
            )}
        </ListPage>
    );
}
