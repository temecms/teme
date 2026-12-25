import { Head, setLayoutProps } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { type ComponentType, useEffect, useState } from 'react';
import { ProposalsBlock } from '@/components/ai/proposals-block';
import { PluginAreaPage } from '@/components/patterns/plugin-area-page';
import { ErrorState } from '@/components/ui/error-state';
import { __ } from '@/lib/i18n';
import { areaPages, useAreaTrail } from '@/lib/plugin-area';
import type { PluginAreaPageProps } from '@/types/plugin-area';

/** What the server gives a plugin's own page: its plugin, and the page's files and words. */
type OwnPageProps = {
    plugin: { code: string; name: string; label: string };
    ownPage: {
        id: string;
        label: string;
        icon: string;
        place: string;
        script: string;
        style: string | null;
        actUrl: string;
        /** Whether core draws its approval block for the plugin's AI proposals beside the plugin's part. */
        proposals: boolean;
    };
    /** The plugin's one page around this one: its picture and its tabs, this one open (issue 1758). */
    frame: Pick<PluginAreaPageProps, 'plugin' | 'area' | 'tabs'> | null;
    data: Record<string, unknown>;
    failed: boolean;
};

/** The plugin's default export: the component its page draws. */
type PluginPage = ComponentType;

/**
 * A plugin's own admin page (issue 821): its stylesheet is linked in the cascade
 * layer below core's, its script is imported on demand from the address the
 * server gave, and its default export is drawn inside PluginAreaPage, which owns
 * the frame, the width and the boundary that keeps a failure to one line naming
 * the plugin. It is one of the tabs of the plugin's one page (issue 1758). The
 * plugin draws its own header from the kit, so the frame's title is hidden and
 * the page's label still names the document and the breadcrumbs.
 */
export default function OwnPage({
    plugin,
    ownPage,
    frame,
    failed,
}: OwnPageProps) {
    const [Drawn, setDrawn] = useState<PluginPage | null>(null);
    const [loadFailed, setLoadFailed] = useState(false);

    const shown = frame?.plugin ?? { code: plugin.code, name: plugin.label };
    const tabs = frame?.tabs ?? [];

    setLayoutProps({ breadcrumbs: useAreaTrail({ plugin: shown, tabs }) });

    useEffect(() => {
        if (ownPage.style === null) {
            return;
        }

        const link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = ownPage.style;
        document.head.appendChild(link);

        return () => link.remove();
    }, [ownPage.style]);

    useEffect(() => {
        let cancelled = false;

        import(/* @vite-ignore */ ownPage.script)
            .then((loaded: { default?: unknown }) => {
                if (cancelled) {
                    return;
                }

                if (typeof loaded.default !== 'function') {
                    setLoadFailed(true);

                    return;
                }

                setDrawn(() => loaded.default as PluginPage);
            })
            .catch(() => {
                if (!cancelled) {
                    setLoadFailed(true);
                }
            });

        return () => {
            cancelled = true;
        };
    }, [ownPage.script]);

    return (
        <>
            <Head title={__('Plugin page: :title', { title: ownPage.label })} />
            <PluginAreaPage
                plugin={shown}
                title={ownPage.label}
                areaLabel={shown.name}
                description={frame?.area.description || undefined}
                navigation={frame?.area.navigation}
                pages={areaPages(shown, tabs, null)}
            >
                <div
                    className={
                        ownPage.proposals
                            ? 'grid gap-6 lg:grid-cols-2'
                            : undefined
                    }
                    data-test="own-page-columns"
                >
                    <div
                        className="grid content-start gap-3"
                        data-test="own-page-plugin-part"
                    >
                        {ownPage.proposals ? (
                            <p className="text-small text-ink-3">
                                {__(':name draws this part', {
                                    name: plugin.name,
                                })}
                            </p>
                        ) : null}
                        {loadFailed || failed ? (
                            <ErrorState
                                className="pt-5"
                                message={__(
                                    'Couldn’t show this page of :name. The rest of the admin is unaffected.',
                                    { name: plugin.name },
                                )}
                            />
                        ) : null}
                        {Drawn !== null ? <Drawn /> : null}
                    </div>
                    {ownPage.proposals ? (
                        <div
                            className="grid content-start gap-3"
                            data-test="own-page-core-part"
                        >
                            <p className="text-small text-ink-3 flex items-center gap-2">
                                <ShieldCheck
                                    aria-hidden="true"
                                    className="size-3.5"
                                />
                                {__('Teme draws this part')}
                            </p>
                            <ProposalsBlock
                                plugin={{
                                    code: plugin.code,
                                    name: plugin.name,
                                }}
                            />
                        </div>
                    ) : null}
                </div>
            </PluginAreaPage>
        </>
    );
}
