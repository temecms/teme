import { useEffect, useRef } from 'react';
import type { CSSProperties } from 'react';
import { ReactCrop } from 'react-image-crop';
import type { PercentCrop } from 'react-image-crop';
import 'react-image-crop/dist/ReactCrop.css';
import { EditedPicture } from '@/components/media/edited-picture';
import { __ } from '@/lib/i18n';
import { LEAST_PART, turnedSize } from '@/lib/image-edits';
import type { ImageEdits, Part, Size } from '@/lib/image-edits';

/** What a screen reader says of the frame and of each corner and side. */
const handles = () => ({
    cropArea: __('The part that is kept. Arrow keys move it.'),
    nwDragHandle: __('Top left corner. Arrow keys move it.'),
    nDragHandle: __('Top side. The up and down arrow keys move it.'),
    neDragHandle: __('Top right corner. Arrow keys move it.'),
    eDragHandle: __('Right side. The left and right arrow keys move it.'),
    seDragHandle: __('Bottom right corner. Arrow keys move it.'),
    sDragHandle: __('Bottom side. The up and down arrow keys move it.'),
    swDragHandle: __('Bottom left corner. Arrow keys move it.'),
    wDragHandle: __('Left side. The left and right arrow keys move it.'),
});

/**
 * The whole picture with a frame over the part that is kept (issue 79), by
 * react-image-crop: drag the frame, a corner or a side, draw a new frame
 * beside it, or use the arrow keys on any of them, with Shift for longer
 * steps. What is left out is dimmed. Its looks are in app.css.
 */
export function CropFrame({
    src,
    size,
    edits,
    part,
    shape,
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
    onChange: (part: Part) => void;
    /** Escape: the crop is given up. */
    onCancel: () => void;
}) {
    const stage = useRef<HTMLDivElement>(null);
    const turned = turnedSize(size, edits);

    // The frame takes the focus as it opens.
    useEffect(() => {
        stage.current
            ?.querySelector<HTMLElement>('.ReactCrop__crop-selection')
            ?.focus({ preventScroll: true });
    }, []);

    const take = ({ x, y, width, height }: PercentCrop) => {
        // A click beside the frame begins a new one with no size: the frame stays until one is drawn.
        if (width < LEAST_PART * 100 || height < LEAST_PART * 100) {
            return;
        }

        onChange({ x: x / 100, y: y / 100, w: width / 100, h: height / 100 });
    };

    return (
        <div
            ref={stage}
            data-test="crop-stage"
            style={
                {
                    '--ratio': `${turned[0]} / ${turned[1]}`,
                    '--stage-w': `min(100%, ${turned[0]}px, calc(var(--stage-h) * ${turned[0] / turned[1]}))`,
                } as CSSProperties
            }
            className="teme-crop relative mx-auto aspect-(--ratio) w-(--stage-w) touch-none select-none"
            onKeyDown={(event) => {
                if (event.key === 'Escape') {
                    event.preventDefault();
                    event.stopPropagation();
                    onCancel();
                }
            }}
        >
            <ReactCrop
                className="size-full"
                crop={{
                    unit: '%',
                    x: part.x * 100,
                    y: part.y * 100,
                    width: part.w * 100,
                    height: part.h * 100,
                }}
                aspect={shape ?? undefined}
                ruleOfThirds
                ariaLabels={handles()}
                onChange={(_pixels, percent) => take(percent)}
            >
                <EditedPicture
                    src={src}
                    size={size}
                    edits={edits}
                    box={[0, 0, ...turned]}
                    className="block size-full rounded-md"
                />
            </ReactCrop>
        </div>
    );
}
