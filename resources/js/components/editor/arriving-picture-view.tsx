import type { Editor } from '@tiptap/core';
import { NodeViewWrapper } from '@tiptap/react';
import { useCallback, useEffect, useSyncExternalStore } from 'react';
import { showToast } from '@/components/flash-toast';
import { Button } from '@/components/ui/button';
import { Progress } from '@/components/ui/progress';
import { __ } from '@/lib/i18n';
import { ulid } from '@/lib/ulid';
import { uploadFile } from '@/lib/upload';
import type { UploadAnswer } from '@/lib/upload';
import { store as storeMedia } from '@/routes/media';
import {
    arriving,
    arrivingState,
    letGo,
    onArriving,
    tellArriving,
} from './arriving-pictures';
import { useCardEnvironment } from './cards/card-environment';
import { PASTED_IMAGE } from './pasted-images';

/** The keys being sent now, so a view drawn again doesn't send its file twice. */
const sending = new Set<string>();

/** Where the place with this key is now, or null once it was removed. */
function placeOf(editor: Editor, key: string): number | null {
    let found: number | null = null;

    editor.state.doc.descendants((node, pos) => {
        if (node.type.name === PASTED_IMAGE && node.attrs.upload === key) {
            found = pos;
        }

        return found === null;
    });

    return found;
}

/**
 * Puts the Image card where the place was, as the one step Undo takes back:
 * an empty line takes the place first, out of the history, so Undo never
 * brings back a place whose picture has gone.
 */
function settle(editor: Editor, key: string, mediaId: string): boolean {
    const pos = editor.isDestroyed ? null : placeOf(editor, key);
    const image = editor.schema.nodes.image;

    if (pos === null || image === undefined) {
        return false;
    }

    editor.view.dispatch(
        editor.state.tr
            .replaceWith(
                pos,
                pos + 1,
                editor.schema.nodes.paragraph.create({ id: ulid() }),
            )
            .setMeta('addToHistory', false),
    );
    editor.view.dispatch(
        editor.state.tr.replaceWith(
            pos,
            pos + 2,
            image.create({
                id: ulid(),
                mediaId,
                alt: arriving.get(key)?.alt ?? null,
            }),
        ),
    );
    letGo(key);

    return true;
}

/** The words for a picture that didn't go in. */
function reason({ status, body }: UploadAnswer): string {
    const errors = (body.errors ?? {}) as Record<string, string[]>;

    if (status === 403) {
        return __(
            'You can’t add files to the media library. Ask an editor to add this picture.',
        );
    }

    return errors.file?.[0] ?? __('The upload failed.');
}

/**
 * The place of a picture pasted or dropped from the person's computer (issue
 * 1370): its name and how far it is, then the Image card. A file the library
 * has already is used from there. One that fails says why, with Try again.
 */
export function ArrivingPictureView({
    editor,
    uploadKey,
    remove,
    selected,
}: {
    editor: Editor;
    uploadKey: string;
    remove: () => void;
    selected: boolean;
}) {
    const { addMedia, uploadedFor } = useCardEnvironment();
    const { progress, problem } = useSyncExternalStore(onArriving, () =>
        arrivingState(uploadKey),
    );
    const picture = arriving.get(uploadKey);
    const target = uploadedFor.id;

    const send = useCallback(async () => {
        const waiting = arriving.get(uploadKey);

        if (waiting === undefined || sending.has(uploadKey)) {
            return;
        }

        sending.add(uploadKey);
        tellArriving(uploadKey, { problem: null });

        try {
            const answer = await uploadFile(
                storeMedia().url,
                { file: waiting.file, uploaded_for: target },
                (progress) => tellArriving(uploadKey, { progress }),
            );
            const duplicate = answer.body.duplicate as
                | { id?: string }
                | undefined;
            const id = answer.status === 409 ? duplicate?.id : answer.body.id;

            if (
                (answer.status === 201 || answer.status === 409) &&
                typeof id === 'string'
            ) {
                await addMedia([id]);

                if (settle(editor, uploadKey, id)) {
                    showToast({
                        type: 'success',
                        message: __(
                            'The picture is in your article and in Media. Describe it for readers who can’t see it.',
                        ),
                    });
                }
            } else {
                tellArriving(uploadKey, { problem: reason(answer) });
            }
        } catch {
            tellArriving(uploadKey, {
                problem: __(
                    'Teme couldn’t reach the server. Check your connection, then try again.',
                ),
            });
        } finally {
            sending.delete(uploadKey);
        }
    }, [addMedia, editor, target, uploadKey]);

    useEffect(() => {
        // Its place was moved after it failed: it waits for Try again.
        if (arrivingState(uploadKey).problem === null) {
            void send();
        }
        // Once, when its place appears; Try again calls it after that.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    return (
        <NodeViewWrapper
            role="group"
            aria-label={__('Picture on its way')}
            aria-busy={problem === null}
            data-arriving-picture=""
            data-selected={selected || undefined}
            contentEditable={false}
            className="border-edge bg-surface data-[selected]:outline-accent my-2 grid gap-2 rounded-lg border border-dashed px-3 py-3 data-[selected]:outline-2"
        >
            <p className="text-small break-all">
                {picture === undefined
                    ? __('This picture didn’t arrive. Paste it again.')
                    : __('Adding :name…', { name: picture.file.name })}
            </p>
            {picture !== undefined && problem === null && (
                <Progress
                    value={Math.round(progress * 100)}
                    label={__('Adding :name…', { name: picture.file.name })}
                />
            )}
            {problem !== null && (
                <p role="alert" className="text-small text-danger-ink">
                    {problem}
                </p>
            )}
            {(problem !== null || picture === undefined) && (
                <div className="flex flex-wrap gap-2">
                    {picture !== undefined && (
                        <Button
                            type="button"
                            size="sm"
                            onClick={() => void send()}
                        >
                            {__('Try again')}
                        </Button>
                    )}
                    <Button
                        type="button"
                        size="sm"
                        variant="ghost"
                        onClick={() => {
                            letGo(uploadKey);
                            remove();
                        }}
                    >
                        {__('Remove')}
                    </Button>
                </div>
            )}
        </NodeViewWrapper>
    );
}
