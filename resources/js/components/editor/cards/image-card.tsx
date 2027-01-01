import { useHttp } from '@inertiajs/react';
import type { ReactNodeViewProps } from '@tiptap/react';
import { AlertTriangle, Link as LinkIcon } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import LinkedContentController from '@/actions/App/Http/Admin/Contents/LinkedContentController';
import { DetailsFailed } from '@/components/media/details-failed';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { Segmented, SegmentedItem } from '@/components/ui/segmented';
import { SelectField } from '@/components/ui/select-field';
import { Skeleton } from '@/components/ui/skeleton';
import { __ } from '@/lib/i18n';
import { largest, variant } from '@/lib/media-urls';
import { hostOf } from '@/lib/social-networks';
import { shownTitle } from '@/lib/titles';
import { cn } from '@/lib/utils';
import type { LinkedContent } from '@/types';
import {
    imageLinkAllowed,
    isFragment,
    isSitePath,
    linkTarget,
} from '../link-address';
import { LinkForm } from '../link-popover';
import { useMediaPicker } from '../pick-media';
import type { MediaPickerOptions } from '../pick-media';
import { CaptionEditor, CaptionSetting, captionText } from './card-caption';
import type { CardCaptionValue } from './card-caption';
import { CardField, CardFrame, TextSetting } from './card-frame';
import { CardPluginSettings } from './core-card-plugin-settings';
import { isMissingAlt } from '../rail/checks';
import {
    optionsFor,
    useCardEnvironment,
    useUploadTarget,
} from './card-environment';
import type { CardSettingsProps } from './card-environment';
import { imageCredit } from './image-credit';

type ImageAttrs = {
    mediaId: string | null;
    /** An outside picture's address: another site's, or the old site's while an import brings the file. */
    source: string | null;
    sourceWidth: number | null;
    sourceHeight: number | null;
    alt: string | null;
    decorative: boolean | null;
    caption: CardCaptionValue;
    credit: string | null;
    /** No credit under the picture here, neither its own nor the library's. */
    hideCredit?: boolean | null;
    width: string | null;
    /** Where the image links, as a text link stores it, or null. */
    href?: string | null;
    newTab?: boolean | null;
    sponsored?: boolean | null;
};

const WIDTHS: Record<string, string> = {
    column: 'max-w-full',
    wide: 'max-w-full -mx-2',
    full: 'max-w-full -mx-3',
};

/**
 * An image card as it will look: the image at its stored width, its caption
 * typed in place under it, and an alt-text row shown while the card is
 * selected or the alt text is missing. When selected, the header offers
 * Replace and the widths. A new card opens the library at once, and closing
 * it without choosing removes the card, so no card is left naming no image.
 * An outside picture, which an import left at another site's address, or at
 * the old site's while it copies the file, names that site, and Replace
 * swaps it for a library image.
 */
export function ImageCard({
    node,
    selected,
    updateAttributes,
    deleteNode,
}: ReactNodeViewProps) {
    const { media, loading, failed, addMedia, manifest } = useCardEnvironment();
    const attrs = node.attrs as ImageAttrs;
    const item = attrs.mediaId ? media[attrs.mediaId] : undefined;
    const uploadedFor = useUploadTarget();
    const [altFocused, setAltFocused] = useState(false);
    const altId = useId();
    const pick = (caller: 'insert' | 'replace'): MediaPickerOptions => ({
        caller,
        multi: false,
        uploadedFor,
        onInsert: (ids) => {
            void addMedia(ids);
            updateAttributes({
                mediaId: ids[0],
                source: null,
                sourceWidth: null,
                sourceHeight: null,
            });
        },
        // A new card closed without a choice is removed, so none names no image.
        onClose: caller === 'insert' ? deleteNode : undefined,
    });
    const { open, picker } = useMediaPicker(
        attrs.mediaId || attrs.source ? null : pick('insert'),
    );
    const missingAlt = item !== undefined && isMissingAlt(attrs, item);
    const widths = optionsFor(manifest, 'image', 'width');
    const href = attrs.href ?? '';
    const credit = imageCredit(attrs, item);

    return (
        <>
            <CardFrame
                label={__('Image')}
                selected={selected}
                onReplace={() =>
                    open(
                        pick(
                            attrs.mediaId || attrs.source
                                ? 'replace'
                                : 'insert',
                        ),
                    )
                }
                replaceLabel={__('Replace the image')}
                onRemove={deleteNode}
                preview={captionText(attrs.caption) || (item?.title ?? '')}
                tools={
                    <>
                        <ImageLinkButton
                            attrs={attrs}
                            update={updateAttributes}
                        />
                        {widths.length > 0 && (
                            <Segmented
                                aria-label={__('Width')}
                                value={attrs.width ?? 'column'}
                                onValueChange={(width) =>
                                    updateAttributes({ width })
                                }
                            >
                                {widths.map((width) => (
                                    <SegmentedItem
                                        key={width.value}
                                        value={width.value}
                                    >
                                        {__(width.label)}
                                    </SegmentedItem>
                                ))}
                            </Segmented>
                        )}
                    </>
                }
                settings={
                    <ImageSettings
                        attrs={node.attrs}
                        update={updateAttributes}
                    />
                }
            >
                {item ? (
                    <figure
                        className={cn(
                            'relative',
                            WIDTHS[attrs.width ?? 'column'],
                        )}
                    >
                        <img
                            src={
                                variant(item.variants, 'w1280') ??
                                largest(item.variants) ??
                                ''
                            }
                            alt={
                                attrs.decorative
                                    ? ''
                                    : (attrs.alt ?? '').trim() ||
                                      (item.alt ?? '')
                            }
                            width={item.width}
                            height={item.height}
                            className="h-auto w-full rounded-sm"
                        />
                        {href !== '' && (
                            <ImageLinkChip
                                href={href}
                                sponsored={attrs.sponsored === true}
                            />
                        )}
                        <figcaption className="mt-1 flex items-baseline gap-2">
                            <CaptionEditor
                                value={attrs.caption}
                                placeholder={__('Add a caption')}
                                label={__('Caption')}
                                onChange={(caption) =>
                                    updateAttributes({ caption })
                                }
                                className="text-small text-ink-2 min-w-0 flex-1"
                            />
                            {credit !== '' && (
                                <span
                                    data-slot="card-credit"
                                    className="text-caption text-ink-3 max-w-1/2 wrap-anywhere uppercase"
                                >
                                    {credit}
                                </span>
                            )}
                        </figcaption>
                        {(selected || missingAlt || altFocused) && (
                            <div
                                data-slot="card-alt"
                                className="mt-1 flex items-center gap-2"
                                onFocus={() => setAltFocused(true)}
                                onBlur={() => setAltFocused(false)}
                            >
                                {missingAlt && (
                                    <span className="text-small text-warn-ink flex shrink-0 items-center gap-1">
                                        <AlertTriangle className="size-4" />
                                        {__('Alt text missing')}
                                    </span>
                                )}
                                <Label htmlFor={altId} className="shrink-0">
                                    {__('Alt text')}
                                </Label>
                                <Input
                                    id={altId}
                                    value={attrs.alt ?? ''}
                                    placeholder={item.alt ?? ''}
                                    onChange={(event) =>
                                        updateAttributes({
                                            alt: event.target.value,
                                        })
                                    }
                                    className="h-(--ctl-h-sm)"
                                />
                            </div>
                        )}
                    </figure>
                ) : attrs.source ? (
                    <figure
                        className={cn(
                            'relative',
                            WIDTHS[attrs.width ?? 'column'],
                        )}
                    >
                        <img
                            src={attrs.source}
                            alt={attrs.decorative ? '' : (attrs.alt ?? '')}
                            width={attrs.sourceWidth ?? undefined}
                            height={attrs.sourceHeight ?? undefined}
                            referrerPolicy="no-referrer"
                            className="h-auto w-full rounded-sm"
                        />
                        {href !== '' && (
                            <ImageLinkChip
                                href={href}
                                sponsored={attrs.sponsored === true}
                            />
                        )}
                        <figcaption className="text-small text-ink-2 mt-1">
                            <span data-test="image-card-outside">
                                {__('Shown from :host', {
                                    host: hostOf(attrs.source),
                                })}
                            </span>
                            {captionText(attrs.caption) !== ''
                                ? ` · ${captionText(attrs.caption)}`
                                : ''}
                        </figcaption>
                    </figure>
                ) : attrs.mediaId && loading.includes(attrs.mediaId) ? (
                    <Skeleton aria-busy="true" className="aspect-3/2 w-full" />
                ) : attrs.mediaId && failed.includes(attrs.mediaId) ? (
                    <DetailsFailed
                        onRetry={() => void addMedia([attrs.mediaId ?? ''])}
                    >
                        {__('This image couldn’t be loaded just now.')}
                    </DetailsFailed>
                ) : (
                    <p className="text-small text-ink-2">
                        {attrs.mediaId
                            ? __(
                                  'This image is no longer in the library, so the site shows nothing here. Replace it or remove the card.',
                              )
                            : __('Choose an image from the library.')}
                    </p>
                )}
            </CardFrame>
            {picker}
        </>
    );
}

/** The titles of articles an image links to, once asked, for its chip. */
const linkedTitles = new Map<string, string | null>();

/**
 * Where an image's link leads, in words: the item's title for a link to an
 * article on this site, something on this site for another link by ID, and
 * the host or path for an address.
 */
function useLinkPlace(href: string): string {
    const { submit } = useHttp();
    // The latest submit, read in the effect: it changes with every state of the request.
    const ask = useRef(submit);
    ask.current = submit;
    const target = linkTarget(href);
    const articleId = target?.kind === 'content' ? target.id : null;
    const [, setAnswered] = useState(0);

    useEffect(() => {
        if (articleId === null || linkedTitles.has(href)) {
            return;
        }

        let live = true;

        void (
            ask.current(
                LinkedContentController({ query: { ids: [articleId] } }),
            ) as Promise<Record<string, LinkedContent>>
        )
            .then((found) => {
                const title = found[articleId]?.title;

                linkedTitles.set(href, title ? shownTitle(title) : null);
            })
            .catch(() => linkedTitles.set(href, null))
            .finally(() => {
                if (live) {
                    setAnswered((count) => count + 1);
                }
            });

        return () => {
            live = false;
        };
    }, [articleId, href]);

    if (target !== null) {
        return linkedTitles.get(href) ?? __('something on this site');
    }

    if (isFragment(href) || isSitePath(href)) {
        return href;
    }

    try {
        return new URL(href).host;
    } catch {
        return href;
    }
}

/** The chip on a linked image: where it links, and whether it was paid for. */
function ImageLinkChip({
    href,
    sponsored,
}: {
    href: string;
    sponsored: boolean;
}) {
    const place = useLinkPlace(href);

    return (
        <Badge
            variant="outline"
            data-test="image-link-chip"
            className="bg-surface absolute top-2 right-2 left-2"
        >
            <LinkIcon aria-hidden="true" />
            <span className="truncate">
                {__('Links to :place', { place })}
                {sponsored ? ` · ${__('Sponsored')}` : ''}
            </span>
        </Badge>
    );
}

/**
 * The image card's Link: the same link box as text links, under the
 * button, with the sponsored tick below it, which waits for Apply as the
 * rest of the box does. A link chosen for this site is stored by its ID
 * (rule 9), and an address only on the web.
 */
function ImageLinkButton({
    attrs,
    update,
}: {
    attrs: ImageAttrs;
    update: (attrs: Record<string, unknown>) => void;
}) {
    const [open, setOpen] = useState(false);
    const current = attrs.href ?? '';
    // Held here until Apply, like the address and the new tab.
    const [sponsored, setSponsored] = useState(attrs.sponsored === true);
    const tickId = useId();
    const siteUrl = useCardEnvironment().siteUrl ?? '';
    const place = useLinkPlace(current);

    return (
        <Popover
            open={open}
            onOpenChange={(next) => {
                if (next) {
                    setSponsored(attrs.sponsored === true);
                }

                setOpen(next);
            }}
        >
            <PopoverTrigger asChild>
                <Button
                    type="button"
                    variant="ghost"
                    size="xs"
                    data-test="image-link-button"
                    aria-pressed={current !== ''}
                >
                    <LinkIcon />
                    {__('Link')}
                </Button>
            </PopoverTrigger>
            <PopoverContent
                align="start"
                className="w-auto p-0"
                aria-label={__('Link the image')}
                onOpenAutoFocus={(event) => event.preventDefault()}
            >
                <LinkForm
                    current={current}
                    currentLabel={place}
                    newTab={attrs.newTab === true}
                    siteUrl={siteUrl}
                    allows={imageLinkAllowed}
                    onApply={(href, label, newTab) => {
                        // The title it was chosen by, for the chip until the editor is opened again.
                        if (
                            linkTarget(href) !== null &&
                            !linkedTitles.has(href)
                        ) {
                            linkedTitles.set(href, label);
                        }

                        update({ href, newTab, sponsored });
                        setOpen(false);
                    }}
                    onRemove={() => {
                        update({ href: null, newTab: false, sponsored: false });
                        setOpen(false);
                    }}
                    onCancel={() => setOpen(false)}
                >
                    <div className="grid gap-1">
                        <div className="flex items-center gap-2">
                            <Checkbox
                                id={tickId}
                                data-test="image-link-sponsored"
                                checked={sponsored}
                                onCheckedChange={(checked) =>
                                    setSponsored(checked === true)
                                }
                                aria-describedby={`${tickId}-hint`}
                            />
                            <Label htmlFor={tickId}>
                                {__('Sponsored or affiliate link')}
                            </Label>
                        </div>
                        <p
                            id={`${tickId}-hint`}
                            className="text-small text-ink-3 pl-6"
                        >
                            {__(
                                'Search engines are told this link was paid for.',
                            )}
                        </p>
                    </div>
                </LinkForm>
            </PopoverContent>
        </Popover>
    );
}

/** An image card's settings, in the card's panel or the rail's inspector. */
export function ImageSettings({
    attrs: raw,
    update: updateAttributes,
}: CardSettingsProps) {
    const { media, manifest } = useCardEnvironment();
    const item =
        typeof raw.mediaId === 'string' ? media[raw.mediaId] : undefined;
    const attrs = raw as ImageAttrs;
    const hidden = attrs.hideCredit === true;
    let creditHint: string | undefined;

    if (hidden) {
        creditHint = item?.credit
            ? __(
                  'Readers see no credit under this picture. It stays in the library.',
              )
            : __('Readers see no credit under this picture.');
    } else if (item?.credit) {
        creditHint = __("Leave empty to use the library's: “:credit”.", {
            credit: item.credit,
        });
    }

    return (
        <>
            <TextSetting
                label={__('Alt text')}
                hint={
                    item?.alt
                        ? __("Leave empty to use the library's: “:alt”.", {
                              alt: item.alt,
                          })
                        : __(
                              'What the image shows, for someone who cannot see it.',
                          )
                }
                value={attrs.alt}
                onChange={(alt) => updateAttributes({ alt })}
                multiline
            />
            <div className="flex items-center gap-2">
                <Checkbox
                    id={`${String(raw.id)}-decorative`}
                    checked={attrs.decorative === true}
                    onCheckedChange={(checked) =>
                        updateAttributes({
                            decorative: checked === true,
                        })
                    }
                />
                <Label htmlFor={`${String(raw.id)}-decorative`}>
                    {__('Decorative: it adds nothing a reader would miss')}
                </Label>
            </div>
            <CaptionSetting
                label={__('Caption')}
                value={attrs.caption}
                onChange={(caption) => updateAttributes({ caption })}
            />
            <TextSetting
                label={__('Credit')}
                hint={creditHint}
                value={attrs.credit}
                onChange={(credit) => updateAttributes({ credit })}
                disabled={hidden}
            />
            {(hidden || item?.credit) && (
                <div className="flex items-center gap-2">
                    <Checkbox
                        id={`${String(raw.id)}-hide-credit`}
                        data-test="image-hide-credit"
                        checked={hidden}
                        onCheckedChange={(checked) =>
                            updateAttributes({ hideCredit: checked === true })
                        }
                    />
                    <Label htmlFor={`${String(raw.id)}-hide-credit`}>
                        {__('Show no credit here')}
                    </Label>
                </div>
            )}
            <CardField label={__('Width')}>
                {(props) => (
                    <SelectField
                        {...props}
                        value={attrs.width ?? 'column'}
                        onValueChange={(width) => updateAttributes({ width })}
                        options={optionsFor(manifest, 'image', 'width')}
                        className="w-full max-w-40"
                    />
                )}
            </CardField>
            <CardPluginSettings
                card="image"
                attrs={raw}
                update={updateAttributes}
            />
        </>
    );
}
