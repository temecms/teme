import { useRef } from 'react';
import type { CSSProperties, KeyboardEvent, PointerEvent, Ref } from 'react';
import { EditedPicture } from '@/components/media/edited-picture';
import { __ } from '@/lib/i18n';
import { movedPart, resizedPart, turnedSize } from '@/lib/image-edits';
import type { Corner, ImageEdits, Part, Size } from '@/lib/image-edits';
import { cn } from '@/lib/utils';

/** Each arrow's step across and down, in parts of the picture. */
const STEPS: Record<string, [number, number]> = {
    ArrowLeft: [-0.02, 0],
    ArrowRight: [0.02, 0],
    ArrowUp: [0, -0.02],
    ArrowDown: [0, 0.02],
};

/** Each corner's handle: where it sits, and the pointer over it. */
const CORNERS: Record<Corner, string> = {
    nw: '-top-4 -left-4 cursor-nwse-resize',
    ne: '-top-4 -right-4 cursor-nesw-resize',
    sw: '-bottom-4 -left-4 cursor-nesw-resize',
    se: '-right-4 -bottom-4 cursor-nwse-resize',
};

const percent = (value: number) => `${value * 100}%`;

/**
 * The whole picture with a frame over the part that is kept (issue 79): drag
 * the frame or its corners, or move it with the arrow keys, and size it with
 * Shift held. What is left out is dimmed.
 */
export function CropFrame({
    src,
    size,
    edits,
    part,
    shape,
    frame,
    onChange,
    onCancel,
}: {
    src: string;
    /** The original's width and height. */
    size: Size;
    /** How it is turned and flipped; its crop is the frame's to set. */
    edits: ImageEdits;
    part: Part;
    /** The width over the height the frame keeps, or null for any. */
    shape: number | null;
    /** The frame, which takes the focus as it opens. */
    frame: Ref<HTMLDivElement>;
    onChange: (part: Part) => void;
    /** Escape: the crop is given up. */
    onCancel: () => void;
}) {
    const stage = useRef<HTMLDivElement>(null);
    const held = useRef<{
        corner: Corner | null;
        x: number;
        y: number;
        from: Part;
    } | null>(null);
    const turned = turnedSize(size, edits);
    const ratio = turned[0] / turned[1];

    const take = (event: PointerEvent<HTMLDivElement>) => {
        if (event.button !== 0) {
            return;
        }

        const corner = (event.target as HTMLElement).dataset.corner as
            | Corner
            | undefined;

        event.preventDefault();
        event.currentTarget.focus({ preventScroll: true });
        event.currentTarget.setPointerCapture(event.pointerId);
        held.current = {
            corner: corner ?? null,
            x: event.clientX,
            y: event.clientY,
            from: part,
        };
    };

    const drag = (event: PointerEvent<HTMLDivElement>) => {
        const from = held.current;
        const box = stage.current?.getBoundingClientRect();

        if (from === null || box === undefined) {
            return;
        }

        const across = (event.clientX - from.x) / box.width;
        const down = (event.clientY - from.y) / box.height;

        onChange(
            from.corner === null
                ? movedPart(from.from, across, down)
                : resizedPart(
                      from.from,
                      from.corner,
                      across,
                      down,
                      turned,
                      shape,
                  ),
        );
    };

    const drop = () => {
        held.current = null;
    };

    const press = (event: KeyboardEvent<HTMLDivElement>) => {
        if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            onCancel();

            return;
        }

        const step = STEPS[event.key];

        if (step === undefined) {
            return;
        }

        event.preventDefault();
        const [across, down] = step;
        onChange(
            event.shiftKey
                ? resizedPart(
                      part,
                      'se',
                      // With a shape, either arrow sizes both sides.
                      shape === null ? across : across || down,
                      down,
                      turned,
                      shape,
                  )
                : movedPart(part, across, down),
        );
    };

    return (
        <div
            ref={stage}
            data-test="crop-stage"
            style={
                {
                    '--ratio': `${turned[0]} / ${turned[1]}`,
                    '--stage-w': `min(100%, ${turned[0]}px, calc(var(--stage-h) * ${ratio}))`,
                } as CSSProperties
            }
            className="relative mx-auto aspect-(--ratio) w-(--stage-w) touch-none select-none"
        >
            <EditedPicture
                src={src}
                size={size}
                edits={edits}
                box={[0, 0, ...turned]}
                className="block size-full rounded-md"
            />
            {/* What is left out, dimmed: the whole, less the frame. */}
            <svg
                aria-hidden="true"
                viewBox="0 0 1 1"
                preserveAspectRatio="none"
                className="text-photo-scrim pointer-events-none absolute inset-0 size-full rounded-md"
            >
                <path
                    fill="currentColor"
                    fillRule="evenodd"
                    d={`M0 0H1V1H0Z M${part.x} ${part.y}h${part.w}v${part.h}h${-part.w}Z`}
                />
            </svg>
            <div
                ref={frame}
                role="application"
                tabIndex={0}
                data-test="crop-frame"
                aria-label={__(
                    'The part that is kept. Arrow keys move it; with Shift they change its size.',
                )}
                style={
                    {
                        left: percent(part.x),
                        top: percent(part.y),
                        '--frame-w': percent(part.w),
                        '--frame-h': percent(part.h),
                    } as CSSProperties
                }
                className="border-on-photo focus-visible:outline-ring absolute h-(--frame-h) w-(--frame-w) cursor-move border-2 focus-visible:outline-2 focus-visible:outline-offset-2"
                onPointerDown={take}
                onPointerMove={drag}
                onPointerUp={drop}
                onPointerCancel={drop}
                onKeyDown={press}
            >
                {['33.333%', '66.667%'].map((at) => (
                    <span key={at} aria-hidden="true">
                        <span
                            className="border-on-photo/35 pointer-events-none absolute inset-y-0 border-s"
                            style={{ left: at }}
                        />
                        <span
                            className="border-on-photo/35 pointer-events-none absolute inset-x-0 border-t"
                            style={{ top: at }}
                        />
                    </span>
                ))}
                {(Object.keys(CORNERS) as Corner[]).map((corner) => (
                    <span
                        key={corner}
                        aria-hidden="true"
                        data-corner={corner}
                        className={cn(
                            'absolute grid size-8 place-items-center',
                            CORNERS[corner],
                        )}
                    >
                        <span className="bg-on-photo shadow-raised pointer-events-none size-4 rounded-full" />
                    </span>
                ))}
            </div>
        </div>
    );
}
