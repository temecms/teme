import type { ReactNodeViewProps } from '@tiptap/react';
import { DetailsFailed } from '@/components/media/details-failed';
import { SelectField } from '@/components/ui/select-field';
import { __, __n } from '@/lib/i18n';
import { largest, variant } from '@/lib/media-urls';
import { cn } from '@/lib/utils';
import { CardField, CardFrame } from './card-frame';
import { CardPluginSettings } from './core-card-plugin-settings';
import {
    optionsFor,
    useCardEnvironment,
    useUploadTarget,
} from './card-environment';
import { useMediaPicker } from '../pick-media';
import type { MediaPickerOptions } from '../pick-media';
import type { CardSettingsProps } from './card-environment';
import { CaptionSetting, captionText } from './card-caption';
import type { CardCaptionValue } from './card-caption';

type GalleryAttrs = {
    mediaIds: string[] | null;
    caption: CardCaptionValue;
    layout: string | null;
};

/**
 * A gallery card as it will look: its images in a grid or a row, and the
 * caption. A new card opens the library at once, and closing it without
 * choosing removes the card.
 */
export function GalleryCard({
    node,
    selected,
    updateAttributes,
    deleteNode,
}: ReactNodeViewProps) {
    const { media, loading, failed, addMedia } = useCardEnvironment();
    const attrs = node.attrs as GalleryAttrs;
    const ids = attrs.mediaIds ?? [];
    const items = ids.flatMap((id) => (media[id] ? [media[id]] : []));
    // Not here and not gone: still on their way, or couldn't be asked for.
    const waiting = ids.filter((id) => !media[id] && loading.includes(id));
    const unreached = ids.filter((id) => !media[id] && failed.includes(id));
    const gone = ids.length - items.length - waiting.length - unreached.length;
    const uploadedFor = useUploadTarget();
    const pick = (adding: boolean): MediaPickerOptions => ({
        caller: 'gallery',
        multi: true,
        action: adding ? __('Insert gallery') : __('Use these images'),
        uploadedFor,
        onInsert: (chosen) => {
            void addMedia(chosen);
            updateAttributes({ mediaIds: chosen.slice(0, 24) });
        },
        // A new card closed without a choice is removed.
        onClose: adding ? deleteNode : undefined,
    });
    const { open, picker } = useMediaPicker(
        ids.length === 0 ? pick(true) : null,
    );
    const tooFew = ids.length < 2;

    return (
        <>
            <CardFrame
                label={__('Gallery')}
                selected={selected}
                warning={
                    tooFew
                        ? {
                              label: __('Needs two images'),
                              onClick: () => open(pick(ids.length === 0)),
                          }
                        : null
                }
                onReplace={() => open(pick(ids.length === 0))}
                replaceLabel={__("Choose the gallery's images")}
                onRemove={deleteNode}
                settings={
                    <GallerySettings
                        attrs={node.attrs}
                        update={updateAttributes}
                    />
                }
            >
                {items.length > 0 ? (
                    <figure>
                        <ul
                            className={cn(
                                'gap-2',
                                attrs.layout === 'row'
                                    ? 'flex overflow-hidden'
                                    : 'grid grid-cols-3',
                            )}
                        >
                            {items.map((item, index) => (
                                <li key={ids[index]} className="min-w-0">
                                    <img
                                        src={
                                            variant(item.variants, 'w640') ??
                                            largest(item.variants) ??
                                            ''
                                        }
                                        alt={item.alt ?? ''}
                                        width={item.width}
                                        height={item.height}
                                        className="aspect-square h-auto w-full rounded-sm object-cover"
                                    />
                                </li>
                            ))}
                        </ul>
                        {captionText(attrs.caption) !== '' && (
                            <figcaption className="text-ink-2 text-small mt-2">
                                {captionText(attrs.caption)}
                            </figcaption>
                        )}
                    </figure>
                ) : waiting.length > 0 ? (
                    <div
                        aria-busy="true"
                        className="bg-surface-2 h-32 w-full rounded-sm motion-safe:animate-pulse"
                    />
                ) : unreached.length > 0 ? null : (
                    <p className="text-ink-2 text-small">
                        {ids.length > 0
                            ? __(
                                  'These images are no longer in the library, so the site shows nothing here.',
                              )
                            : __('Choose two or more images from the library.')}
                    </p>
                )}
                {unreached.length > 0 && (
                    <DetailsFailed onRetry={() => void addMedia(unreached)}>
                        {__n(
                            ':count image couldn’t be loaded just now.|:count images couldn’t be loaded just now.',
                            unreached.length,
                        )}
                    </DetailsFailed>
                )}
                {gone > 0 && items.length > 0 && (
                    <p className="text-ink-2 text-caption mt-2">
                        {__(
                            ':count of the images are no longer in the library and are left out.',
                            { count: gone },
                        )}
                    </p>
                )}
            </CardFrame>
            {picker}
        </>
    );
}

/** A gallery card's settings, in the card's panel or the rail's inspector. */
export function GallerySettings({
    attrs: raw,
    update: updateAttributes,
}: CardSettingsProps) {
    const { manifest } = useCardEnvironment();
    const attrs = raw as GalleryAttrs;

    return (
        <>
            <CaptionSetting
                label={__('Caption')}
                value={attrs.caption}
                onChange={(caption) => updateAttributes({ caption })}
            />
            <CardField label={__('Layout')}>
                {(props) => (
                    <SelectField
                        {...props}
                        value={attrs.layout ?? 'grid'}
                        onValueChange={(layout) => updateAttributes({ layout })}
                        options={optionsFor(manifest, 'gallery', 'layout')}
                        className="h-8.5 w-full max-w-40"
                    />
                )}
            </CardField>
            <CardPluginSettings
                card="gallery"
                attrs={raw}
                update={updateAttributes}
            />
        </>
    );
}
