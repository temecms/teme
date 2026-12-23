import ConvertImportedBlockController from '@/actions/App/Http/Admin/Contents/ConvertImportedBlockController';

/**
 * How a card's rail asks the card itself to act: the rail has no editor
 * or position, so it names the card by its id and the node view, which
 * does, answers.
 */
export const CARD_ACTION_EVENT = 'teme:card-action';

/** What a rail can ask a card to do. */
export type CardAction = 'convert' | 'duplicate' | 'remove';

/** Asks the card with this id to act; the card's own view answers it. */
export function requestCardAction(id: string, action: CardAction): void {
    window.dispatchEvent(
        new CustomEvent(CARD_ACTION_EVENT, { detail: { id, action } }),
    );
}

/** The card's answer to a conversion: the card it becomes and its values. */
export type ConvertedBlock = {
    card: string;
    values: Record<string, unknown>;
};

/** The imported block a conversion is asked for, as its card keeps it. */
export type ImportedBlockAttrs = {
    kind: 'block' | 'shortcode';
    name: string;
    plugin: string | null;
    settings: Record<string, unknown>;
    original: string;
};

/**
 * Asks the plugin that takes an imported block over for its card, read
 * only (POST content/{content}/imported-blocks/convert). Rejects with the
 * server's sentence when the plugin can't convert it.
 */
export async function convertImportedBlock(
    content: string,
    block: ImportedBlockAttrs,
): Promise<ConvertedBlock> {
    const response = await fetch(
        ConvertImportedBlockController({ content }).url,
        {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': xsrfToken(),
            },
            body: JSON.stringify({
                kind: block.kind,
                name: block.name,
                plugin: block.plugin,
                settings: block.settings,
                original: block.original,
            }),
        },
    );
    const answer = (await response.json()) as
        | ConvertedBlock
        | { message?: string };

    if (!response.ok || !('card' in answer)) {
        throw new Error(
            'message' in answer && typeof answer.message === 'string'
                ? answer.message
                : 'The block could not be converted.',
        );
    }

    return answer;
}

/** The XSRF token the cookie holds, sent back as a header (as the autosave does). */
function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : '';
}
