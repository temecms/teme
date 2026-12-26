import type { Editor } from '@tiptap/core';
import type { JSONContent } from '@tiptap/core';
import type { Node as ProseNode } from '@tiptap/pm/model';
import type { Transaction } from '@tiptap/pm/state';
import type { EditorDocument } from '@/types';

/**
 * Lowercases for matching without following the browser's locale, so two
 * editors count the same way (issue 539).
 */
function fold(text: string): string {
    return text.toLocaleLowerCase('en-US');
}

/** A letter or digit, for whole-word edges (issue 537). */
function isWordChar(char: string): boolean {
    return char !== '' && /[\p{L}\p{N}]/u.test(char);
}

/**
 * Whether the match at `at`..`at+length` in `folded` sits on word edges.
 */
function wholeWords(folded: string, at: number, length: number): boolean {
    const before = at === 0 ? '' : (folded[at - 1] ?? '');
    const after = folded[at + length] ?? '';

    return !isWordChar(before) && !isWordChar(after);
}

/**
 * Maps a character index in the folded (lowercased) string back to the
 * original, so a link range never shifts when lowercasing changes length
 * (issue 539).
 */
function originalIndex(original: string, foldedTarget: number): number {
    let foldedAt = 0;

    for (let i = 0; i <= original.length; i++) {
        if (foldedAt === foldedTarget) {
            return i;
        }

        if (i < original.length) {
            foldedAt += fold(original[i] ?? '').length;
        }
    }

    return original.length;
}

/**
 * Whether this text node sits inside a code block (issue 536). Inline code
 * marks are already skipped; code blocks carry no mark on their text.
 */
function inCodeBlock(editor: Editor, pos: number): boolean {
    const $pos = editor.state.doc.resolve(pos);

    for (let depth = $pos.depth; depth > 0; depth--) {
        if ($pos.node(depth).type.name === 'codeBlock') {
            return true;
        }
    }

    return false;
}

/** One match of a phrase, and whether it stands in the sentence asked for. */
type Match = { from: number; to: number; inContext: boolean };

/**
 * A block's text with one character for each of its positions, so an index
 * in it is an offset in the block; every kind of space reads as a plain one.
 */
function blockText(block: ProseNode): string {
    return block
        .textBetween(0, block.content.size, undefined, ' ')
        .replace(/\s/g, ' ');
}

/** Whether the match at `at`, in the block's own offsets, lies inside the context. */
function insideContext(
    block: ProseNode,
    at: number,
    length: number,
    context: string,
): boolean {
    const text = blockText(block);
    const folded = fold(text);
    const wanted = fold(context.replace(/\s/g, ' ').trim());
    const start = fold(text.slice(0, at)).length;
    const end = fold(text.slice(0, at + length)).length;

    for (
        let found = folded.indexOf(wanted);
        found !== -1 && found <= start;
        found = folded.indexOf(wanted, found + 1)
    ) {
        if (found + wanted.length >= end) {
            return true;
        }
    }

    return false;
}

/** Every whole-word match of the phrase outside links and code, in order. */
function matches(
    editor: Editor,
    phrase: string,
    context: string | null,
): Match[] {
    const wanted = fold(phrase);
    const found: Match[] = [];

    editor.state.doc.descendants((node, pos, parent) => {
        if (
            !node.isText ||
            node.marks.some((mark) =>
                ['link', 'code'].includes(mark.type.name),
            ) ||
            inCodeBlock(editor, pos)
        ) {
            return true;
        }

        const original = node.text ?? '';
        const folded = fold(original);

        for (
            let at = folded.indexOf(wanted);
            at !== -1;
            at = folded.indexOf(wanted, at + wanted.length)
        ) {
            if (!wholeWords(folded, at, wanted.length)) {
                continue;
            }

            const from = pos + originalIndex(original, at);
            const to = pos + originalIndex(original, at + wanted.length);

            found.push({
                from,
                to,
                inContext:
                    context === null ||
                    (parent !== null &&
                        insideContext(
                            parent,
                            from - editor.state.doc.resolve(pos).start(),
                            to - from,
                            context,
                        )),
            });
        }

        return true;
    });

    return found;
}

/** Where a link would go, in the document's own positions. */
export type LinkPlace = { from: number; to: number };

/** The words to link, as character positions in the sentence the plugin gave. */
export type WordRange = { start: number; end: number };

/** Why a link has no place: its words are gone, too few, or no longer where they were. */
export type NoPlace = 'missing' | 'fewer' | 'moved';

/**
 * Finds the `occurrence`th match of `phrase`, in text outside existing
 * links and code (marks and code blocks). Matches are whole words only,
 * counted with a locale-independent fold. Phrases split across formatting
 * marks are not matched (same limit as Teme SEO's own counter).
 *
 * With the sentence the plugin meant, a match that unsaved typing moved is
 * still found: the nth match is taken only inside that sentence, else the
 * one match that is (issue 540).
 *
 * Says why there is none: 'missing' when the phrase isn't there at all,
 * 'fewer' when it is but has fewer matches than `occurrence` (issue 1144),
 * 'moved' when no single match stands in the sentence any more.
 */
export function placeOfPhrase(
    editor: Editor,
    phrase: string,
    occurrence: number,
    context: string | null = null,
): LinkPlace | NoPlace {
    if (phrase === '' || occurrence < 1) {
        return 'missing';
    }

    const all = matches(editor, phrase, context);
    const inside = all.filter((match) => match.inContext);
    const nth = all[occurrence - 1];

    if (nth?.inContext === true) {
        return { from: nth.from, to: nth.to };
    }

    if (context !== null && inside.length === 1) {
        return { from: inside[0].from, to: inside[0].to };
    }

    if (all.length === 0) {
        return 'missing';
    }

    return context === null ? 'fewer' : 'moved';
}

/** Whether any of the range is already a link or code, which a suggested link never touches. */
function taken(editor: Editor, place: LinkPlace): boolean {
    let found = false;

    editor.state.doc.nodesBetween(place.from, place.to, (node, pos) => {
        if (
            node.isText &&
            (node.marks.some((mark) =>
                ['link', 'code'].includes(mark.type.name),
            ) ||
                inCodeBlock(editor, pos))
        ) {
            found = true;
        }

        return !found;
    });

    return found;
}

/**
 * Finds these words of a sentence in the document, by the sentence itself,
 * so words the person added or left out still land where they read them
 * (issue 1188); 'moved' when the sentence isn't there, or those words are
 * already a link or code.
 */
export function placeOfWords(
    editor: Editor,
    context: string,
    words: WordRange,
): LinkPlace | NoPlace {
    const wanted = fold(context.replace(/\s/g, ' '));
    let place: LinkPlace | null = null;

    editor.state.doc.descendants((node, pos) => {
        if (place !== null || !node.isTextblock) {
            return place === null;
        }

        const text = blockText(node);
        const folded = fold(text);

        for (
            let at = folded.indexOf(wanted);
            at !== -1 && place === null;
            at = folded.indexOf(wanted, at + 1)
        ) {
            const start = pos + 1 + originalIndex(text, at);
            const candidate = {
                from: start + words.start,
                to: start + words.end,
            };

            if (!taken(editor, candidate)) {
                place = candidate;
            }
        }

        return false;
    });

    return place ?? 'moved';
}

/**
 * Links each place to its item (rule 9: its ID, never an address), all as
 * one change the person can undo. The places are all read from the document
 * as it is, so none moves another; one that overlaps an earlier one is left
 * out, and the positions of those are returned.
 */
export function addLinks(
    editor: Editor,
    links: { place: LinkPlace; itemId: string }[],
): number[] {
    const skipped: number[] = [];
    const kept: { place: LinkPlace; itemId: string }[] = [];

    links.forEach((link, index) => {
        const overlaps = kept.some(
            (other) =>
                link.place.from < other.place.to &&
                other.place.from < link.place.to,
        );

        if (overlaps) {
            skipped.push(index);
        } else {
            kept.push(link);
        }
    });

    if (kept.length > 0) {
        // No focus(): the panel already has the editor; focus() fails headless in tests.
        let chain = editor.chain();

        for (const link of kept) {
            chain = chain
                .setTextSelection(link.place)
                .setLink({ href: `teme:content/${link.itemId}` });
        }

        chain.run();
    }

    return skipped;
}

/**
 * addLinks(), and the way back: undo() takes out these links alone, wherever
 * their words are now, and leaves everything written since. The editor's own
 * undo would take back whatever was done last (issue 1531).
 */
export function addLinksUndoable(
    editor: Editor,
    links: { place: LinkPlace; itemId: string }[],
): { skipped: number[]; undo: () => void } {
    const skipped = addLinks(editor, links);
    let ranges = links
        .filter((_, index) => !skipped.includes(index))
        .map(({ place, itemId }) => ({
            from: place.from,
            to: place.to,
            href: `teme:content/${itemId}`,
        }));

    const follow = ({ transaction }: { transaction: Transaction }) => {
        ranges = ranges
            .map((range) => ({
                ...range,
                from: transaction.mapping.map(range.from, 1),
                to: transaction.mapping.map(range.to, -1),
            }))
            .filter((range) => range.from < range.to);
    };

    editor.on('transaction', follow);

    return {
        skipped,
        undo: () => {
            editor.off('transaction', follow);

            const { tr, schema } = editor.state;

            for (const { from, to, href } of ranges) {
                editor.state.doc.nodesBetween(from, to, (node, at) => {
                    const mark = node.marks.find(
                        (each) =>
                            each.type === schema.marks.link &&
                            each.attrs.href === href,
                    );

                    if (mark !== undefined) {
                        tr.removeMark(
                            Math.max(from, at),
                            Math.min(to, at + node.nodeSize),
                            mark,
                        );
                    }
                });
            }

            editor.view.dispatch(tr);
        },
    };
}

/** Links one phrase's match, as placeOfPhrase() finds it, and says whether it did. */
export function applyLink(
    editor: Editor,
    phrase: string,
    itemId: string,
    occurrence: number,
    context: string | null = null,
): 'linked' | NoPlace {
    const place = placeOfPhrase(editor, phrase, occurrence, context);

    if (typeof place === 'string') {
        return place;
    }

    addLinks(editor, [{ place, itemId }]);

    return 'linked';
}

/** Replaces the whole document as one change the person can undo. */
export function applyBody(editor: Editor, document: EditorDocument): boolean {
    return editor
        .chain()
        .focus()
        .setContent(document as JSONContent, { emitUpdate: true })
        .run();
}

/** A document's words, a blank line between blocks, for the word diff. */
export function plainText(document: EditorDocument): string {
    const blocks: string[] = [];

    const walk = (node: JSONContent): string =>
        node.type === 'text'
            ? (node.text ?? '')
            : (node.content ?? []).map(walk).join('');

    for (const block of (document as JSONContent).content ?? []) {
        const text = walk(block).trim();

        if (text !== '') {
            blocks.push(text);
        }
    }

    return blocks.join('\n\n');
}
