import { Head, setLayoutProps } from '@inertiajs/react';
import {
    type ComponentType,
    Component,
    type ReactNode,
    useEffect,
    useState,
} from 'react';
import { Panel } from '@/components/ui/panel';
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
    };
};

/** The plugin's default export: the component its page draws. */
type PluginPage = ComponentType;

/**
 * What a plugin draws can fail; the admin around it must not (docs/architecture/plugins.md).
 * A failure draws one line naming the plugin, and Try again.
 */
class OwnPageBoundary extends Component<
    { plugin: string; children: ReactNode },
    { failed: boolean }
> {
    state = { failed: false };

    static getDerivedStateFromError(): { failed: boolean } {
        return { failed: true };
    }

    render(): ReactNode {
        if (this.state.failed) {
            return (
                <Panel data-test="own-page-failed">
                    <ErrorState
                        className="pt-5"
                        message={__(
                            'Couldn’t show this page of :name. The rest of the admin is unaffected.',
                            { name: this.props.plugin },
                        )}
                        onRetry={() => this.setState({ failed: false })}
                    />
                </Panel>
            );
        }

        return this.props.children;
    }
}

/**
 * A plugin's own admin page (issue 821): its stylesheet is linked in the cascade
 * layer below core's, its script is imported on demand from the address the
 * server gave, and its default export is drawn inside the admin's frame. A script
 * that fails to load or to draw shows the one-line notice, never a broken screen.
 */
export default function OwnPage({ plugin, ownPage: page }: OwnPageProps) {
    const [Drawn, setDrawn] = useState<PluginPage | null>(null);
    const [loadFailed, setLoadFailed] = useState(false);

    setLayoutProps({
        breadcrumbs: [{ title: page.label, href: '#' }],
    });

    useEffect(() => {
        if (page.style === null) {
            return;
        }

        const link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = page.style;
        document.head.appendChild(link);

        return () => link.remove();
    }, [page.style]);

    useEffect(() => {
        let cancelled = false;

        import(/* @vite-ignore */ page.script)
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
    }, [page.script]);

    if (loadFailed) {
        return (
            <Panel data-test="own-page-failed">
                <ErrorState
                    className="pt-5"
                    message={__(
                        'Couldn’t show this page of :name. The rest of the admin is unaffected.',
                        { name: plugin.name },
                    )}
                />
            </Panel>
        );
    }

    return (
        <OwnPageBoundary plugin={plugin.name}>
            <Head title={__('Plugin page: :title', { title: page.label })} />
            {Drawn !== null ? <Drawn /> : null}
        </OwnPageBoundary>
    );
}
