import type { HTMLAttributes, ReactNode } from 'react';
import { cn } from '@/lib/utils';
import type { Column } from './data-table';
import { holdsOf } from './holds';
import { LongText } from './long-text';

/** A "…" menu's column is no wider than its button; wider ones hold buttons with words. */
const MENU_WIDTH = 64;

/** A cell's text on its own, which gets the two lines; anything else draws itself. */
const isText = (node: ReactNode): node is string | number =>
    typeof node === 'string' || typeof node === 'number';

const isDrawn = (node: ReactNode): boolean =>
    node !== null &&
    node !== undefined &&
    node !== false &&
    node !== '' &&
    node !== '—';

/**
 * A list's rows as cards on a phone, for a list that says nothing of how
 * (issue 2010): its first text column, a line for each other column that has
 * something, named where it is only a word or a number, and its buttons at
 * the foot, or its "…" menu at the top right.
 */
export function RowCards<Row>({
    columns,
    rows,
    rowKey,
    caption,
    rowProps,
    selectedKeys,
}: {
    columns: Column<Row>[];
    rows: Row[];
    rowKey: (row: Row) => string | number;
    caption: string;
    rowProps?: (row: Row, index: number) => HTMLAttributes<HTMLTableRowElement>;
    selectedKeys?: Set<string | number>;
}) {
    const select = columns.find((column) => column.id === 'select');
    const main = columns.find(
        (column) => column !== select && holdsOf(column) === 'text',
    );
    const actions = columns.filter((column) => holdsOf(column) === 'actions');
    const menu = actions.find((column) => (column.width ?? 999) <= MENU_WIDTH);
    const buttons = actions.filter((column) => column !== menu);
    const facts = columns.filter(
        (column) =>
            column !== select && column !== main && !actions.includes(column),
    );

    return (
        <div className="grid grid-cols-1 gap-3 p-3">
            {select !== undefined && (
                <label className="flex min-h-11 items-center px-1">
                    {select.header}
                </label>
            )}
            <ul
                aria-label={caption}
                data-slot="list-cards"
                className="grid grid-cols-1 gap-3"
            >
                {rows.map((row, index) => {
                    const key = rowKey(row);
                    const title = main?.cell(row);
                    const foot = buttons
                        .map((column) => ({
                            id: column.id,
                            node: column.cell(row),
                        }))
                        .filter(({ node }) => isDrawn(node));

                    const extra = rowProps?.(row, index) as
                        | HTMLAttributes<HTMLLIElement>
                        | undefined;

                    return (
                        <li
                            key={key}
                            {...extra}
                            data-slot="list-card"
                            data-selected={selectedKeys?.has(key) || undefined}
                            className={cn(
                                'group/card bg-surface shadow-raised data-[selected]:bg-accent-soft grid grid-cols-1 gap-2 rounded-lg p-4 wrap-anywhere',
                                extra?.className,
                            )}
                        >
                            <div className="flex items-start gap-2">
                                {select !== undefined && (
                                    // A label, so the whole 44-pixel square ticks the box.
                                    <label
                                        data-card="select"
                                        className="-ms-3 -mt-3 grid size-11 shrink-0 place-items-center"
                                    >
                                        {select.cell(row)}
                                    </label>
                                )}
                                <div
                                    data-card="title"
                                    data-holds="text"
                                    className="text-body text-ink min-w-0 flex-1 wrap-anywhere"
                                >
                                    {isText(title) ? (
                                        <LongText className="font-semibold">
                                            {title}
                                        </LongText>
                                    ) : (
                                        title
                                    )}
                                </div>
                                {menu !== undefined && (
                                    <div
                                        data-card="menu"
                                        className="-me-2 -mt-2 shrink-0"
                                    >
                                        {menu.cell(row)}
                                    </div>
                                )}
                            </div>
                            {facts.map((column) => {
                                const node = column.cell(row);

                                if (!isDrawn(node)) {
                                    return null;
                                }

                                const name =
                                    typeof column.header === 'string'
                                        ? column.header
                                        : column.label;

                                return (
                                    <div
                                        key={column.id}
                                        data-fact={column.id}
                                        data-holds={holdsOf(column)}
                                        className="text-small text-ink-2 flex min-w-0 gap-3"
                                    >
                                        {isText(node) && name && (
                                            <span className="text-ink-3 w-24 shrink-0">
                                                {name}
                                            </span>
                                        )}
                                        <div className="min-w-0 flex-1 wrap-anywhere">
                                            {isText(node) ? (
                                                <LongText>{node}</LongText>
                                            ) : (
                                                node
                                            )}
                                        </div>
                                    </div>
                                );
                            })}
                            {foot.map(({ id, node }) => (
                                <div
                                    key={id}
                                    data-card="buttons"
                                    className="mt-1 flex flex-wrap gap-2"
                                >
                                    {node}
                                </div>
                            ))}
                        </li>
                    );
                })}
            </ul>
        </div>
    );
}
