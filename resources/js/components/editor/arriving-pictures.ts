import type { Schema, Node as ProseMirrorNode } from '@tiptap/pm/model';
import { Slice, Fragment } from '@tiptap/pm/model';
import { dropPoint } from '@tiptap/pm/transform';
import type { EditorView } from '@tiptap/pm/view';
import { ulid } from '@/lib/ulid';
import { PASTED_IMAGE } from './pasted-images';

/** A picture on its way in from the person's computer. */
export type ArrivingPicture = { file: File; alt: string | null };

/** Each one by the key its place in the article carries; it is let go of once it is in. */
export const arriving = new Map<string, ArrivingPicture>();

/** How far each one is, from 0 to 1, and why it stopped: kept beside its file, so whichever view draws its place shows them (issue 1658). */
export type ArrivingState = { progress: number; problem: string | null };

const WAITING: ArrivingState = { progress: 0, problem: null };
const states = new Map<string, ArrivingState>();
const listeners = new Set<() => void>();

export function arrivingState(key: string): ArrivingState {
    return states.get(key) ?? WAITING;
}

export function tellArriving(
    key: string,
    change: Partial<ArrivingState>,
): void {
    states.set(key, { ...arrivingState(key), ...change });
    listeners.forEach((listener) => listener());
}

export function onArriving(listener: () => void): () => void {
    listeners.add(listener);

    return () => listeners.delete(listener);
}

/** Lets go of a picture that is in, or was removed. */
export function letGo(key: string): void {
    arriving.delete(key);
    states.delete(key);
}

/** The pictures among a paste's or a drop's files. */
export function picturesOf(files: FileList | undefined | null): File[] {
    return Array.from(files ?? []).filter((file) =>
        file.type.startsWith('image/'),
    );
}

/**
 * The pictures a paste carries as files, with the alt text they came with:
 * a screenshot, files copied from a folder, or a picture copied from a page.
 * A paste with words in it is text, whatever picture of it comes along, as
 * from a word processor, so it has none.
 */
export function pastedPictures(data: DataTransfer | null): ArrivingPicture[] {
    const files = picturesOf(data?.files);
    const html = data?.getData('text/html') ?? '';

    if (files.length === 0 || html === '') {
        return files.map((file) => ({ file, alt: null }));
    }

    const page = new DOMParser().parseFromString(html, 'text/html');

    if (
        (page.body.textContent ?? '').trim() !== '' ||
        page.querySelectorAll('img').length !== files.length
    ) {
        return [];
    }

    return files.map((file, at) => ({
        file,
        alt:
            page
                .querySelectorAll('img')
                [at].getAttribute('alt')
                ?.trim()
                .slice(0, 1000) || null,
    }));
}

/** A name to find it by in the library: a clipboard calls every picture image.png. */
function named(file: File): File {
    if (file.name !== '' && !/^image\.\w+$/i.test(file.name)) {
        return file;
    }

    const day = new Date().toISOString().slice(0, 10);

    return new File(
        [file],
        `pasted-${day}.${file.type.split('/')[1]?.replace(/\W.*$/, '') ?? 'png'}`,
        { type: file.type },
    );
}

function places(
    schema: Schema,
    pictures: ArrivingPicture[],
): ProseMirrorNode[] {
    const node = schema.nodes[PASTED_IMAGE];

    return pictures.map(({ file, alt }) => {
        const key = ulid();
        arriving.set(key, { file: named(file), alt });

        return node.create({ alt, upload: key });
    });
}

/**
 * Holds a place for each picture, where the cursor is or at `at`, and leaves
 * the uploading to the places' own views. Kept out of the undo history: the
 * card that takes the place is the edit.
 */
export function placePictures(
    view: EditorView,
    pictures: ArrivingPicture[],
    at: number | null = null,
): void {
    const { state } = view;
    const slice = new Slice(
        Fragment.fromArray(places(state.schema, pictures)),
        0,
        0,
    );
    const tr = state.tr;

    if (at === null) {
        tr.replaceSelection(slice);
    } else {
        const point = dropPoint(state.doc, at, slice) ?? at;
        tr.replace(point, point, slice);
    }

    view.dispatch(tr.setMeta('addToHistory', false).scrollIntoView());
}
