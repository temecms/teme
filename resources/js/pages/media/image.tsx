import { Head, Link, router, setLayoutProps, useHttp } from '@inertiajs/react';
import {
    ChevronLeft,
    ChevronRight,
    Crop,
    FlipHorizontal,
    RotateCw,
} from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import type { CSSProperties } from 'react';
import { showToast } from '@/components/flash-toast';
import InputError from '@/components/input-error';
import {
    failedSentence,
    savedSentence,
    useMediaSaver,
} from '@/components/media/attachment-fields';
import { CropFrame } from '@/components/media/crop-frame';
import { EditedPicture } from '@/components/media/edited-picture';
import { FocalPoint } from '@/components/media/focal-point';
import { DetailPage } from '@/components/patterns/detail-page';
import { LeaveGuard } from '@/components/patterns/leave-guard';
import { Button } from '@/components/ui/button';
import { Field } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Panel } from '@/components/ui/panel';
import { Segmented, SegmentedItem } from '@/components/ui/segmented';
import { TextButton } from '@/components/ui/text-button';
import { Textarea } from '@/components/ui/textarea';
import { __, __n } from '@/lib/i18n';
import {
    editedSize,
    flipped,
    isPlain,
    keptBox,
    movedPoint,
    NO_EDITS,
    sameEdits,
    shapedPart,
    shownBox,
    turnedRight,
    turnedSize,
} from '@/lib/image-edits';
import type { ImageEdits, Part, Point, Size } from '@/lib/image-edits';
import {
    editImage,
    edits as saveEdits,
    index as mediaIndex,
} from '@/routes/media';
import type { MediaDetailsData } from '@/types';

type ImagePage = {
    item: MediaDetailsData;
    /** The picture's place among the library's images, newest first. */
    place: {
        number: number;
        total: number;
        previous: string | null;
        next: string | null;
    };
};

/** The crops the site makes, by where each is used, and their shapes. */
function crops(): { label: string; ratio: number; shape: string }[] {
    return [
        { label: __('Lead story'), ratio: 16 / 9, shape: __('16 : 9') },
        { label: __('Lists'), ratio: 1, shape: __('1 : 1') },
        { label: __('Portrait'), ratio: 4 / 5, shape: __('4 : 5') },
        { label: __('Social card'), ratio: 1.91, shape: __('1.91 : 1') },
    ];
}

/** The shapes a crop may keep: any, the picture's own, or a width over a height. */
function shapes(): { key: string; label: string; ratio: number | null }[] {
    return [
        { key: 'any', label: __('Any shape'), ratio: null },
        { key: 'same', label: __('As it is'), ratio: null },
        { key: 'wide', label: __('16 : 9'), ratio: 16 / 9 },
        { key: 'four', label: __('4 : 3'), ratio: 4 / 3 },
        { key: 'square', label: __('1 : 1'), ratio: 1 },
        { key: 'tall', label: __('4 : 5'), ratio: 4 / 5 },
    ];
}

const within = (value: number) =>
    Number.isNaN(value) ? 50 : Math.min(100, Math.max(0, Math.round(value)));

/** What is drawn on: the picture as it was uploaded, and its size. */
const baseOf = (item: MediaDetailsData): { src: string; size: Size } | null =>
    item.edits !== null
        ? { src: item.edits.wholeUrl, size: item.edits.of }
        : item.previewUrl !== null &&
            item.width !== null &&
            item.height !== null
          ? { src: item.previewUrl, size: [item.width, item.height] }
          : null;

const editsOf = (item: MediaDetailsData): ImageEdits =>
    item.edits === null
        ? NO_EDITS
        : {
              turn: item.edits.turn,
              flip: item.edits.flip,
              crop: item.edits.crop,
          };

/**
 * Edit image: the picture large with its focal point, cropped, turned and
 * flipped from its original, which is kept (issue 79); the four crops the
 * site makes from it, its alt text, and its place among the library's images.
 * Nothing changes on the site until Save.
 */
export default function MediaImage({ item: opened, place }: ImagePage) {
    const [item, setItem] = useState(opened);
    const [edits, setEdits] = useState(editsOf(opened));
    const [focal, setFocal] = useState<Point>([opened.focalX, opened.focalY]);
    const [alt, setAlt] = useState(opened.alt ?? '');
    const [cropping, setCropping] = useState<Part | null>(null);
    const [shape, setShape] = useState('any');
    const frame = useRef<HTMLDivElement>(null);
    const cropButton = useRef<HTMLButtonElement>(null);
    // What takes the focus next: the frame as it opens, its button as it closes.
    const focusNext = useRef<'frame' | 'button' | null>(null);
    // Said by the save of the picture itself, so the save of its details says nothing more.
    const said = useRef(false);
    const { submit, setData, errors, processing } = useHttp<
        ImageEdits & { focal_x: number; focal_y: number }
    >();
    const name = item.filename || item.title;
    const base = baseOf(item);
    const saved = editsOf(item);
    const dirty = !sameEdits(edits, saved);
    const canEdit = item.can.edit && base !== null;

    const onSaved = useCallback(
        (_fresh: MediaDetailsData, focalMoved: boolean) => {
            if (said.current) {
                said.current = false;

                return;
            }

            showToast({ type: 'success', message: savedSentence(focalMoved) });
        },
        [],
    );
    const saver = useMediaSaver(opened, onSaved);

    setLayoutProps({
        breadcrumbs: [
            { title: __('Media'), href: mediaIndex() },
            { title: name, href: editImage({ media: item.id }) },
        ],
    });

    useEffect(() => {
        const next = focusNext.current;
        focusNext.current = null;

        if (next === 'frame') {
            frame.current?.focus({ preventScroll: true });
        } else if (next === 'button') {
            cropButton.current?.focus({ preventScroll: true });
        }
    }, [cropping]);

    /** Notes the focal point for the next save, but never one in a picture that isn't saved yet. */
    const note = (next: Point, on: ImageEdits) => {
        setFocal(next);

        if (sameEdits(on, saved)) {
            saver.set('focal_x', next[0]);
            saver.set('focal_y', next[1]);
        }
    };

    const moveTo = (next: Point) => note(next, edits);

    /** The picture edited another way, its focal point on the same subject. */
    const change = (next: ImageEdits) => {
        note(movedPoint(focal, edits, next), next);
        setEdits(next);
    };

    const startCrop = () => {
        focusNext.current = 'frame';
        setShape('any');
        setCropping(edits.crop ?? { x: 0.05, y: 0.05, w: 0.9, h: 0.9 });
    };

    const endCrop = (use: boolean) => {
        if (use && cropping !== null) {
            const whole = cropping.w > 0.995 && cropping.h > 0.995;
            change({ ...edits, crop: whole ? null : cropping });
        }

        focusNext.current = 'button';
        setCropping(null);
    };

    const chooseShape = (key: string) => {
        setShape(key);

        if (base === null || key === 'any') {
            return;
        }

        const size = turnedSize(base.size, edits);
        setCropping(shapedPart(size, ratioOf(key) ?? size[0] / size[1]));
    };

    /** The width over the height a crop keeps, or null for any shape. */
    const ratioOf = (key: string): number | null => {
        if (key === 'same' && base !== null) {
            const [width, height] = turnedSize(base.size, edits);

            return width / height;
        }

        return shapes().find((each) => each.key === key)?.ratio ?? null;
    };

    const toOriginal = () => {
        const was = edits;
        const wasFocal = focal;
        change(NO_EDITS);
        showToast({
            type: 'success',
            message: __('Back to the original. Save to use it.'),
            action: {
                label: __('Undo'),
                onClick: () => {
                    note(wasFocal, was);
                    setEdits(was);
                },
            },
        });
    };

    const save = async () => {
        if (!dirty) {
            saver.saveNow();

            return;
        }

        setData({ ...edits, focal_x: focal[0], focal_y: focal[1] });

        try {
            const fresh = (await submit(saveEdits({ media: item.id }))) as
                | MediaDetailsData
                | undefined;

            // Refused: its reasons are on the page.
            if (fresh === undefined) {
                return;
            }

            const uses = fresh.publishedUses;
            setItem(fresh);
            setEdits(editsOf(fresh));
            setFocal([fresh.focalX, fresh.focalY]);
            saver.set('focal_x', fresh.focalX);
            saver.set('focal_y', fresh.focalY);
            showToast({
                type: 'success',
                message:
                    uses === 0
                        ? __('Saved.')
                        : __n(
                              'Saved. The new picture shows in the :count place that uses it.|Saved. The new picture shows in the :count places that use it.',
                              uses,
                          ),
            });
            said.current = true;
            // The alt text and the rest, with the new focal point.
            saver.saveNow();
        } catch {
            showToast({ type: 'error', message: failedSentence() });
        }
    };

    const step = (id: string | null) =>
        id === null
            ? undefined
            : () => router.visit(editImage({ media: id }).url);

    const title = __('Edit image');
    // The picture with the crop as the frame has it now, for its size and the four crops.
    const drawn = cropping === null ? edits : { ...edits, crop: cropping };
    const size = base === null ? null : editedSize(base.size, drawn);
    const uses = item.publishedUses;

    return (
        <>
            <Head title={title} />
            <DetailPage
                title={title}
                showTitle
                description={
                    size !== null
                        ? __(
                              ':name · :width × :height. Click where the subject is: every crop keeps it in view.',
                              { name, width: size[0], height: size[1] },
                          )
                        : __(
                              ':name. Click where the subject is: every crop keeps it in view.',
                              { name },
                          )
                }
                panelLabel={__('Focal point and alt text')}
                actions={
                    <>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            aria-label={__('Previous image')}
                            disabled={place.previous === null}
                            onClick={step(place.previous)}
                        >
                            <ChevronLeft aria-hidden="true" />
                        </Button>
                        <span className="text-small text-ink-3 self-center tabular-nums">
                            {__(':number of :total', {
                                number: place.number,
                                total: place.total,
                            })}
                        </span>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            aria-label={__('Next image')}
                            disabled={place.next === null}
                            onClick={step(place.next)}
                        >
                            <ChevronRight aria-hidden="true" />
                        </Button>
                        <Button asChild variant="neutral">
                            <Link href={mediaIndex().url}>
                                {__('Back to media')}
                            </Link>
                        </Button>
                        <Button
                            type="button"
                            variant="primary"
                            data-test="image-save"
                            loading={processing}
                            disabled={!item.can.edit || cropping !== null}
                            onClick={() => void save()}
                        >
                            {__('Save')}
                        </Button>
                    </>
                }
                panel={
                    <Panel className="grid gap-6 p-5">
                        <section className="grid gap-3">
                            <h2 className="text-lead text-ink font-semibold">
                                {__('Focal point')}
                            </h2>
                            <div className="grid grid-cols-2 gap-3">
                                <Field
                                    htmlFor="image-across"
                                    label={__('Across (%)')}
                                >
                                    <Input
                                        id="image-across"
                                        type="number"
                                        min={0}
                                        max={100}
                                        value={focal[0]}
                                        disabled={
                                            !item.can.edit || cropping !== null
                                        }
                                        onChange={(event) =>
                                            moveTo([
                                                within(
                                                    event.target.valueAsNumber,
                                                ),
                                                focal[1],
                                            ])
                                        }
                                    />
                                </Field>
                                <Field
                                    htmlFor="image-down"
                                    label={__('Down (%)')}
                                >
                                    <Input
                                        id="image-down"
                                        type="number"
                                        min={0}
                                        max={100}
                                        value={focal[1]}
                                        disabled={
                                            !item.can.edit || cropping !== null
                                        }
                                        onChange={(event) =>
                                            moveTo([
                                                focal[0],
                                                within(
                                                    event.target.valueAsNumber,
                                                ),
                                            ])
                                        }
                                    />
                                </Field>
                            </div>
                        </section>
                        {base !== null && (
                            <section className="grid gap-3">
                                <h2 className="text-lead text-ink font-semibold">
                                    {__('How it will be cropped')}
                                </h2>
                                <div className="grid grid-cols-2 gap-3">
                                    {crops().map((crop) => (
                                        <figure
                                            key={crop.label}
                                            data-test="image-crop"
                                            style={
                                                {
                                                    '--ratio': crop.ratio,
                                                } as CSSProperties
                                            }
                                            className="grid content-start gap-1"
                                        >
                                            <EditedPicture
                                                src={base.src}
                                                size={base.size}
                                                edits={drawn}
                                                box={shownBox(
                                                    base.size,
                                                    drawn,
                                                    movedPoint(
                                                        focal,
                                                        edits,
                                                        drawn,
                                                    ),
                                                    crop.ratio,
                                                )}
                                                className="outline-img-outline aspect-(--ratio) w-full rounded-md outline-1 -outline-offset-1"
                                            />
                                            <figcaption className="text-small text-ink-2">
                                                {crop.label}{' '}
                                                <span className="text-ink-3">
                                                    {crop.shape}
                                                </span>
                                            </figcaption>
                                        </figure>
                                    ))}
                                </div>
                            </section>
                        )}
                        <Field
                            htmlFor="image-alt"
                            label={__('Alt text')}
                            error={saver.errors.alt}
                        >
                            <Textarea
                                id="image-alt"
                                rows={2}
                                value={alt}
                                disabled={!item.can.edit}
                                placeholder={__(
                                    'Describe what the picture shows',
                                )}
                                onChange={(event) => {
                                    setAlt(event.target.value);
                                    saver.set('alt', event.target.value);
                                }}
                            />
                        </Field>
                        {[
                            ...Object.entries(saver.errors).filter(
                                ([field]) => field !== 'alt',
                            ),
                            ...Object.entries(errors),
                        ].map(([field, message]) => (
                            <InputError
                                key={field}
                                role="alert"
                                message={message}
                            />
                        ))}
                    </Panel>
                }
            >
                <div
                    className="grid gap-4"
                    style={{ '--stage-h': '62vh' } as CSSProperties}
                >
                    {base === null || size === null ? (
                        <p className="text-small text-ink-2">
                            {__('Teme couldn’t make this image’s sizes.')}
                        </p>
                    ) : cropping !== null ? (
                        <CropFrame
                            src={base.src}
                            size={base.size}
                            edits={edits}
                            part={cropping}
                            shape={ratioOf(shape)}
                            frame={frame}
                            onChange={setCropping}
                            onCancel={() => endCrop(false)}
                        />
                    ) : (
                        <FocalPoint
                            src={base.src}
                            size={size}
                            picture={
                                <EditedPicture
                                    src={base.src}
                                    size={base.size}
                                    edits={edits}
                                    box={keptBox(base.size, edits)}
                                    className="outline-img-outline block size-full rounded-md outline-1 -outline-offset-1"
                                />
                            }
                            name={name}
                            value={focal}
                            disabled={!item.can.edit}
                            onChange={moveTo}
                            onLeave={() => undefined}
                        />
                    )}
                    {cropping !== null ? (
                        <div className="flex flex-wrap items-center gap-2">
                            <Segmented
                                aria-label={__('Shape')}
                                value={shape}
                                onValueChange={chooseShape}
                                className="flex-wrap"
                            >
                                {shapes().map((each) => (
                                    <SegmentedItem
                                        key={each.key}
                                        value={each.key}
                                    >
                                        {each.label}
                                    </SegmentedItem>
                                ))}
                            </Segmented>
                            <span className="flex-1" />
                            <Button
                                type="button"
                                variant="neutral"
                                onClick={() => endCrop(false)}
                            >
                                {__('Cancel')}
                            </Button>
                            <Button type="button" onClick={() => endCrop(true)}>
                                {__('Use this crop')}
                            </Button>
                        </div>
                    ) : (
                        <div className="flex flex-wrap items-center gap-2">
                            <Button
                                ref={cropButton}
                                type="button"
                                variant="neutral"
                                disabled={!canEdit}
                                onClick={startCrop}
                            >
                                <Crop aria-hidden="true" />
                                {__('Crop')}
                            </Button>
                            <Button
                                type="button"
                                variant="neutral"
                                disabled={!canEdit}
                                onClick={() => change(turnedRight(edits))}
                            >
                                <RotateCw aria-hidden="true" />
                                {__('Rotate')}
                            </Button>
                            <Button
                                type="button"
                                variant="neutral"
                                disabled={!canEdit}
                                onClick={() => change(flipped(edits))}
                            >
                                <FlipHorizontal aria-hidden="true" />
                                {__('Flip')}
                            </Button>
                            <span className="flex-1" />
                            <Button
                                type="button"
                                variant="ghost"
                                disabled={!item.can.edit}
                                onClick={() => moveTo([50, 50])}
                            >
                                {__('Centre the focal point')}
                            </Button>
                        </div>
                    )}
                    {size !== null && (
                        <p
                            role="status"
                            data-test="image-note"
                            className="text-small text-ink-3"
                        >
                            {cropping !== null
                                ? __(
                                      ':width × :height pixels. Drag the frame or its corners.',
                                      { width: size[0], height: size[1] },
                                  )
                                : !isPlain(edits)
                                  ? __(
                                        ':width × :height pixels. The original is kept.',
                                        { width: size[0], height: size[1] },
                                    )
                                  : uses > 0 &&
                                    __n(
                                        'The site shows this picture in :count place. What you change here changes there too.|The site shows this picture in :count places. What you change here changes in all of them.',
                                        uses,
                                    )}
                            {cropping === null &&
                                !isPlain(edits) &&
                                canEdit && (
                                    <>
                                        {' '}
                                        <TextButton
                                            type="button"
                                            onClick={toOriginal}
                                        >
                                            {__('Back to the original')}
                                        </TextButton>
                                    </>
                                )}
                        </p>
                    )}
                </div>
                <LeaveGuard
                    dirty={dirty || cropping !== null}
                    what={__('this picture')}
                />
            </DetailPage>
        </>
    );
}
