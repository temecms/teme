/** What a column's cells hold: text wraps, a number, a date and a state stay on one line, and actions stay in view at the end (issue 2010). */
export type ColumnHolds = 'text' | 'number' | 'date' | 'state' | 'actions';

/** What a column holds, text when it doesn't say. */
export const holdsOf = (column: { holds?: ColumnHolds }): ColumnHolds =>
    column.holds ?? 'text';

/** What a plugin's column holds, from the kind it declares. */
export function pluginHolds(kind: string | undefined): ColumnHolds {
    switch (kind) {
        case 'number':
            return 'number';
        case 'time':
            return 'date';
        case 'badge':
        case 'switch':
            return 'state';
        default:
            return 'text';
    }
}
