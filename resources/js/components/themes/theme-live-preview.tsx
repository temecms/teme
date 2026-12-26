import { Monitor, Smartphone, Tablet } from 'lucide-react';
import type { CSSProperties } from 'react';
import { Button } from '@/components/ui/button';
import { Segmented, SegmentedItem } from '@/components/ui/segmented';
import { SelectField } from '@/components/ui/select-field';
import { Spinner } from '@/components/ui/spinner';
import { StatusPill } from '@/components/ui/status-pill';
import { __ } from '@/lib/i18n';

export type PreviewWidth = 'phone' | 'tablet' | 'desktop';

/** The frame's width for each button; desktop fills the pane. */
const WIDTHS: Record<PreviewWidth, string> = {
    phone: '390px',
    tablet: '820px',
    desktop: '100%',
};

/**
 * The split view's top bar: Close, the theme's name and whether it is the
 * active theme, what is waiting, the page to show and the frame's width; for a
 * theme only being previewed, what visitors still see, and Activate.
 */
export function PreviewTopBar({
    name,
    active,
    preview = null,
    status,
    pages,
    pageKey,
    onPage,
    width,
    onWidth,
    onClose,
}: {
    name: string;
    active: boolean;
    /** Set while the theme is only being previewed: the one visitors still see, null for none, and what Activate does. */
    preview?: { visitorsSee: string | null; onActivate: () => void } | null;
    status: string;
    pages: { key: string; label: string }[];
    pageKey: string;
    onPage: (key: string) => void;
    width: PreviewWidth;
    onWidth: (width: PreviewWidth) => void;
    onClose: () => void;
}) {
    return (
        <header
            data-test="live-preview-top"
            className="bg-surface border-edge flex flex-wrap items-center gap-3 border-b px-4 py-2"
        >
            <Button
                type="button"
                variant="neutral"
                size="sm"
                data-test="theme-settings-back"
                onClick={onClose}
            >
                {__('Close')}
            </Button>
            <h1 className="text-lead text-ink font-semibold">{name}</h1>
            {active && <StatusPill tone="ok">{__('Active theme')}</StatusPill>}
            {preview !== null && (
                <StatusPill tone="info" data-test="live-preview-only">
                    {preview.visitorsSee === null
                        ? __('Preview. Visitors still see plain pages')
                        : __('Preview. Visitors still see :name', {
                              name: preview.visitorsSee,
                          })}
                </StatusPill>
            )}
            <p
                className="text-small text-ink-2 min-w-0 flex-1"
                role="status"
                aria-live="polite"
                data-test="live-preview-status"
            >
                {status}
            </p>
            <SelectField
                aria-label={__('Page')}
                className="w-44"
                value={pageKey}
                options={pages.map((page) => ({
                    value: page.key,
                    label: page.label,
                }))}
                onValueChange={onPage}
            />
            <Segmented
                aria-label={__('Width')}
                value={width}
                onValueChange={(next) => onWidth(next as PreviewWidth)}
            >
                <SegmentedItem
                    value="phone"
                    aria-label={__('Phone')}
                    title={__('Phone')}
                >
                    <Smartphone aria-hidden="true" className="size-4" />
                </SegmentedItem>
                <SegmentedItem
                    value="tablet"
                    aria-label={__('Tablet')}
                    title={__('Tablet')}
                >
                    <Tablet aria-hidden="true" className="size-4" />
                </SegmentedItem>
                <SegmentedItem
                    value="desktop"
                    aria-label={__('Desktop')}
                    title={__('Desktop')}
                >
                    <Monitor aria-hidden="true" className="size-4" />
                </SegmentedItem>
            </Segmented>
            {preview !== null && (
                <Button
                    type="button"
                    size="sm"
                    data-test="theme-activate"
                    onClick={preview.onActivate}
                >
                    {__('Activate')}
                    <span className="sr-only"> {name}</span>
                </Button>
            )}
        </header>
    );
}

/**
 * The live site in a frame at the chosen width, covered while it reloads
 * after a setting that changes how the page is built. An admin on another
 * address than the site cannot frame it: it offers the preview in a new tab,
 * and says why.
 */
export function PreviewFrame({
    url,
    reloads,
    width,
    covered,
    onLoaded,
    sameOrigin,
    onOpenTab,
}: {
    url: string | null;
    /** Counts the links made, so the frame reloads even on the same address. */
    reloads: number;
    width: PreviewWidth;
    covered: boolean;
    onLoaded: () => void;
    sameOrigin: boolean;
    onOpenTab: () => void;
}) {
    if (!sameOrigin) {
        return (
            <div
                data-test="live-preview-fallback"
                className="text-body text-ink-2 grid place-content-center justify-items-center gap-3 p-8 text-center"
            >
                <p className="max-w-sm">
                    {__(
                        'This screen is on a different address than your site, so the site can’t show beside the settings. Open the preview in a new tab instead.',
                    )}
                </p>
                <Button type="button" variant="neutral" onClick={onOpenTab}>
                    {__('Open the preview in a new tab')}
                </Button>
            </div>
        );
    }

    return (
        <div className="bg-surface-2 relative grid h-full justify-items-center p-4">
            {url !== null && (
                <iframe
                    key={`${reloads}`}
                    title={__('Preview of the site')}
                    src={url}
                    data-test="live-preview-frame"
                    onLoad={onLoaded}
                    style={{ '--frame-w': WIDTHS[width] } as CSSProperties}
                    className="bg-page border-edge h-full min-h-96 w-(--frame-w) max-w-full rounded-md border"
                />
            )}
            {(covered || url === null) && (
                <div
                    data-test="live-preview-cover"
                    role="status"
                    className="bg-surface-2/85 absolute inset-0 grid place-content-center justify-items-center gap-2"
                >
                    <Spinner className="size-5" />
                    <p className="text-body text-ink-2">
                        {__('Reloading the preview…')}
                    </p>
                </div>
            )}
        </div>
    );
}

/**
 * The foot bar under the settings: how many changes wait to go live, Discard
 * and Save (which publishes). Save shows a spinner while it works.
 */
export function PreviewFootBar({
    count,
    saving,
    onDiscard,
    onSave,
}: {
    count: number;
    saving: boolean;
    onDiscard: () => void;
    onSave: () => void;
}) {
    return (
        <footer
            data-test="live-preview-foot"
            className="bg-surface border-edge flex flex-wrap items-center gap-3 border-t px-4 py-3"
        >
            <p className="text-body min-w-0 flex-1 font-medium">
                {count === 0
                    ? __('No changes waiting')
                    : count === 1
                      ? __('1 change not saved')
                      : __(':count changes not saved', { count })}
            </p>
            <Button
                type="button"
                variant="neutral"
                data-test="design-discard"
                disabled={count === 0 || saving}
                onClick={onDiscard}
            >
                {__('Discard')}
            </Button>
            <Button
                type="button"
                data-test="design-publish"
                disabled={count === 0 || saving}
                onClick={onSave}
            >
                {saving && <Spinner className="size-4" />}
                {__('Save')}
            </Button>
        </footer>
    );
}
