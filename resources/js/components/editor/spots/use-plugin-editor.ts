import type { Editor } from '@tiptap/core';
import { useMemo, useRef } from 'react';
import { insertCard } from '@/components/editor/insert-entries';
import {
    applyBody,
    plainText,
} from '@/components/editor/plugin-panels/apply-change';
import type { PluginEditor } from '@/components/plugins/spot-props';
import type { CardManifestEntry, EditorDocument } from '@/types';

/** Where these words first stand inside one block, as document positions; null when they don't. */
export function placeOf(
    editor: Editor,
    words: string,
): { from: number; to: number } | null {
    if (words === '') {
        return null;
    }

    let place: { from: number; to: number } | null = null;

    editor.state.doc.descendants((node, pos) => {
        if (place !== null || !node.isTextblock) {
            return place === null;
        }

        // One character for each position, so an index is an offset in the block.
        const at = node
            .textBetween(0, node.content.size, undefined, '￼')
            .indexOf(words);

        if (at !== -1) {
            place = { from: pos + 1 + at, to: pos + 1 + at + words.length };
        }

        return false;
    });

    return place;
}

type Open = {
    editor: Editor | null;
    title: string;
    setTitle: (title: string) => void;
    cards: CardManifestEntry[];
    checkpoint: () => Promise<string | null>;
};

/**
 * The article as a plugin's part reads and changes it (issue 1362). One
 * object for as long as the editor is open, reading what is there at each
 * call, so a pane opened earlier never works on an old copy.
 */
export function usePluginEditor(
    item: { id: string; type: string },
    open: Open,
): PluginEditor {
    const latest = useRef(open);
    latest.current = open;
    const { id, type } = item;

    return useMemo<PluginEditor>(() => {
        const writing = () => latest.current.editor;

        return {
            item: { id, type },
            title: () => latest.current.title,
            setTitle: (title) => latest.current.setTitle(title),
            text: () => {
                const editor = writing();

                return editor === null
                    ? ''
                    : plainText(editor.getJSON() as EditorDocument);
            },
            selection: () => {
                const state = writing()?.state;

                return state === undefined
                    ? ''
                    : state.doc.textBetween(
                          state.selection.from,
                          state.selection.to,
                          '\n\n',
                      );
            },
            document: () =>
                (writing()?.getJSON() ?? {
                    type: 'doc',
                    content: [],
                }) as EditorDocument,
            setDocument: (document) => {
                const editor = writing();

                return editor !== null && applyBody(editor, document);
            },
            replace: (words, replacement) => {
                const editor = writing();
                const place = editor === null ? null : placeOf(editor, words);

                if (editor === null || place === null) {
                    return false;
                }

                // Text, never markup: it takes the formatting of the words it replaces.
                editor.view.dispatch(
                    editor.state.tr.insertText(
                        replacement,
                        place.from,
                        place.to,
                    ),
                );

                return true;
            },
            show: (words) => {
                const editor = writing();
                const place = editor === null ? null : placeOf(editor, words);

                if (editor === null || place === null) {
                    return false;
                }

                return editor
                    .chain()
                    .focus()
                    .setTextSelection(place)
                    .scrollIntoView()
                    .run();
            },
            insertImage: (mediaId) => {
                const editor = writing();
                const image = latest.current.cards.find(
                    (card) => card.name === 'image',
                );

                if (editor === null || image === undefined) {
                    return false;
                }

                insertCard(editor, image, { mediaId });

                return true;
            },
            undo: () => {
                writing()?.commands.undo();
            },
            save: async () => (await latest.current.checkpoint()) !== null,
        };
    }, [id, type]);
}
