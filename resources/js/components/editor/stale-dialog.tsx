import { copyText } from '@/lib/clipboard';
import { useState } from 'react';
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
import type { StaleChange } from './use-autosave';
import { formatDateTime } from '@/lib/dates';

type Node = { type?: string; text?: string; content?: Node[] };

/** The blocks whose content is words, not blocks of their own. */
const LINES = new Set(['paragraph', 'heading', 'codeBlock']);

/** The blocks whose parts each stand on a line of their own; everything else has a blank line between its parts. */
const CLOSE = new Set([
    'bulletList',
    'orderedList',
    'taskList',
    'listItem',
    'taskItem',
    'table',
]);

/**
 * A document as plain text: its words, a blank line between blocks, a new
 * line for a line break and for each list item, and a tab between a table
 * row's cells (issue 1669). Cards are left out; they are not text someone
 * typed.
 */
export function documentText(document: unknown): string {
    const walk = (node: Node): string => {
        if (node.text !== undefined) {
            return node.text;
        }

        const type = node.type ?? '';
        const parts = (node.content ?? []).map(walk);

        if (type === 'hardBreak') {
            return '\n';
        }

        if (LINES.has(type)) {
            return parts.join('');
        }

        // A cell is one place in its row, so its own lines become spaces.
        if (type === 'tableRow') {
            return parts
                .map((cell) => cell.replace(/\s+/g, ' ').trim())
                .join('\t');
        }

        return parts
            .filter((part) => part.trim() !== '')
            .join(CLOSE.has(type) ? '\n' : '\n\n');
    };

    return walk(document as Node);
}

/**
 * When a save is refused because someone else changed the article: who,
 * when, and three ways on. It never resolves itself.
 */
export function StaleDialog({
    stale,
    title,
    noun,
    document,
    onSaveAsDraft,
    onLeave,
}: {
    stale: StaleChange | null;
    title: string;
    /** What the item is called, lower case: post, page, region. */
    noun: string;
    document: unknown;
    /** Absent where a second item can't be made, as for a theme region: the choice isn't offered. */
    onSaveAsDraft?: () => Promise<string | null>;
    /** Lets the page go without asking: the person has chosen to leave their changes. */
    onLeave: () => void;
}) {
    const [copied, setCopied] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);
    const [saving, setSaving] = useState(false);

    const when = stale?.at ? formatDateTime(stale.at) : null;

    return (
        <Dialog open={stale !== null}>
            <DialogContent
                onEscapeKeyDown={(event) => event.preventDefault()}
                onInteractOutside={(event) => event.preventDefault()}
                className="[&>button:last-child]:hidden"
            >
                <DialogHeader>
                    <DialogTitle>{`Someone else changed this ${noun}`}</DialogTitle>
                    <DialogDescription>
                        {when
                            ? __(
                                  ':name saved a new version on :when, so your changes were not saved over it. Your work is still here, on this page.',
                                  { name: stale?.by ?? __('Someone'), when },
                              )
                            : __(
                                  ':name saved a new version, so your changes were not saved over it. Your work is still here, on this page.',
                                  { name: stale?.by ?? __('Someone') },
                              )}
                    </DialogDescription>
                </DialogHeader>
                <div className="text-small grid gap-2">
                    <p>
                        <strong>{__('Copy my text')}</strong>{' '}
                        {__('puts your words on the clipboard.')}{' '}
                        {onSaveAsDraft && (
                            <>
                                <strong>
                                    {__('Save mine as a new draft')}
                                </strong>{' '}
                                {__(
                                    'keeps everything you have here in a draft of its own.',
                                )}{' '}
                            </>
                        )}
                        <strong>{__('Open the current version')}</strong>{' '}
                        {__(
                            'shows theirs, and your unsaved changes here are lost.',
                        )}
                    </p>
                    {problem && (
                        <p role="alert" className="text-danger-ink">
                            {problem}
                        </p>
                    )}
                </div>
                <DialogFooter className="gap-2 sm:justify-start">
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => {
                            void copyText(
                                `${title}\n\n${documentText(document)}`,
                            ).then(
                                () => setCopied(true),
                                () =>
                                    setProblem(
                                        __(
                                            'The browser would not copy. Select the text and copy it yourself.',
                                        ),
                                    ),
                            );
                        }}
                    >
                        {copied ? __('Copied') : __('Copy my text')}
                    </Button>
                    {onSaveAsDraft && (
                        <Button
                            type="button"
                            variant="outline"
                            disabled={saving}
                            onClick={() => {
                                setSaving(true);
                                void onSaveAsDraft().then((error) => {
                                    setSaving(false);
                                    setProblem(error);
                                });
                            }}
                        >
                            {__('Save mine as a new draft')}
                        </Button>
                    )}
                    <Button
                        type="button"
                        onClick={() => {
                            onLeave();
                            window.location.reload();
                        }}
                    >
                        {__('Open the current version')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
