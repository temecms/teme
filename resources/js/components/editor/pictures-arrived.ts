import type { EditorState, Transaction } from '@tiptap/pm/state';

/** What an import's pictures changed in the open article: the settings of each card, by its ID, and each field's value before and now. */
export type PicturesArrived = {
    cards: Record<string, Record<string, unknown>>;
    fields: Record<string, { was: unknown; now: unknown }>;
};

/**
 * The arrived pictures put into the open article (issue 1361): each card
 * takes the settings the import changed, unless the person removed it.
 * Kept out of the undo history, because undoing it would bring the old
 * site's address back. Null when nothing changed.
 */
export function applyPicturesArrived(
    state: EditorState,
    cards: PicturesArrived['cards'],
): Transaction | null {
    const tr = state.tr;

    state.doc.descendants((node, pos) => {
        const settings = cards[node.attrs.id as string];

        if (settings !== undefined) {
            tr.setNodeMarkup(pos, undefined, { ...node.attrs, ...settings });
        }

        return true;
    });

    return tr.docChanged ? tr.setMeta('addToHistory', false) : null;
}

/** The fields with the arrived pictures in them; one the person changed since keeps their value. */
export function withArrived(
    values: Record<string, unknown>,
    fields: PicturesArrived['fields'],
): Record<string, unknown> {
    const same = (one: unknown, other: unknown) =>
        JSON.stringify(one ?? null) === JSON.stringify(other ?? null);

    return {
        ...values,
        ...Object.fromEntries(
            Object.entries(fields)
                .filter(([handle, { was }]) => same(values[handle], was))
                .map(([handle, { now }]) => [handle, now]),
        ),
    };
}
