import { usePage } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState } from 'react';
import type { CSSProperties, PropsWithChildren } from 'react';
import { Page } from '@/components/patterns/page';
import { SettingsFrameContext } from '@/components/patterns/settings-frame';
import { PluginSpots } from '@/components/plugins/plugin-spots';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useFoundField } from '@/hooks/use-found-field';
import { SectionLinks } from './section-links';

/** The side column beside the page from 1024px: 200 wide, the page taking the rest. */
const COLUMNS = {
    '--settings-cols': '200px minmax(0, 1fr)',
} as CSSProperties;

/**
 * The frame of every Settings page (docs/architecture/design-system.md,
 * 4.42): the page's title and line across the full width, then the page
 * alone. From 1024px a page of several sections has links to them at its
 * side; the list of pages is on Settings, one step back (issue 1336).
 */
export default function SettingsLayout({ children }: PropsWithChildren) {
    const page = usePage();
    const { currentUrl } = useCurrentUrl();
    const [head, setHead] = useState<HTMLElement | null>(null);
    const [saved, setSaved] = useState(false);
    const main = useRef<HTMLDivElement>(null);
    const path = currentUrl.split(/[?#]/)[0];

    // "Saved just now" belongs to the page it was said on.
    useEffect(() => setSaved(false), [path]);

    const frame = useMemo(() => ({ head, saved, setSaved }), [head, saved]);

    useFoundField(page.url);

    return (
        <SettingsFrameContext.Provider value={frame}>
            <Page>
                <div ref={setHead} data-test="settings-head" />
                <div
                    className="grid grid-cols-[minmax(0,1fr)] gap-6 lg:gap-8 lg:has-data-[test=settings-sections]:grid-cols-(--settings-cols)"
                    style={COLUMNS}
                >
                    <aside className="hidden min-w-0 lg:self-start lg:has-data-[test=settings-sections]:sticky lg:has-data-[test=settings-sections]:top-4 lg:has-data-[test=settings-sections]:block">
                        <SectionLinks main={main} />
                    </aside>

                    <div className="grid min-w-0 content-start gap-6">
                        <PluginSpots<object>
                            at="settings-page"
                            position="top"
                            given={{}}
                        />
                        <div ref={main} className="min-w-0">
                            {children}
                        </div>
                        {/* Parts of plugins, each saving what is its own (issue 1362). */}
                        <PluginSpots<object>
                            at="settings-page"
                            position="bottom"
                            given={{}}
                        />
                    </div>
                </div>
            </Page>
        </SettingsFrameContext.Provider>
    );
}
