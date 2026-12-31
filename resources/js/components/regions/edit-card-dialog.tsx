import { usePage } from '@inertiajs/react';
import type { JSONContent } from '@tiptap/core';
import { EditorContent } from '@tiptap/react';
import { useEffect, useRef, useState } from 'react';
import { CardSettingsOpen } from '@/components/editor/cards/card-frame';
import { useTemeEditor } from '@/components/editor/use-teme-editor';
import { ResponsiveDialogContent } from '@/components/patterns/responsive-dialog';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { __ } from '@/lib/i18n';
import type { CardManifest } from '@/types';

/**
 * One block's editor, the block alone in a document: the editor's own card
 * views and forms, with each card's settings open, so a card is edited here
 * exactly as it is in the full editor.
 */
function OneBlockEditor({
    label,
    block,
    manifest,
    siteUrl,
    onStart,
    onChange,
}: {
    label: string;
    block: JSONContent;
    manifest: CardManifest;
    siteUrl: string;
    /** The block as the editor first holds it, every attribute in place. */
    onStart: (blocks: JSONContent[]) => void;
    onChange: (blocks: JSONContent[]) => void;
}) {
    const { preferences } = usePage().props;
    const editor = useTemeEditor({
        document: { type: 'doc', content: [block] },
        cards: manifest.cards,
        embedProviders: manifest.embedProviders,
        spellcheck: preferences['editor.spellcheck'] !== false,
        smartQuotes: preferences['editor.smart_quotes'] !== false,
        siteUrl,
        onChange: (document) => onChange(document.content ?? []),
    });
    const start = useRef(onStart);

    useEffect(() => {
        if (editor !== null) {
            start.current(editor.getJSON().content ?? []);
        }
    }, [editor]);

    return (
        <CardSettingsOpen value>
            <div
                data-test="region-card-editor"
                className="border-line rounded-md border [&_.teme-prose]:min-h-24 [&_.teme-prose]:px-3"
            >
                {/* The editor's text area takes its name from here (use-teme-editor.ts). */}
                <span id="editor-body-label" className="sr-only">
                    {label}
                </span>
                <EditorContent editor={editor} />
            </div>
        </CardSettingsOpen>
    );
}

/** The blocks without the empty lines the editor keeps after a card, which aren't blocks of the region. */
function withoutEmptyLines(blocks: JSONContent[]): JSONContent[] {
    return blocks.filter(
        (block, index) =>
            !(
                block.type === 'paragraph' &&
                (block.content ?? []).length === 0 &&
                index > 0
            ),
    );
}

/**
 * Edit, on Structure › Regions: one block's form in place. Done puts what it
 * holds back in the region, in the block's place; Cancel leaves the block as
 * it was. Once something is changed, a click outside keeps the window open,
 * and closing it asks first (issue 1896).
 */
export function EditCardDialog({
    editing,
    manifest,
    siteUrl,
    onDone,
    onKeep,
    onCancel,
}: {
    /** The block being edited and what it is called; null when closed. */
    editing: { block: JSONContent; label: string } | null;
    manifest: CardManifest;
    siteUrl: string;
    /** What the block became: itself, more blocks, or none if it was deleted. */
    onDone: (blocks: JSONContent[]) => void;
    /** Done with nothing changed: the block stays as it is, a new one too. */
    onKeep: () => void;
    onCancel: () => void;
}) {
    const first = useRef<JSONContent[] | null>(null);
    const latest = useRef<JSONContent[] | null>(null);
    const [asking, setAsking] = useState(false);

    const changed = (): boolean =>
        latest.current !== null &&
        JSON.stringify(withoutEmptyLines(latest.current)) !==
            JSON.stringify(withoutEmptyLines(first.current ?? []));

    const forget = () => {
        first.current = null;
        latest.current = null;
        setAsking(false);
    };

    const leave = () => {
        forget();
        onCancel();
    };

    const askToLeave = () => (changed() ? setAsking(true) : leave());

    return (
        <Dialog
            open={editing !== null}
            onOpenChange={(open) => {
                if (!open) {
                    askToLeave();
                }
            }}
        >
            <ResponsiveDialogContent
                size="lg"
                data-test="edit-card-dialog"
                onInteractOutside={(event) => {
                    if (changed()) {
                        event.preventDefault();
                    }
                }}
            >
                <DialogHeader>
                    <DialogTitle>
                        {__('Edit :card', { card: editing?.label ?? '' })}
                    </DialogTitle>
                    <DialogDescription>
                        {__(
                            'Changes show in the region when you choose Done, and are saved as a draft. Readers see them once you publish.',
                        )}
                    </DialogDescription>
                </DialogHeader>
                {editing !== null && (
                    <OneBlockEditor
                        key={String(editing.block.attrs?.id ?? '')}
                        label={editing.label}
                        block={editing.block}
                        manifest={manifest}
                        siteUrl={siteUrl}
                        onStart={(blocks) => {
                            first.current = blocks;
                        }}
                        onChange={(blocks) => {
                            latest.current = blocks;
                        }}
                    />
                )}
                <DialogFooter>
                    <Button
                        type="button"
                        variant="neutral"
                        onClick={askToLeave}
                    >
                        {__('Cancel')}
                    </Button>
                    <Button
                        type="button"
                        data-test="edit-card-done"
                        onClick={() => {
                            const blocks = latest.current;
                            forget();

                            if (blocks === null) {
                                onKeep();

                                return;
                            }

                            onDone(withoutEmptyLines(blocks));
                        }}
                    >
                        {__('Done')}
                    </Button>
                </DialogFooter>
                <Dialog open={asking} onOpenChange={setAsking}>
                    <DialogContent size="sm" data-test="edit-card-leave">
                        <DialogHeader>
                            <DialogTitle>
                                {__('Leave without saving?')}
                            </DialogTitle>
                            <DialogDescription>
                                {__(
                                    'Your changes to :what are not saved, and leaving discards them.',
                                    { what: editing?.label ?? '' },
                                )}
                            </DialogDescription>
                        </DialogHeader>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="neutral"
                                data-test="edit-card-stay"
                                onClick={() => setAsking(false)}
                            >
                                {__('Keep editing')}
                            </Button>
                            <Button
                                type="button"
                                variant="danger"
                                data-test="edit-card-discard"
                                onClick={leave}
                            >
                                {__('Discard and leave')}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            </ResponsiveDialogContent>
        </Dialog>
    );
}
