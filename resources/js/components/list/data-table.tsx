// Later (I-200): row actions, bulk actions and filters from plugins wait.
import { ArrowDown, ArrowUp, ArrowUpDown } from 'lucide-react';
import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import type { CSSProperties, HTMLAttributes, ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { ScrollArea } from '@/components/ui/scroll-area';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { CardLayout } from '@/types/list-pages';
import { FoldedFacts } from './folded-facts';
import { holdsOf } from './holds';
import type { ColumnHolds } from './holds';
import { ListCards } from './list-cards';
import { LongText } from './long-text';
import { RowCards } from './row-cards';
import { useCards } from './use-cards';

export type SortDirection = 'asc' | 'desc';

/** The narrowest a column of text gets when it doesn't say: about two short words. */
const TEXT_MIN = 128;

/** The table frame's ID, so the column chooser can measure the width it has. */
export const TABLE_FRAME_ID = 'list-table-frame';

/**
 * One column of a list: who added it, its heading, and how it draws a row.
 * With `sort`, its heading is a button: `key` is the list's sort, and
 * `direction` the one in force, or null when the list is sorted by another.
 */
export type Column<Row> = {
    id: string;
    owner: string;
    header: ReactNode;
    /** The name the column chooser gives a column whose header isn't text. */
    label?: string;
    cell: (row: Row) => ReactNode;
    /**
     * What its cells hold, which says how they are laid out (issue 2010).
     * Text, unless the column says otherwise, wraps in the room there is, to
     * two lines when the cell is only text (`LongText` does the same inside a
     * cell of several things). A number, a date and a state stay on one
     * line, and actions stay in view at the end, whatever the others hold.
     */
    holds?: ColumnHolds;
    className?: string;
    sort?: { key: string; direction: SortDirection | null };
    /** Its width in pixels, as docs/architecture/design-system.md section 4.26 declares it. */
    width?: number;
    /** The narrowest it gets, in pixels, such as the title's 320. */
    minWidth?: number;
    /**
     * What the column says under the title when the table has no room for it
     * (issue 1364), the lowest `order` leaving first; null says nothing.
     * Without it, the column stays, and a table too wide scrolls sideways.
     */
    fold?: { order: number; say: (row: Row) => string | null };
};

/** The ids of the columns that don't fit in this much room, the first to leave first. */
export function foldedColumns<Row>(
    columns: Column<Row>[],
    room: number | null,
): string[] {
    if (room === null) {
        return [];
    }

    let needed = columns.reduce(
        (total, column) => total + (column.minWidth ?? column.width ?? 0),
        0,
    );
    const folded: string[] = [];

    for (const column of columns
        .filter((each) => each.fold !== undefined)
        .sort((a, b) => (a.fold?.order ?? 0) - (b.fold?.order ?? 0))) {
        if (needed <= room) {
            break;
        }

        folded.push(column.id);
        needed -= column.minWidth ?? column.width ?? 0;
    }

    return folded;
}

const ariaSort = { asc: 'ascending', desc: 'descending' } as const;

/**
 * A sortable heading: the label, then an arrow for the direction in force,
 * or both ways at rest. Clicking the active column flips it; clicking
 * another asks for that sort with no direction, so the list applies the
 * sort's own default.
 */
function SortButton({
    label,
    sort,
    onSort,
}: {
    label: ReactNode;
    sort: { key: string; direction: SortDirection | null };
    onSort: (key: string, direction: SortDirection | null) => void;
}) {
    const Arrow =
        sort.direction === null
            ? ArrowUpDown
            : sort.direction === 'asc'
              ? ArrowUp
              : ArrowDown;

    return (
        <Button
            type="button"
            variant="ghost"
            size="xs"
            className="text-small text-ink-3 hover:text-ink -ms-2 gap-1 font-medium"
            onClick={() =>
                onSort(
                    sort.key,
                    sort.direction === null
                        ? null
                        : sort.direction === 'asc'
                          ? 'desc'
                          : 'asc',
                )
            }
        >
            {label}
            <Arrow aria-hidden="true" className="size-3.5" />
        </Button>
    );
}

/** A column's declared width and minimum, as the CSS its cells read. */
function sizes<Row>(column: Column<Row>): CSSProperties | undefined {
    if (column.width === undefined && column.minWidth === undefined) {
        // Text that may break anywhere would let its column shrink to a letter.
        return holdsOf(column) === 'text'
            ? ({ '--col-min': `${TEXT_MIN}px` } as CSSProperties)
            : undefined;
    }

    return {
        ...(column.width !== undefined
            ? {
                  '--col-w': `${column.width}px`,
                  // What a cell's own text may take: the width less the cell's padding.
                  '--col-text': `${column.width - 32}px`,
              }
            : {}),
        ...(column.minWidth !== undefined
            ? { '--col-min': `${column.minWidth}px` }
            : {}),
    } as CSSProperties;
}

/**
 * A list's rows (docs/architecture/design-system.md, section 4.26): a raised
 * frame the table scrolls sideways in, a 44px header that stays in view, rows
 * as tall as their title needs and no lines between them. Pinned columns stay
 * at the start and end while the rest scroll, each edge's shadow shown only
 * while something is underneath. Text wraps, and a column that `holds` actions
 * stays in view at the end, so nothing long can push a button away (issue
 * 2010). Under 640px each row is a card (I-3422), as `cards` lays it out, or
 * plainly where the list doesn't say. With no rows it draws `empty` inside
 * the same frame.
 */
export function DataTable<Row>({
    columns: all,
    rows,
    rowKey,
    caption,
    empty,
    onSort,
    rowProps,
    describedBy,
    selectedKeys,
    pinned,
    cards,
    footer,
    wideNote,
}: {
    columns: Column<Row>[];
    rows: Row[];
    rowKey: (row: Row) => string | number;
    caption: string;
    empty?: ReactNode;
    /** Called with a column's sort key when its heading is clicked. */
    onSort?: (key: string, direction: SortDirection | null) => void;
    /** Attributes for each row, such as the Comments screen's roving tabindex and its keys (1.8c′'s D15); none by default. */
    rowProps?: (row: Row, index: number) => HTMLAttributes<HTMLTableRowElement>;
    /** The ID of what describes the table, such as a hint about its keys. */
    describedBy?: string;
    /** The rows ticked, drawn on the accent's soft ground. */
    selectedKeys?: Set<string | number>;
    /** Column ids kept in view at the start and at the end while the rest scroll; the columns that hold actions always are. */
    pinned?: { start: string[]; end: string[] };
    /** How the rows draw as cards on a phone; without it, as RowCards draws any list. */
    cards?: CardLayout<Row>;
    /** Drawn inside the frame under the rows, such as the pager. */
    footer?: ReactNode;
    /** Said under the rows while the table is wider than its frame. */
    wideNote?: string;
}) {
    const asCards = useCards();
    const scroller = useRef<HTMLDivElement>(null);
    const [edges, setEdges] = useState({
        start: false,
        end: false,
        wide: false,
    });
    const [room, setRoom] = useState<number | null>(null);
    const bare = rows.length === 0;

    // Before the first paint, so a narrow table never shows its columns and then drops them.
    useLayoutEffect(() => {
        const element = scroller.current;

        if (element === null) {
            return;
        }

        const read = () => setRoom(element.clientWidth);
        read();
        const observer = new ResizeObserver(read);
        observer.observe(element);

        return () => observer.disconnect();
    }, [asCards, bare]);

    const folded = asCards ? [] : foldedColumns(all, room);
    const columns = all.filter((column) => !folded.includes(column.id));
    const factsOf = (row: Row) =>
        all
            .filter((column) => folded.includes(column.id))
            .map((column) => column.fold?.say(row) ?? null)
            .filter((fact) => fact !== null && fact !== '')
            .join(' · ');

    useEffect(() => {
        const element = scroller.current;

        if (element === null) {
            return;
        }

        const measure = () => {
            const room = element.scrollWidth - element.clientWidth;

            setEdges({
                start: element.scrollLeft > 0,
                end: room - element.scrollLeft > 1,
                wide: room > 1,
            });
        };

        measure();
        element.addEventListener('scroll', measure, { passive: true });

        const observer = new ResizeObserver(measure);
        observer.observe(element);

        if (element.firstElementChild !== null) {
            observer.observe(element.firstElementChild);
        }

        return () => {
            element.removeEventListener('scroll', measure);
            observer.disconnect();
        };
    }, [asCards, rows.length, columns.length]);

    // A column that comes back needs the shift its neighbours have.
    const shownColumns = columns.map((column) => column.id).join(' ');

    // The header follows the page: the frame scrolls sideways, so `position: sticky` sticks to
    // the frame, not to the page. The cells are moved down by how far the frame's top has left the view.
    useEffect(() => {
        const element = scroller.current;

        if (element === null) {
            return;
        }

        let frame = 0;
        let shifted: number | null = null;
        const follow = () => {
            frame = 0;
            const head = element.querySelector('thead');
            const room = element.clientHeight - (head?.offsetHeight ?? 0);
            const shift = Math.max(
                0,
                Math.min(-element.getBoundingClientRect().top, room),
            );

            if (shift === shifted) {
                return;
            }

            shifted = shift;

            // On the heading cells alone. A variable on the frame would restyle every cell under it, at each step of a scroll (issue 1365).
            for (const cell of head?.querySelectorAll('th') ?? []) {
                cell.style.transform =
                    shift === 0 ? '' : `translateY(${shift}px)`;
            }
        };
        const queue = () => {
            frame ||= requestAnimationFrame(follow);
        };

        follow();
        window.addEventListener('scroll', queue, { passive: true });
        window.addEventListener('resize', queue);

        return () => {
            cancelAnimationFrame(frame);
            window.removeEventListener('scroll', queue);
            window.removeEventListener('resize', queue);
        };
    }, [asCards, rows.length, shownColumns]);

    const start = pinned?.start ?? [];
    const end = [
        ...(pinned?.end ?? []),
        ...columns
            .filter((column) => holdsOf(column) === 'actions')
            .map((column) => column.id),
    ];
    // Each start-pinned column sits after the ones before it; only the last may grow.
    const offsets = new Map<string, number>();
    let left = 0;

    for (const id of start) {
        offsets.set(id, left);
        left += columns.find((column) => column.id === id)?.width ?? 0;
    }

    const lastStart = start[start.length - 1];
    const placed = (column: Column<Row>) => {
        if (offsets.has(column.id)) {
            return {
                style: { left: offsets.get(column.id) },
                className: cn(
                    'sticky z-(--z-sticky)',
                    column.id === lastStart && edges.start && 'shadow-raised',
                ),
            };
        }

        if (end.includes(column.id)) {
            return {
                style: { right: 0 },
                className: cn(
                    'sticky z-(--z-sticky)',
                    edges.end && 'shadow-raised',
                ),
            };
        }

        return { style: undefined, className: '' };
    };
    const widths = (column: Column<Row>) =>
        cn(
            column.width !== undefined && 'w-(--col-w) min-w-(--col-w)',
            (column.minWidth !== undefined ||
                (column.width === undefined && holdsOf(column) === 'text')) &&
                'min-w-(--col-min)',
            // No wider than its buttons, so the room goes to the text.
            column.width === undefined &&
                holdsOf(column) === 'actions' &&
                'w-px',
        );

    if (rows.length === 0 && empty !== undefined) {
        return (
            <section
                data-slot="table-frame"
                className="bg-surface shadow-raised overflow-hidden rounded-lg"
            >
                {empty}
            </section>
        );
    }

    return (
        <section
            id={TABLE_FRAME_ID}
            data-slot="table-frame"
            className="bg-surface shadow-raised overflow-hidden rounded-lg"
        >
            {asCards && cards === undefined ? (
                <RowCards
                    columns={columns}
                    rows={rows}
                    rowKey={rowKey}
                    caption={caption}
                    rowProps={rowProps}
                    selectedKeys={selectedKeys}
                />
            ) : asCards && cards !== undefined ? (
                <ListCards
                    columns={columns}
                    rows={rows}
                    rowKey={rowKey}
                    caption={caption}
                    layout={cards}
                    onSort={onSort}
                    selectedKeys={selectedKeys}
                />
            ) : (
                <ScrollArea
                    axis="x"
                    ref={scroller}
                    className="focus-visible:-outline-offset-2 focus-visible:outline-solid"
                    label={
                        edges.wide
                            ? __(':list table', { list: caption })
                            : undefined
                    }
                >
                    <table
                        className="w-full border-separate border-spacing-0"
                        aria-describedby={describedBy}
                    >
                        <caption className="sr-only">{caption}</caption>
                        <thead className="relative z-(--z-sticky)">
                            <tr>
                                {columns.map((column) => {
                                    const place = placed(column);

                                    return (
                                        <th
                                            key={column.id}
                                            scope="col"
                                            data-column={column.id}
                                            aria-sort={
                                                column.sort?.direction
                                                    ? ariaSort[
                                                          column.sort.direction
                                                      ]
                                                    : undefined
                                            }
                                            style={{
                                                ...sizes(column),
                                                ...place.style,
                                            }}
                                            className={cn(
                                                'bg-surface text-small text-ink-3 sticky top-0 h-11 px-4 text-start align-middle font-medium whitespace-nowrap',
                                                place.className,
                                                widths(column),
                                                column.className,
                                            )}
                                        >
                                            {column.sort && onSort ? (
                                                <SortButton
                                                    label={column.header}
                                                    sort={column.sort}
                                                    onSort={onSort}
                                                />
                                            ) : (
                                                column.header
                                            )}
                                        </th>
                                    );
                                })}
                            </tr>
                        </thead>
                        <tbody className="isolate">
                            {rows.map((row, index) => {
                                const extra = rowProps?.(row, index);
                                const key = rowKey(row);

                                return (
                                    <FoldedFacts.Provider
                                        key={key}
                                        value={factsOf(row)}
                                    >
                                        <tr
                                            {...extra}
                                            data-selected={
                                                selectedKeys?.has(key) ||
                                                undefined
                                            }
                                            className={cn(
                                                'group/row',
                                                extra?.className,
                                            )}
                                        >
                                            {columns.map((column) => {
                                                const place = placed(column);
                                                const text =
                                                    holdsOf(column) === 'text';
                                                const drawn = column.cell(row);

                                                return (
                                                    <td
                                                        key={column.id}
                                                        data-column={column.id}
                                                        data-holds={holdsOf(
                                                            column,
                                                        )}
                                                        style={{
                                                            ...sizes(column),
                                                            ...place.style,
                                                        }}
                                                        className={cn(
                                                            'bg-surface text-body text-ink-2 group-hover/row:bg-surface-2 hover:bg-surface-2 group-data-[selected]/row:bg-accent-soft px-4 py-3 align-top',
                                                            text
                                                                ? 'wrap-anywhere whitespace-normal'
                                                                : 'whitespace-nowrap',
                                                            place.className,
                                                            widths(column),
                                                            column.className,
                                                        )}
                                                    >
                                                        {text &&
                                                        (typeof drawn ===
                                                            'string' ||
                                                            typeof drawn ===
                                                                'number') ? (
                                                            <LongText>
                                                                {drawn}
                                                            </LongText>
                                                        ) : (
                                                            drawn
                                                        )}
                                                    </td>
                                                );
                                            })}
                                        </tr>
                                    </FoldedFacts.Provider>
                                );
                            })}
                        </tbody>
                    </table>
                </ScrollArea>
            )}
            {!asCards && wideNote !== undefined && edges.wide && (
                <p className="text-small text-ink-3 px-5 pt-3">{wideNote}</p>
            )}
            {footer}
        </section>
    );
}
