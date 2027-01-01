import { Link, useHttp } from '@inertiajs/react';
import {
    ChevronLeft,
    ChevronRight,
    Crosshair,
    Download,
    Trash2,
} from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import type { CSSProperties, KeyboardEvent, ReactNode } from 'react';
import { ConfirmAction } from '@/components/confirm-action';
import { showToast } from '@/components/flash-toast';
import InputError from '@/components/input-error';
import {
    attachmentSize,
    failedSentence,
    MediaFields,
    mediaKind,
    savedSentence,
    useMediaSaver,
} from '@/components/media/attachment-fields';
import { PluginSpots } from '@/components/plugins/plugin-spots';
import type { MediaPartProps } from '@/components/plugins/spot-props';
import { DetailsFailed } from '@/components/media/details-failed';
import { FileAddress } from '@/components/media/file-address';
import { FocalPoint } from '@/components/media/focal-point';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Notice } from '@/components/ui/notice';
import { Progress } from '@/components/ui/progress';
import { ScrollArea } from '@/components/ui/scroll-area';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { formatDate } from '@/lib/dates';
import { __, __n } from '@/lib/i18n';
import { shownTitle } from '@/lib/titles';
import { uploadFile } from '@/lib/upload';
import type { UploadAnswer } from '@/lib/upload';
import { formatInZone } from '@/lib/zoned-time';
import {
    action as mediaAction,
    destroy as destroyMedia,
    editImage,
    original as mediaOriginal,
    replace as replaceMedia,
    show as showMedia,
    usages as mediaUsages,
} from '@/routes/media';
import type { MediaDetailsData, MediaUsage, UploadedFor } from '@/types';

/** Where a file is used, as far as it is loaded, and the cursor to more. */
type Usages = { rows: MediaUsage[]; older: string | null };

/** The picture beside its 360 of details, and the tallest it may be drawn (docs/architecture/design-system.md, section 4.36). */
const VIEWER_STYLE = {
    '--viewer-cols': 'minmax(0, 1fr) var(--detail-w)',
    '--viewer-rows': 'auto minmax(0, 1fr)',
    '--stage-h': 'calc(var(--dialog-xl-h) - 180px)',
    '--facts-cols': 'max-content minmax(0, 1fr)',
} as CSSProperties;

/** “A”, “A” and “B”, or “A”, “B” and “C”. */
function quotedList(names: string[]): string {
    const quoted = names.map((name) => __('“:name”', { name }));

    return quoted.length <= 1
        ? (quoted[0] ?? '')
        : __(':list and :last', {
              list: quoted.slice(0, -1).join(', '),
              last: quoted[quoted.length - 1],
          });
}

/** Where the item a file was uploaded for stands, in Used in's words. */
function uploadedForState(item: UploadedFor): string {
    if (item.trashed) {
        return __('in the trash');
    }

    return item.status === 'published' ? __('live') : item.status;
}

/** What a person's picture becomes while the file is in the trash (I-3410): a count, never names. */
function pictureSentence(pictureOf: number): string {
    return __n(
        '1 person uses it as their picture and shows the site’s default picture until you restore it.|:count people use it as their picture and show the site’s default picture until you restore it.',
        pictureOf,
    );
}

/**
 * What Move to trash says before it asks (I-166): nothing live, or the live
 * pages the file vanishes from, named from Used in's first page, and how
 * many people use it as their picture. Whether anything live shows it comes
 * from the file's own count, which every reference moves.
 */
export function trashSentence(
    publishedUses: number,
    usages: Usages,
    pictureOf = 0,
    siteLogo = false,
): string {
    const live = usages.rows
        .filter((usage) => usage.published)
        .map((usage) => usage.title || __('Untitled'));
    const more = usages.older !== null;
    let sentence: string;

    if (publishedUses === 0) {
        sentence = __('Nothing live uses this file.');
    } else if (live.length === 0) {
        sentence = __(
            'It appears on live items. They show nothing in its place until you restore it.',
        );
    } else if (live.length === 1 && !more) {
        sentence = __(
            'It appears on “:title”, which is live. That item shows nothing in its place until you restore it.',
            { title: live[0] },
        );
    } else if (live.length <= 3 && !more) {
        sentence = __(
            'It appears on :count live items: :list. They show nothing in its place until you restore it.',
            { count: live.length, list: quotedList(live) },
        );
    } else {
        sentence = more
            ? __(
                  'It appears on :count or more live items, among them :list. They show nothing in its place until you restore it.',
                  { count: live.length, list: quotedList(live.slice(0, 3)) },
              )
            : __(
                  'It appears on :count live items, among them :list. They show nothing in its place until you restore it.',
                  { count: live.length, list: quotedList(live.slice(0, 3)) },
              );
    }

    const logo = siteLogo
        ? ` ${__('It is the site’s logo: the header shows the site title instead until you restore it.')}`
        : '';

    return pictureOf > 0
        ? `${sentence} ${pictureSentence(pictureOf)}${logo}`
        : `${sentence}${logo}`;
}

/** What Delete permanently says before it asks: the file, how many items still refer to it, and whose picture it is. */
export function deleteSentence(
    filename: string,
    usages: Usages,
    pictureOf = 0,
): string {
    const deleted = __(
        'This deletes “:filename” and every size made from it.',
        {
            filename,
        },
    );
    const count = usages.rows.length;
    const more = usages.older !== null;
    const pictures =
        pictureOf > 0
            ? ` ${__n('1 person loses their picture.|:count people lose their picture.', pictureOf)}`
            : '';

    if (count === 0 && !more) {
        return `${deleted}${pictures} ${__('This can’t be undone.')}`;
    }

    const refer = more
        ? __(
              ':count or more items still refer to it and will show nothing in its place.',
              { count },
          )
        : __n(
              '1 item still refers to it and will show nothing in its place.|:count items still refer to it and will show nothing in its place.',
              count,
          );

    return `${deleted} ${refer}${pictures} ${__('This can’t be undone.')}`;
}

type Props = {
    id: string;
    /** The file's name as its tile says it, shown until the details arrive. */
    title: string;
    /** Where the file stands among the rows on this page. */
    position: { current: number; total: number };
    /** Steps to the file before or after; null at either end. */
    onPrevious: (() => void) | null;
    onNext: (() => void) | null;
    onClose: () => void;
    /** Hears every change made here: the fresh details, or null once the file is deleted. */
    onChanged?: (details: MediaDetailsData | null) => void;
    /** The site's time zone, which the panel's dates are shown in. */
    zone?: string;
    /** Where "Show every file uploaded for" goes. */
    uploadedForHref?: (itemId: string) => string;
};

/** A labelled icon button with its tooltip, which names its key. */
function HeadButton({
    label,
    tip,
    onClick,
    children,
    test,
}: {
    label: string;
    tip: string;
    onClick: (() => void) | null;
    children: ReactNode;
    test: string;
}) {
    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    aria-label={label}
                    data-test={test}
                    disabled={onClick === null}
                    onClick={onClick ?? undefined}
                >
                    {children}
                </Button>
            </TooltipTrigger>
            <TooltipContent>{tip}</TooltipContent>
        </Tooltip>
    );
}

/**
 * One file, open over the library (docs/architecture/design-system.md,
 * section 4.36): its picture large, with its focal point, and beside it
 * where it stands with Previous and Next, its facts, its fields, saved as
 * each is left, where it is used, and its actions. The destructive ones ask
 * first, naming what they touch (I-166). Under 1024px the details go under
 * the picture.
 */
export function MediaViewer({
    id,
    title,
    position,
    onPrevious,
    onNext,
    onClose,
    onChanged,
    zone = 'UTC',
    uploadedForHref,
}: Props) {
    const { submit } = useHttp();
    // Each is this file's only while its ID says so: stepping shows the next one loading, never the last one's details.
    const [found, setFound] = useState<MediaDetailsData | null>(null);
    const [foundIn, setFoundIn] = useState<{
        id: string;
        usages: Usages;
    } | null>(null);
    const item = found?.id === id ? found : null;
    const usages = foundIn?.id === id ? foundIn.usages : null;
    // The file whose details, or whose uses, couldn't be loaded.
    const [failedId, setFailedId] = useState<string | null>(null);
    const [usesFailedId, setUsesFailedId] = useState<string | null>(null);
    const [tries, setTries] = useState(0);
    const content = useRef<HTMLDivElement>(null);

    useEffect(() => {
        let cancelled = false;
        setFailedId(null);
        setUsesFailedId(null);

        // The details and the usages are asked for together: the details
        // draw as soon as they arrive, and Trash waits only for the usages.
        void (async () => {
            try {
                const details = (await submit(
                    showMedia({ media: id }),
                )) as MediaDetailsData;

                if (!cancelled) {
                    setFound(details);
                }
            } catch {
                if (!cancelled) {
                    setFailedId(id);
                }
            }
        })();
        void (async () => {
            try {
                const uses = (await submit(
                    mediaUsages({ media: id }),
                )) as Usages;

                if (!cancelled) {
                    setFoundIn({ id, usages: uses });
                }
            } catch {
                if (!cancelled) {
                    setUsesFailedId(id);
                }
            }
        })();

        return () => {
            cancelled = true;
        };
        // `submit` is stable enough for this; the ID is what matters.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [id, tries]);

    // The rest of Used in, a page at a time (issue 1649); another file shown meanwhile keeps its own.
    const moreUses = async (shown: Usages) => {
        try {
            const next = (await submit(
                mediaUsages({ media: id }, { query: { after: shown.older } }),
            )) as Usages;

            setFoundIn((now) =>
                now?.id === id && now.usages.older === shown.older
                    ? {
                          id,
                          usages: {
                              rows: [...shown.rows, ...next.rows],
                              older: next.older,
                          },
                      }
                    : now,
            );
        } catch {
            showToast({
                type: 'error',
                message: __('Couldn’t load where else it is used. Try again.'),
            });
        }
    };

    // ← and → step while focus is in the dialog and not in a field. Esc closes at once, where a tooltip that is open would take the first press.
    const keyDown = (event: KeyboardEvent<HTMLElement>) => {
        const target = event.target as HTMLElement;

        // A dialog drawn from here bubbles through React, not through the page.
        if (!event.currentTarget.contains(target)) {
            return;
        }

        if (event.key === 'Escape') {
            event.preventDefault();
            onClose();

            return;
        }

        if (
            target.closest(
                'input, textarea, select, [contenteditable="true"], [role="application"]',
            ) !== null
        ) {
            return;
        }

        if (event.key === 'ArrowLeft' && onPrevious !== null) {
            event.preventDefault();
            onPrevious();
        } else if (event.key === 'ArrowRight' && onNext !== null) {
            event.preventDefault();
            onNext();
        }
    };

    // At either end the button pressed can't be pressed again: focus goes to the other, never out of the dialog.
    // The browser drops focus from the button only as it next draws, so until then it is still there.
    useEffect(() => {
        const at = document.activeElement;

        if (at === document.body || at?.matches(':disabled') === true) {
            content.current?.focus();
        }
    }, [id]);

    return (
        <Dialog open onOpenChange={(next) => !next && onClose()}>
            <DialogContent
                ref={content}
                size="xl"
                aria-describedby={undefined}
                data-test="media-detail"
                className="gap-0 p-0"
                style={VIEWER_STYLE}
                onKeyDown={keyDown}
                onOpenAutoFocus={(event) => {
                    // The dialog itself, not its first button: Next's tooltip would open by itself.
                    event.preventDefault();
                    content.current?.focus();
                }}
                // The screen puts focus back on the file that was open last.
                onCloseAutoFocus={(event) => event.preventDefault()}
            >
                <DialogHeader className="px-5 pt-4 pb-3">
                    <DialogTitle className="truncate">
                        {item?.title ?? title}
                    </DialogTitle>
                </DialogHeader>
                <ScrollArea className="grid flex-1 content-start lg:grid-cols-(--viewer-cols) lg:grid-rows-(--viewer-rows) lg:content-stretch lg:overflow-hidden">
                    <div className="order-2 flex items-center gap-1 px-3 pt-3 lg:order-none lg:col-start-2 lg:row-start-1">
                        <HeadButton
                            label={__('Previous file')}
                            tip={__('Previous (←)')}
                            onClick={onPrevious}
                            test="media-detail-previous"
                        >
                            <ChevronLeft
                                aria-hidden="true"
                                className="rtl:-scale-x-100"
                            />
                        </HeadButton>
                        <HeadButton
                            label={__('Next file')}
                            tip={__('Next (→)')}
                            onClick={onNext}
                            test="media-detail-next"
                        >
                            <ChevronRight
                                aria-hidden="true"
                                className="rtl:-scale-x-100"
                            />
                        </HeadButton>
                        <span className="text-small text-ink-3 ms-1 tabular-nums">
                            {__(':current of :total', position)}
                        </span>
                    </div>
                    {item === null && failedId === id ? (
                        <div className="order-3 p-5">
                            <DetailsFailed
                                onRetry={() => setTries((count) => count + 1)}
                            >
                                {__('Teme couldn’t load this file’s details.')}
                            </DetailsFailed>
                        </div>
                    ) : item === null ? (
                        <p
                            className="text-small text-ink-3 order-3 p-5"
                            aria-busy="true"
                        >
                            {__('Loading…')}
                        </p>
                    ) : (
                        <DetailBody
                            key={item.id}
                            item={item}
                            usages={usages}
                            onRetryUsages={
                                usages === null && usesFailedId === id
                                    ? () => setTries((count) => count + 1)
                                    : null
                            }
                            onMoreUsages={
                                usages !== null && usages.older !== null
                                    ? () => moreUses(usages)
                                    : null
                            }
                            zone={zone}
                            uploadedForHref={uploadedForHref}
                            onClose={onClose}
                            onItem={(details) => {
                                setFound((shown) =>
                                    shown?.id === details.id ? details : shown,
                                );
                                onChanged?.(details);
                            }}
                            onChanged={onChanged}
                        />
                    )}
                </ScrollArea>
            </DialogContent>
        </Dialog>
    );
}

/** The panel's body for one file: kept apart so its fields' saver is this file's alone. */
function DetailBody({
    item,
    usages,
    onRetryUsages,
    onMoreUsages,
    zone,
    uploadedForHref,
    onClose,
    onItem,
    onChanged,
}: {
    item: MediaDetailsData;
    usages: Usages | null;
    /** Asks again where the file is used, once that couldn't be loaded; else null. */
    onRetryUsages: (() => void) | null;
    /** Brings the next page of where it is used; null when all are shown. */
    onMoreUsages: (() => Promise<void>) | null;
    zone: string;
    uploadedForHref?: (itemId: string) => string;
    onClose: () => void;
    /** A change to this file, shown here and told to the screen. */
    onItem: (details: MediaDetailsData) => void;
    onChanged?: (details: MediaDetailsData | null) => void;
}) {
    const { submit } = useHttp();
    const [focal, setFocal] = useState<[number, number]>([
        item.focalX,
        item.focalY,
    ]);
    const [fetchingUses, setFetchingUses] = useState(false);
    const [fileError, setFileError] = useState<string | undefined>(undefined);
    // How far a replacement is, from 0 to 1; null while none is sent.
    const [replacing, setReplacing] = useState<number | null>(null);

    // A save may finish after the panel has moved on: the screen still hears it.
    const onSaved = useCallback(
        (fresh: MediaDetailsData, focalMoved: boolean) => {
            onItem(fresh);
            showToast({ type: 'success', message: savedSentence(focalMoved) });
        },
        [onItem],
    );
    const saver = useMediaSaver(item, onSaved);

    const act = async (
        media: string,
        action: 'trash' | 'restore' | 'retry',
    ): Promise<MediaDetailsData | null> => {
        try {
            return (
                ((await submit(mediaAction({ media, action }))) as
                    | MediaDetailsData
                    | undefined) ?? null
            );
        } catch {
            showToast({ type: 'error', message: failedSentence() });

            return null;
        }
    };

    // From the panel it still shows the file; from a toast's Undo it has closed.
    const restore = async (media: string, shown: boolean) => {
        const details = await act(media, 'restore');

        if (details !== null) {
            if (shown) {
                onItem(details);
            } else {
                onChanged?.(details);
            }

            showToast({
                type: 'success',
                message: __(
                    'Restored. Every item that uses it shows it again.',
                ),
            });
        }
    };

    const trash = async () => {
        const details = await act(item.id, 'trash');

        if (details === null) {
            return;
        }

        onChanged?.(details);
        onClose();
        showToast({
            type: 'success',
            message: __('Moved “:title” to the trash.', { title: item.title }),
            action: {
                label: __('Undo'),
                onClick: () => void restore(item.id, false),
            },
        });
    };

    const destroy = async () => {
        try {
            await submit(destroyMedia({ media: item.id }));
        } catch {
            showToast({ type: 'error', message: failedSentence() });

            return;
        }

        saver.forget();
        onChanged?.(null);
        onClose();
        showToast({
            type: 'success',
            message: __('Deleted “:filename” permanently.', {
                filename: item.filename,
            }),
        });
    };

    const replace = async (file: File) => {
        setFileError(undefined);
        setReplacing(0);
        let answer: UploadAnswer;

        try {
            answer = await uploadFile(
                replaceMedia({ media: item.id }).url,
                { file },
                setReplacing,
            );
        } catch {
            setFileError(
                __(
                    'The connection dropped, so the file wasn’t replaced. Try again.',
                ),
            );

            return;
        } finally {
            setReplacing(null);
        }

        const { status, body } = answer;

        if (status === 200) {
            setFileError(undefined);
            onItem(body as unknown as MediaDetailsData);
        } else {
            setFileError(
                (
                    (body.errors as Record<string, string[]>)?.file ?? [
                        __('The file was refused.'),
                    ]
                )[0],
            );
        }
    };

    const size =
        item.width !== null && item.height !== null
            ? __(':width × :height · :size', {
                  width: item.width,
                  height: item.height,
                  size: attachmentSize(item.sizeBytes),
              })
            : attachmentSize(item.sizeBytes);

    return (
        <>
            <div className="bg-surface-3 order-1 grid min-w-0 content-center p-5 lg:order-none lg:col-start-1 lg:row-span-2 lg:row-start-1">
                {item.previewUrl && item.kind === 'image' ? (
                    <FocalPoint
                        src={item.previewUrl}
                        size={[item.width ?? 3, item.height ?? 2]}
                        name={item.title}
                        value={focal}
                        disabled={!item.can.edit}
                        onChange={(next) => {
                            setFocal(next);
                            saver.set('focal_x', next[0]);
                            saver.set('focal_y', next[1]);
                        }}
                        onLeave={saver.saveNow}
                    />
                ) : item.kind === 'image' ? (
                    item.processing === 'failed' && (
                        <p className="text-small text-ink-2">
                            {__('Teme couldn’t make this image’s sizes.')}
                        </p>
                    )
                ) : (
                    item.fileUrl && (
                        <Button asChild variant="neutral" size="sm">
                            <a
                                href={item.fileUrl}
                                target="_blank"
                                rel="noreferrer"
                                className="justify-self-start"
                            >
                                {__('Open the file')}
                            </a>
                        </Button>
                    )
                )}
            </div>
            {/* Its own scroll only beside the picture; under it, the picture and the details scroll as one. */}
            <ScrollArea className="order-3 grid content-start gap-4 px-5 pt-3 pb-5 max-lg:min-h-fit max-lg:overflow-visible lg:order-none lg:col-start-2 lg:row-start-2">
                {item.trashed && (
                    <Notice
                        tone="warn"
                        title={__('In the trash since :date.', {
                            date:
                                item.trashedAt === null
                                    ? '—'
                                    : formatInZone(item.trashedAt, zone),
                        })}
                    >
                        {__(
                            'Items that use it show nothing in its place until you restore it.',
                        )}
                    </Notice>
                )}

                <p className="text-small text-ink-3 wrap-anywhere">
                    {item.filename}
                </p>

                <dl className="text-small grid grid-cols-(--facts-cols) gap-x-4 gap-y-1">
                    <dt className="text-ink-3">{__('Type')}</dt>
                    <dd>
                        {mediaKind(item.kind)}
                        {item.extension === ''
                            ? ''
                            : ` (${item.extension.toUpperCase()})`}
                    </dd>
                    <dt className="text-ink-3">{__('Size')}</dt>
                    <dd>{size}</dd>
                    {item.fileAddress && (
                        <>
                            <dt className="text-ink-3">{__('File address')}</dt>
                            <dd>
                                <FileAddress address={item.fileAddress} />
                            </dd>
                        </>
                    )}
                    <dt className="text-ink-3">{__('Uploaded')}</dt>
                    <dd>
                        {item.uploaderName
                            ? __(':name, :date', {
                                  name: item.uploaderName,
                                  date: formatDate(item.createdAt, zone),
                              })
                            : formatDate(item.createdAt, zone)}
                    </dd>
                    <div data-test="media-uploaded-for" className="contents">
                        <dt className="text-ink-3">{__('Uploaded for')}</dt>
                        <dd className="grid gap-1">
                            {item.uploadedFor === null ? (
                                <span className="text-ink-2">
                                    {__('Not uploaded for any item.')}
                                </span>
                            ) : (
                                <>
                                    <span>
                                        {item.uploadedFor.title ||
                                            __('Untitled')}{' '}
                                        <span className="text-ink-2">
                                            —{' '}
                                            {uploadedForState(item.uploadedFor)}
                                        </span>
                                    </span>
                                    {uploadedForHref && (
                                        <Link
                                            href={uploadedForHref(
                                                item.uploadedFor.id,
                                            )}
                                            className="text-accent-ink focus-visible:outline-ring inline-flex min-h-6 items-center justify-self-start underline underline-offset-2 outline-none focus-visible:outline-2"
                                        >
                                            {__(
                                                'Show every file uploaded for “:title”',
                                                {
                                                    title:
                                                        item.uploadedFor
                                                            .title ||
                                                        __('Untitled'),
                                                },
                                            )}
                                        </Link>
                                    )}
                                </>
                            )}
                        </dd>
                    </div>
                    {item.siteLogo && (
                        <>
                            <dt className="text-ink-3">{__('Used as')}</dt>
                            <dd data-test="media-site-logo">
                                {__('The site’s logo')}
                            </dd>
                        </>
                    )}
                    {item.pictureOf > 0 && (
                        <>
                            <dt className="text-ink-3">{__('Picture of')}</dt>
                            <dd data-test="media-picture-of">
                                {__n(
                                    ':count person|:count people',
                                    item.pictureOf,
                                )}
                            </dd>
                        </>
                    )}
                </dl>

                <PluginSpots<MediaPartProps>
                    at="media"
                    position="top"
                    mediaId={item.id}
                    given={{
                        media: {
                            id: item.id,
                            title: item.title,
                            filename: item.filename,
                            kind: item.kind,
                            previewUrl: item.previewUrl,
                        },
                    }}
                />

                <fieldset disabled={!item.can.edit} className="grid gap-4">
                    <MediaFields
                        item={item}
                        saver={saver}
                        disabled={!item.can.edit}
                        onAltTextUsed={onItem}
                        group="primary"
                    />
                </fieldset>

                <section className="grid gap-2">
                    <h3 className="text-small font-semibold">
                        {__('Used in')}
                    </h3>
                    {onRetryUsages !== null ? (
                        <DetailsFailed onRetry={onRetryUsages}>
                            {__(
                                'Teme couldn’t load where this file is used, so it can’t be moved to the trash yet.',
                            )}
                        </DetailsFailed>
                    ) : usages !== null && usages.rows.length === 0 ? (
                        <p className="text-small text-ink-2">
                            {__('Not used anywhere.')}
                        </p>
                    ) : (
                        <ul
                            className="text-small grid gap-1"
                            data-test="media-used-in"
                        >
                            {(usages?.rows ?? []).map((usage) => (
                                <li key={usage.id}>
                                    {shownTitle(usage.title)}{' '}
                                    <span className="text-ink-2">
                                        —{' '}
                                        {usage.published
                                            ? __('live')
                                            : usage.status}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                    {onMoreUsages !== null && (
                        <Button
                            type="button"
                            variant="neutral"
                            size="sm"
                            className="justify-self-start"
                            loading={fetchingUses}
                            data-test="media-used-in-more"
                            onClick={() => {
                                setFetchingUses(true);
                                void onMoreUsages().finally(() =>
                                    setFetchingUses(false),
                                );
                            }}
                        >
                            {__('Show more')}
                        </Button>
                    )}
                </section>

                {/* Only on the Media screen: the server sends the parts with it. */}
                <PluginSpots<MediaPartProps>
                    at="media"
                    position="bottom"
                    mediaId={item.id}
                    given={{
                        media: {
                            id: item.id,
                            title: item.title,
                            filename: item.filename,
                            kind: item.kind,
                            previewUrl: item.previewUrl,
                        },
                    }}
                />

                <section className="flex flex-wrap gap-2">
                    {item.kind === 'image' &&
                        item.extension !== 'svg' &&
                        item.previewUrl &&
                        item.can.edit &&
                        !item.trashed && (
                            <Button asChild variant="neutral" size="sm">
                                <Link
                                    href={editImage({ media: item.id }).url}
                                    data-test="media-edit-image"
                                >
                                    <Crosshair aria-hidden="true" />
                                    {__('Edit image')}
                                </Link>
                            </Button>
                        )}
                    {item.kind === 'image' && (
                        <Button asChild variant="neutral" size="sm">
                            <a href={mediaOriginal({ media: item.id }).url}>
                                <Download aria-hidden="true" />
                                {__('Download original')}
                            </a>
                        </Button>
                    )}
                    {item.can.edit && item.processing === 'failed' && (
                        <Button
                            variant="neutral"
                            size="sm"
                            onClick={() =>
                                void act(item.id, 'retry').then(
                                    (details) =>
                                        details !== null && onItem(details),
                                )
                            }
                        >
                            {__('Try again')}
                        </Button>
                    )}
                    {item.can.delete && !item.trashed && (
                        <form
                            noValidate
                            onSubmit={(event) => {
                                event.preventDefault();
                                void trash();
                            }}
                        >
                            <ConfirmAction
                                confirmLabel={__('Move to trash')}
                                title={__('Move “:title” to the trash?', {
                                    title: item.title,
                                })}
                                description={
                                    usages === null
                                        ? ''
                                        : trashSentence(
                                              item.publishedUses,
                                              usages,
                                              item.pictureOf,
                                              item.siteLogo,
                                          )
                                }
                            >
                                <Button
                                    type="submit"
                                    size="sm"
                                    variant="danger-quiet"
                                    data-test="media-trash"
                                    aria-label={__('Move to trash')}
                                    disabled={usages === null}
                                >
                                    <Trash2 aria-hidden="true" />
                                    {__('Trash')}
                                </Button>
                            </ConfirmAction>
                        </form>
                    )}
                    {item.can.delete && item.trashed && (
                        <>
                            <Button
                                type="button"
                                size="sm"
                                variant="neutral"
                                data-test="media-restore"
                                onClick={() => void restore(item.id, true)}
                            >
                                {__('Restore')}
                            </Button>
                            <form
                                noValidate
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    void destroy();
                                }}
                            >
                                <ConfirmAction
                                    confirmLabel={__('Delete permanently')}
                                    title={__('Delete “:title” permanently?', {
                                        title: item.title,
                                    })}
                                    description={
                                        usages === null
                                            ? ''
                                            : deleteSentence(
                                                  item.filename,
                                                  usages,
                                                  item.pictureOf,
                                              )
                                    }
                                >
                                    <Button
                                        type="submit"
                                        size="sm"
                                        variant="danger-quiet"
                                        data-test="media-delete"
                                        disabled={usages === null}
                                    >
                                        {__('Delete permanently')}
                                    </Button>
                                </ConfirmAction>
                            </form>
                        </>
                    )}
                </section>

                <fieldset disabled={!item.can.edit} className="grid gap-4">
                    <MediaFields
                        item={item}
                        saver={saver}
                        disabled={!item.can.edit}
                        group="secondary"
                    />
                    {item.can.edit && !item.trashed && (
                        <Button
                            asChild
                            variant="neutral"
                            size="sm"
                            className="justify-self-start aria-disabled:pointer-events-none aria-disabled:opacity-60"
                            aria-disabled={replacing !== null || undefined}
                        >
                            <label>
                                {__('Replace…')}
                                <input
                                    type="file"
                                    hidden
                                    disabled={replacing !== null}
                                    onChange={(event) => {
                                        const file = event.target.files?.[0];

                                        if (file) {
                                            void replace(file);
                                        }

                                        event.target.value = '';
                                    }}
                                />
                            </label>
                        </Button>
                    )}
                </fieldset>
                {replacing !== null && (
                    <Progress
                        value={replacing}
                        max={1}
                        label={__('Replacing the file…')}
                    />
                )}
                <InputError message={fileError} />
            </ScrollArea>
        </>
    );
}
