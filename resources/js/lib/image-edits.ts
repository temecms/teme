/** A part of a picture, each side from 0 to 1 of the picture's own. */
export type Part = { x: number; y: number; w: number; h: number };

/**
 * How a picture is changed from its original (issue 79), as ImageEdits on the
 * server applies it: turned by quarter turns to the right, then flipped left
 * to right, then cropped.
 */
export type ImageEdits = { turn: number; flip: boolean; crop: Part | null };

/** A width and a height, in pixels. */
export type Size = [number, number];

/** A place in a picture, across and down, in percent. */
export type Point = [number, number];

/** The picture as it was uploaded. */
export const NO_EDITS: ImageEdits = { turn: 0, flip: false, crop: null };

/** The smallest part of a side the crop frame keeps. */
const LEAST = 0.05;

const within = (value: number, least: number, most: number) =>
    Math.min(most, Math.max(least, value));

export const isPlain = (edits: ImageEdits) =>
    edits.turn === 0 && !edits.flip && edits.crop === null;

export const sameEdits = (a: ImageEdits, b: ImageEdits) =>
    a.turn === b.turn &&
    a.flip === b.flip &&
    (a.crop === b.crop ||
        (a.crop !== null &&
            b.crop !== null &&
            (['x', 'y', 'w', 'h'] as const).every(
                (side) => Math.abs(a.crop![side] - b.crop![side]) < 0.0001,
            )));

/** The size once turned, before the crop. */
export const turnedSize = ([width, height]: Size, edits: ImageEdits): Size =>
    edits.turn % 2 === 1 ? [height, width] : [width, height];

/** The part that is kept, in pixels of the turned picture: its left, top, width and height. */
export function keptBox(
    size: Size,
    edits: ImageEdits,
): [number, number, number, number] {
    const [width, height] = turnedSize(size, edits);

    if (edits.crop === null) {
        return [0, 0, width, height];
    }

    const left = Math.min(width - 1, Math.round(edits.crop.x * width));
    const top = Math.min(height - 1, Math.round(edits.crop.y * height));

    return [
        left,
        top,
        within(Math.round(edits.crop.w * width), 1, width - left),
        within(Math.round(edits.crop.h * height), 1, height - top),
    ];
}

/** The size readers get. */
export const editedSize = (size: Size, edits: ImageEdits): Size => {
    const [, , width, height] = keptBox(size, edits);

    return [width, height];
};

/** The SVG transform that draws the original turned and flipped. */
export function turnedTransform(
    [width, height]: Size,
    edits: ImageEdits,
): string {
    const turn = [
        '',
        `translate(${height} 0) rotate(90)`,
        `translate(${width} ${height}) rotate(180)`,
        `translate(0 ${width}) rotate(270)`,
    ][edits.turn];
    const flip = edits.flip
        ? `translate(${turnedSize([width, height], edits)[0]} 0) scale(-1 1) `
        : '';

    return `${flip}${turn}`;
}

/**
 * The part of the turned picture a copy of this shape shows, its width over
 * its height, around the focal point as near as the edges allow: FocalCrop's
 * arithmetic on the server.
 */
export function shownBox(
    size: Size,
    edits: ImageEdits,
    [across, down]: Point,
    shape: number,
): [number, number, number, number] {
    const [left, top, width, height] = keptBox(size, edits);
    const w = Math.min(width, height * shape);
    const h = w / shape;

    return [
        left + within((width * across) / 100 - w / 2, 0, width - w),
        top + within((height * down) / 100 - h / 2, 0, height - h),
        w,
        h,
    ];
}

/** Where a place in the edited picture is in the original, in parts of it. */
function inOriginal([across, down]: Point, edits: ImageEdits): Point {
    const crop = edits.crop ?? { x: 0, y: 0, w: 1, h: 1 };
    const y = crop.y + (down / 100) * crop.h;
    const cropped = crop.x + (across / 100) * crop.w;
    const x = edits.flip ? 1 - cropped : cropped;

    return (
        [
            [x, y],
            [y, 1 - x],
            [1 - x, 1 - y],
            [1 - y, x],
        ] satisfies Point[]
    )[edits.turn];
}

/** The same place once the picture is edited another way, at the nearest edge when it is cut off. */
export function movedPoint(
    point: Point,
    from: ImageEdits,
    to: ImageEdits,
): Point {
    const [u, v] = inOriginal(point, from);
    const [turnedX, y] = (
        [
            [u, v],
            [1 - v, u],
            [1 - u, 1 - v],
            [v, 1 - u],
        ] satisfies Point[]
    )[to.turn];
    const x = to.flip ? 1 - turnedX : turnedX;
    const crop = to.crop ?? { x: 0, y: 0, w: 1, h: 1 };

    return [
        within(Math.round(((x - crop.x) / crop.w) * 100), 0, 100),
        within(Math.round(((y - crop.y) / crop.h) * 100), 0, 100),
    ];
}

/** The picture as it is seen, turned once to the right. */
export const turnedRight = ({ turn, flip, crop }: ImageEdits): ImageEdits => ({
    // The flip comes after the turn, so turning what is flipped goes the other way beneath it.
    turn: (turn + (flip ? 3 : 1)) % 4,
    flip,
    crop:
        crop === null
            ? null
            : { x: 1 - crop.y - crop.h, y: crop.x, w: crop.h, h: crop.w },
});

/** The picture as it is seen, flipped left to right. */
export const flipped = ({ turn, flip, crop }: ImageEdits): ImageEdits => ({
    turn,
    flip: !flip,
    crop: crop === null ? null : { ...crop, x: 1 - crop.x - crop.w },
});

/** The crop frame moved, kept inside the picture. */
export const movedPart = (part: Part, across: number, down: number): Part => ({
    ...part,
    x: within(part.x + across, 0, 1 - part.w),
    y: within(part.y + down, 0, 1 - part.h),
});

export type Corner = 'nw' | 'ne' | 'sw' | 'se';

/**
 * The crop frame with one corner moved, the one across from it staying. With
 * a shape (its width over its height, in pixels) the frame keeps it.
 */
export function resizedPart(
    part: Part,
    corner: Corner,
    across: number,
    down: number,
    [width, height]: Size,
    shape: number | null,
): Part {
    const east = corner.endsWith('e');
    const south = corner.startsWith('s');
    const roomAcross = east ? 1 - part.x : part.x + part.w;
    const roomDown = south ? 1 - part.y : part.y + part.h;
    let w = within(part.w + (east ? across : -across), LEAST, roomAcross);
    let h = within(part.h + (south ? down : -down), LEAST, roomDown);

    if (shape !== null) {
        const tall = width / height / shape;
        h = w * tall;

        if (h > roomDown) {
            h = roomDown;
            w = h / tall;
        }
    }

    return {
        x: east ? part.x : part.x + part.w - w,
        y: south ? part.y : part.y + part.h - h,
        w,
        h,
    };
}

/** The largest frame of this shape, a little inside the picture and in its middle. */
export function shapedPart([width, height]: Size, shape: number): Part {
    const tall = width / height / shape;
    const w = tall * 0.9 > 0.9 ? 0.9 / tall : 0.9;
    const h = w * tall;

    return { x: (1 - w) / 2, y: (1 - h) / 2, w, h };
}
