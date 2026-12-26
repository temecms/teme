import type { ReactNode } from 'react';
import type { SortDirection } from '@/components/list/data-table';

/**
 * Where a page sits among a list's pages (I-3421): its number, or null past
 * the cap; the last numbered page and whether more lie beyond it; the rows'
 * places, null past the cap; the total where it is known; and the keyset
 * cursors either side, used past the cap and by Next on the last numbered page.
 */
export type ListPages = {
    number: number | null;
    last: number;
    more: boolean;
    from: number | null;
    to: number | null;
    total: number | null;
    newer: string | null;
    older: string | null;
};

/**
 * How a list draws its rows as cards on a phone (I-3422): which columns make
 * the facts line, in order, and which hold the title, the tick box, the menu
 * and a body drawn full width.
 */
export type CardLayout<Row = never> = {
    /** Column ids shown as the facts line, in this order. */
    facts: string[];
    /** A column drawn full width under the title, such as a comment's text. */
    body?: string;
    /** The title column and the tick column. */
    titleColumn: string;
    select?: string;
    /** The column whose cell is the "…" menu, drawn at the card's top right. */
    menu?: string;
    /** The words beside the select column's own box above the cards, such as "Select all 25 posts shown". */
    selectLabel?: string;
    /** A card in rows, with an arrow that opens the rest (issue 1796): the state and the date, who, what can be done, then each column that is on. */
    stacked?: {
        /** Beside the first fact, on one line, such as "Edited 23 Dec 2026, 20:46". */
        date: ((row: Row) => string) | null;
        /** The line under it, such as the author's name. */
        who: ((row: Row) => string | null) | null;
        /** The line of actions. */
        actions: (row: Row) => ReactNode;
        /** The row's name, for the arrow. */
        name: (row: Row) => string;
        /** What the arrow opens: each column's name and what it says of the row, in the person's order. */
        details: {
            id: string;
            label: ReactNode;
            value: (row: Row) => ReactNode;
        }[];
    };
    /** The sort control above the cards: the sortable columns and the one in force. */
    sort?: {
        options: { key: string; label: string }[];
        current: string;
        direction: SortDirection;
    };
};
