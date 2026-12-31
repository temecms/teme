import { turnedTransform } from '@/lib/image-edits';
import type { ImageEdits, Size } from '@/lib/image-edits';

/**
 * A picture drawn turned and flipped from its original, and only the part in
 * `box` of it (issue 79): what readers get, before anything is saved. An SVG,
 * so the file may come from another host.
 */
export function EditedPicture({
    src,
    size,
    edits,
    box,
    className,
}: {
    /** The picture as it was uploaded, at any size. */
    src: string;
    /** The original's width and height. */
    size: Size;
    edits: ImageEdits;
    /** Left, top, width and height, in pixels of the turned picture. */
    box: [number, number, number, number];
    className?: string;
}) {
    return (
        <svg
            aria-hidden="true"
            viewBox={box.join(' ')}
            preserveAspectRatio="none"
            className={className}
        >
            <image
                href={src}
                width={size[0]}
                height={size[1]}
                preserveAspectRatio="none"
                transform={turnedTransform(size, edits) || undefined}
            />
        </svg>
    );
}
