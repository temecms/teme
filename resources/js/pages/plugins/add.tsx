import { Head, Link, router, setLayoutProps } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import PluginsController from '@/actions/App/Http/Admin/PluginsController';
import { AddExtension } from '@/components/extensions/add-extension';
import { useAsk } from '@/components/extensions/use-ask';
import { ListPage } from '@/components/patterns/list-page';
import { ConsentDialog } from '@/components/plugins/consent-dialog';
import { Button } from '@/components/ui/button';
import { useSectionCrumb } from '@/lib/crumbs';
import { __ } from '@/lib/i18n';
import { add as addPlugin, index as pluginsIndex } from '@/routes/plugins';
import type { ExtensionsData, PluginRowPage, PluginsPage } from '@/types';

/**
 * Manage › Plugins › Add a plugin (issue 1374). An install ends with turning
 * the plugin on.
 */
export default function AddPlugin({
    plugins,
    settingHosts,
    aiSite,
    extensions,
}: PluginsPage & { extensions: ExtensionsData }) {
    const title = __('Add a plugin');
    const { ask, password } = useAsk();
    const [ready, setReady] = useState<PluginRowPage | null>(null);

    setLayoutProps({
        breadcrumbs: [
            useSectionCrumb('manage'),
            { title: __('Plugins'), href: pluginsIndex() },
            { title, href: addPlugin() },
        ],
    });

    /** Installed: offer to turn it on, or show it where it now is. */
    const finished = (
        { name, label }: { name: string; label: string },
        close: () => void,
    ) => {
        // A copy of Plugins loaded ahead, from before the install, lacks the new plugin (issue 1931).
        router.flushAll();
        router.reload({
            only: ['plugins', 'extensions', 'settingHosts'],
            onSuccess: (page) => {
                const row = (page.props.plugins as PluginRowPage[]).find(
                    (plugin) => plugin.name === name,
                );
                close();

                if (row?.action === 'enable') {
                    setReady(row);
                } else {
                    router.visit(pluginsIndex.url(), {
                        onSuccess: () => {
                            toast.success(
                                __(':name is installed.', { name: label }),
                            );
                        },
                    });
                }
            },
        });
    };

    return (
        <ListPage
            title={title}
            description={
                extensions.directory
                    ? __(
                          'Add a plugin from Teme’s directory, a file or GitHub.',
                      )
                    : __('Add a plugin from a file or from GitHub.')
            }
            actions={
                <Button variant="neutral" asChild>
                    <Link href={pluginsIndex.url()} data-test="add-back">
                        <ArrowLeft aria-hidden="true" />
                        {__('Your plugins')}
                    </Link>
                </Button>
            }
        >
            <Head title={title} />
            <AddExtension
                kind="plugin"
                title={title}
                installed={plugins.map((plugin) => ({
                    package: plugin.name,
                    version: plugin.version,
                    here: plugin.origin === 'extensions',
                }))}
                extensions={extensions}
                onInstalled={finished}
            />
            <ConsentDialog
                justInstalled
                plugin={ready}
                settingHosts={
                    ready === null ? null : (settingHosts[ready.name] ?? null)
                }
                aiSite={aiSite}
                // Later stays in the directory, where another can be installed (issue 2048).
                onClose={() => setReady(null)}
                onConfirm={(plugin, inMenu) =>
                    ask({
                        url: PluginsController.enable.url({
                            code: plugin.code,
                        }),
                        data: {
                            ...plugin.shown,
                            settingHosts:
                                settingHosts[plugin.name]?.hosts ?? [],
                            ...(inMenu === undefined ? {} : { inMenu }),
                        },
                    })
                }
            />
            {password}
        </ListPage>
    );
}
