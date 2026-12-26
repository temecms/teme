import { getMarkRange } from '@tiptap/core';
import type { Editor } from '@tiptap/core';
import { BubbleMenu } from '@tiptap/react/menus';
import { useCallback, useEffect, useRef, useState } from 'react';
import type { RefObject } from 'react';
import type { ComponentProps } from 'react';
import { Button } from '@/components/ui/button';
import { TextButton } from '@/components/ui/text-button';
import { __ } from '@/lib/i18n';
import { EDIT_LINK, LinkPanel } from './link-popover';
import { describeLink, useLinkSummary } from './use-link-summary';
import { isTouch } from './use-touch';

/** The bubble's plugin key, by which it is told to show, hide and move. */
const LINK_BUBBLE = 'temeLinkBubble';

/** The editors whose link form is open: the selection bubble stays away while one is. */
const forming = new WeakSet<Editor>();

/** Whether the link form is open in this editor. */
export function isLinkFormOpen(editor: Editor): boolean {
    return forming.has(editor);
}

/** Asks the editor's link bubble to open its form at the selection or caret. */
export function openLinkForm(editor: Editor): void {
    editor.view.dom.dispatchEvent(new Event(EDIT_LINK, { cancelable: true }));
}

/** What the bubble says about the link the caret is in. */
function LinkView({
    href,
    onEdit,
    onRemove,
    onClose,
    viewRef,
}: {
    href: string;
    onEdit: () => void;
    onRemove: () => void;
    /** Esc, from any button in the bubble. */
    onClose: () => void;
    /** The bubble itself, so Tab from the link can move into it. */
    viewRef: RefObject<HTMLDivElement | null>;
}) {
    const summary = useLinkSummary(href);
    const target = describeLink(href, summary);

    return (
        <div
            ref={viewRef}
            data-test="link-bubble"
            role="group"
            aria-label={__('Where this link goes')}
            className="bg-surface shadow-float relative z-(--z-float) grid w-80 max-w-full gap-2 rounded-lg p-3"
            onKeyDown={(event) => {
                if (event.key === 'Escape') {
                    event.preventDefault();
                    event.stopPropagation();
                    onClose();
                }
            }}
        >
            <div className="grid gap-0.5">
                <p
                    data-test="link-bubble-target"
                    className="text-body text-ink font-medium break-all"
                >
                    {target.heading ?? '…'}
                </p>
                <p className="text-small text-ink-3">{target.place}</p>
            </div>
            <div className="flex items-center gap-1">
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    onClick={onEdit}
                >
                    {__('Edit')}
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    onClick={onRemove}
                >
                    {__('Remove')}
                </Button>
                {target.openHref !== null && (
                    <TextButton asChild className="ml-auto">
                        <a
                            href={target.openHref}
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            {__('Open')}
                        </a>
                    </TextButton>
                )}
            </div>
        </div>
    );
}

/**
 * The link bubble: a small one right under the link text, saying where the
 * link goes (this site's own content by its title and kind, an outside
 * address as it is) with Edit, Remove and Open; Edit turns it into the link
 * form, in the same place. Ctrl K (⌘ K) and the toolbar's Link open the form
 * at the selection, or at the caret with nothing selected; Ctrl Shift K
 * removes the link; Esc closes the bubble and returns to the text.
 */
export function LinkBubble({
    editor,
    siteUrl,
}: {
    editor: Editor;
    /** The site's address, for links to the site itself. */
    siteUrl: string;
}) {
    const [editing, setEditing] = useState(false);
    const editingRef = useRef(false);
    editingRef.current = editing;
    // Where the link Esc closed the bubble on starts; that one only, until the caret leaves it (issue 1656).
    const dismissed = useRef<number | null>(null);
    const viewRef = useRef<HTMLDivElement | null>(null);
    // The link the caret is in, read when the bubble is drawn.
    const [href, setHref] = useState('');

    // Where the link the caret is in starts, or null in plain text.
    const linkStart = useCallback((): number | null => {
        const { state } = editor;

        return editor.isActive('link')
            ? (getMarkRange(state.selection.$from, state.schema.marks.link)
                  ?.from ?? null)
            : null;
    }, [editor]);

    const tell = useCallback(
        (meta: 'show' | 'hide' | 'updatePosition') => {
            editor.view.dispatch(editor.state.tr.setMeta(LINK_BUBBLE, meta));
        },
        [editor],
    );

    const startEditing = useCallback(() => {
        const current = editor.getAttributes('link').href as string | undefined;

        forming.add(editor);
        setHref(current ?? '');
        setEditing(true);
        // The selection bubble, if showing, steps aside.
        editor.view.dispatch(
            editor.state.tr.setMeta('temeSelectionBubble', 'hide'),
        );
        tell('show');
    }, [editor, tell]);

    const finish = useCallback(() => {
        forming.delete(editor);
        setEditing(false);
    }, [editor]);

    // Esc in the form: it and the bubble close, and the bubble stays shut until the caret leaves the link.
    const cancel = useCallback(() => {
        dismissed.current = linkStart();
        finish();
        tell('hide');
    }, [finish, linkStart, tell]);

    // The bubble is drawn again when its words change to the form's, and moves to fit.
    useEffect(() => {
        const frame = requestAnimationFrame(() => tell('updatePosition'));

        return () => cancelAnimationFrame(frame);
    }, [editing, tell]);

    useEffect(() => {
        const dom = editor.view.dom;
        const asked = (event: Event): void => {
            if (!event.defaultPrevented) {
                event.preventDefault();
                dismissed.current = null;
                startEditing();
            }
        };
        // Back in the text: the form closes.
        const back = (): void => {
            if (editingRef.current) {
                finish();
            }
        };
        const keys = (event: KeyboardEvent): void => {
            // Tab from a link goes into its bubble; Esc there comes back.
            if (
                event.key === 'Tab' &&
                !event.shiftKey &&
                !editingRef.current &&
                dismissed.current === null &&
                editor.isActive('link')
            ) {
                const first =
                    viewRef.current?.querySelector<HTMLElement>('button, a') ??
                    null;

                if (first !== null && first !== undefined) {
                    event.preventDefault();
                    event.stopPropagation();
                    first.focus();
                }

                return;
            }

            if (
                event.key === 'Escape' &&
                !editingRef.current &&
                editor.isActive('link')
            ) {
                dismissed.current = linkStart();
                tell('hide');
            }
        };
        const moved = (): void => {
            if (linkStart() !== dismissed.current) {
                dismissed.current = null;
            }
        };

        dom.addEventListener(EDIT_LINK, asked);
        // In the capture phase, ahead of the editor's own Tab, which goes to the block's handle.
        dom.addEventListener('keydown', keys, true);
        editor.on('focus', back);
        editor.on('selectionUpdate', moved);

        return () => {
            dom.removeEventListener(EDIT_LINK, asked);
            dom.removeEventListener('keydown', keys, true);
            editor.off('focus', back);
            editor.off('selectionUpdate', moved);
        };
    }, [editor, startEditing, finish, linkStart, tell]);

    // The link the caret is in, kept for the bubble's words.
    useEffect(() => {
        const read = (): void => {
            if (!editingRef.current) {
                setHref(
                    (editor.getAttributes('link').href as string | undefined) ??
                        '',
                );
            }
        };

        read();
        editor.on('selectionUpdate', read);
        editor.on('update', read);

        return () => {
            editor.off('selectionUpdate', read);
            editor.off('update', read);
        };
    }, [editor]);

    const shouldShow = useCallback<
        NonNullable<ComponentProps<typeof BubbleMenu>['shouldShow']>
    >(
        ({ editor: current, element, view }) => {
            if (editingRef.current) {
                return true;
            }

            return (
                !isTouch() &&
                // Asked again here: this may run before the selection's own news clears it.
                (dismissed.current === null ||
                    dismissed.current !== linkStart()) &&
                current.isActive('link') &&
                (view.hasFocus() || element.contains(document.activeElement))
            );
        },
        [linkStart],
    );

    // Under the link's text, or under the caret or selection when it is not in one.
    const placeAt = useCallback(() => {
        const { state, view } = editor;
        const { from, to } = state.selection;
        const range = getMarkRange(
            state.doc.resolve(from),
            state.schema.marks.link,
        );
        const start = range?.from ?? from;
        const end = range?.to ?? to;
        const first = view.coordsAtPos(start);
        const last = view.coordsAtPos(end, -1);
        const left = Math.min(first.left, last.left);
        const right = Math.max(first.right, last.right);
        const top = Math.min(first.top, last.top);
        const bottom = Math.max(first.bottom, last.bottom);

        return {
            getBoundingClientRect: () =>
                new DOMRect(left, top, right - left, bottom - top),
        };
    }, [editor]);

    return (
        <BubbleMenu
            editor={editor}
            pluginKey={LINK_BUBBLE}
            shouldShow={shouldShow}
            getReferencedVirtualElement={placeAt}
            options={{ placement: 'bottom-start', offset: 6 }}
        >
            {editing ? (
                <div className="shadow-float relative z-(--z-float) rounded-lg">
                    <LinkPanel
                        editor={editor}
                        siteUrl={siteUrl}
                        onDone={finish}
                        onCancel={cancel}
                    />
                </div>
            ) : (
                <LinkView
                    viewRef={viewRef}
                    href={href}
                    onEdit={startEditing}
                    onClose={() => {
                        cancel();
                        editor.commands.focus();
                    }}
                    onRemove={() => {
                        editor
                            .chain()
                            .focus()
                            .extendMarkRange('link')
                            .unsetLink()
                            .run();
                    }}
                />
            )}
        </BubbleMenu>
    );
}
