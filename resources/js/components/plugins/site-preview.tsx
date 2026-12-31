import { useCallback, useEffect, useRef, useState } from 'react';
import type { CSSProperties } from 'react';
import { ErrorState } from '@/components/ui/error-state';
import { Segmented, SegmentedItem } from '@/components/ui/segmented';
import { __ } from '@/lib/i18n';
import { site as sitePreview } from '@/routes/plugins/area';

export type SitePreviewProps = {
    /** Your plugin's code. */
    plugin: string;
    /** The markup readers get, as your PHP writes it. Drawn again at each change; no script in it runs. */
    html: string;
    /** One output under contributes.styles whose stylesheet to use; every one of the plugin's without it. */
    output?: string;
    /** What the frame shows, for a screen reader. */
    title?: string;
};

type Scheme = 'light' | 'dark';

/** The widths a page is drawn at, before it is made to fit. */
const WIDTHS = { phone: 390, wide: 1100 } as const;

/** Where the markup goes in the frame's page, or null while it loads or when it couldn't be. */
const slotOf = (frame: HTMLIFrameElement | null): HTMLElement | null =>
    frame?.contentDocument?.getElementById('teme-preview-slot') ?? null;

/** What the frame's page holds, the slot and the sample words around it. */
const pageOf = (frame: HTMLIFrameElement | null): HTMLElement | null =>
    slotOf(frame)?.closest('main') ?? null;

/**
 * A plugin's public markup as readers would see it (issue 1908): in a frame,
 * with the active theme's colours, fonts and stylesheet and the plugin's own,
 * light or dark where the theme follows the reader, at a phone's width or a
 * computer's. A picture of the page: nothing in it can be pressed.
 */
export function SitePreview({ plugin, html, output, title }: SitePreviewProps) {
    const frame = useRef<HTMLIFrameElement>(null);
    const room = useRef<HTMLDivElement>(null);
    const [state, setState] = useState<'loading' | 'ready' | 'failed'>(
        'loading',
    );
    const [tries, setTries] = useState(0);
    // Counts the pages loaded: each new one, as for another output, is empty again.
    const [loads, setLoads] = useState(0);
    // The theme's own: only one that follows the reader has both to show.
    const [both, setBoth] = useState(false);
    const [scheme, setScheme] = useState<Scheme>('light');
    const [width, setWidth] = useState<keyof typeof WIDTHS>('phone');
    const [space, setSpace] = useState<number>(WIDTHS.phone);
    const [height, setHeight] = useState(0);
    const scale = Math.min(1, space / WIDTHS[width]);

    const measure = useCallback(() => {
        const page = pageOf(frame.current);

        if (page !== null) {
            setHeight(page.offsetTop + page.offsetHeight);
        }
    }, []);

    useEffect(() => {
        const box = room.current;

        if (box === null) {
            return;
        }

        const observer = new ResizeObserver(() => setSpace(box.clientWidth));
        observer.observe(box);

        return () => observer.disconnect();
    }, []);

    // Its height follows what is in it: the markup, the width, and fonts and pictures that come late.
    useEffect(() => {
        const page = state === 'ready' ? pageOf(frame.current) : null;

        if (page === null) {
            return;
        }

        const observer = new ResizeObserver(measure);
        observer.observe(page);

        return () => observer.disconnect();
    }, [state, loads, measure]);

    useEffect(() => {
        const slot = slotOf(frame.current);

        if (state === 'ready' && slot !== null) {
            slot.innerHTML = html;
            measure();
        }
    }, [state, loads, html, measure]);

    useEffect(() => {
        const page = frame.current?.contentDocument?.documentElement;

        if (state === 'ready' && both && page) {
            page.dataset.scheme = scheme;
        }
    }, [state, loads, both, scheme]);

    const onLoad = () => {
        if (slotOf(frame.current) === null) {
            setState('failed');

            return;
        }

        setBoth(
            frame.current?.contentDocument?.documentElement.dataset.scheme ===
                'auto',
        );
        setState('ready');
        setLoads((count) => count + 1);
    };

    return (
        <div className="grid gap-3" data-slot="site-preview">
            <div className="flex flex-wrap items-center gap-2">
                {both && (
                    <Segmented
                        aria-label={__('Colours')}
                        value={scheme}
                        onValueChange={(next) => setScheme(next as Scheme)}
                    >
                        <SegmentedItem value="light">
                            {__('Light')}
                        </SegmentedItem>
                        <SegmentedItem value="dark">{__('Dark')}</SegmentedItem>
                    </Segmented>
                )}
                <Segmented
                    aria-label={__('Width')}
                    value={width}
                    onValueChange={(next) =>
                        setWidth(next as keyof typeof WIDTHS)
                    }
                >
                    <SegmentedItem value="phone">{__('Phone')}</SegmentedItem>
                    <SegmentedItem value="wide">{__('Computer')}</SegmentedItem>
                </Segmented>
            </div>
            <div ref={room} className="min-w-0">
                {state === 'failed' ? (
                    <ErrorState
                        message={__(
                            'The preview couldn’t be shown. The rest of this page is unaffected.',
                        )}
                        onRetry={() => {
                            setState('loading');
                            setTries((count) => count + 1);
                        }}
                    />
                ) : (
                    <div
                        className="border-line mx-auto h-(--preview-h) w-(--preview-w) max-w-full overflow-hidden rounded-md border"
                        style={
                            {
                                '--preview-w': `${Math.floor(WIDTHS[width] * scale)}px`,
                                '--preview-h': `${Math.ceil(Math.max(height, 80) * scale)}px`,
                            } as CSSProperties
                        }
                    >
                        <iframe
                            key={`${output ?? ''}-${tries}`}
                            ref={frame}
                            title={title ?? __('Preview of the site')}
                            src={sitePreview.url(
                                { code: plugin },
                                {
                                    query:
                                        output === undefined ? {} : { output },
                                },
                            )}
                            // No script of the theme's or in the markup runs; the admin only writes into it.
                            sandbox="allow-same-origin"
                            onLoad={onLoad}
                            className="h-(--frame-h) w-(--frame-w) max-w-none origin-top-left scale-(--frame-k) rtl:origin-top-right"
                            style={
                                {
                                    '--frame-w': `${WIDTHS[width]}px`,
                                    '--frame-h': `${Math.max(height, 80)}px`,
                                    '--frame-k': scale,
                                } as CSSProperties
                            }
                        />
                    </div>
                )}
            </div>
            <p className="text-small text-ink-3">
                {__('The site’s own theme, its colours and fonts.')}
            </p>
        </div>
    );
}
