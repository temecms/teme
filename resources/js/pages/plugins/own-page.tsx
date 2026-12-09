import { Head, setLayoutProps } from '@inertiajs/react';
import { type ComponentType, useEffect, useState } from 'react';
import { PluginAreaPage } from '@/components/patterns/plugin-area-page';
import { ErrorState } from '@/components/ui/error-state';
import { __ } from '@/lib/i18n';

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
    };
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
 * the plugin. The plugin draws its own header from the kit, so the frame's title
 * is hidden and the page's label still names the document and the breadcrumbs.
 */
export default function OwnPage({ plugin, ownPage, failed }: OwnPageProps) {
    const [Drawn, setDrawn] = useState<PluginPage | null>(null);
    const [loadFailed, setLoadFailed] = useState(false);

    setLayoutProps({
        breadcrumbs: [{ title: ownPage.label, href: '#' }],
    });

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
                plugin={{ name: plugin.name, icon: null }}
                title={ownPage.label}
                showTitle={false}
            >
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
            </PluginAreaPage>
        </>
    );
}
