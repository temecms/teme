import { Head, Link, setLayoutProps } from '@inertiajs/react';
import { ExternalLink } from 'lucide-react';
import { PluginAreaPage } from '@/components/patterns/plugin-area-page';
import { Panel } from '@/components/ui/panel';
import { __ } from '@/lib/i18n';
import { navIcon } from '@/lib/nav-icons';
import { areaPages, useAreaTrail } from '@/lib/plugin-area';
import type { PluginAreaPageProps } from '@/types/plugin-area';

type Shortcut = {
    key: string;
    label: string;
    description: string;
    icon: string;
    href: string;
    /** Another site, or a file to download. */
    external: boolean;
};

const NAME =
    'text-ink focus-visible:outline-ring inline-flex items-center gap-1 rounded-sm font-semibold hover:underline focus-visible:outline-2 focus-visible:outline-offset-2';

/**
 * A plugin's shortcuts, a tab of its one page (issue 1758): what it points
 * to beside its own pages, such as its site or its settings as a file.
 */
export default function PluginShortcuts(
    props: PluginAreaPageProps & { shortcuts: Shortcut[] },
) {
    const { plugin, area, tabs, shortcuts } = props;
    const title = __('Shortcuts');

    setLayoutProps({ breadcrumbs: useAreaTrail(props) });

    return (
        <>
            <Head title={`${__('Shortcuts')} · ${plugin.name}`} />
            <PluginAreaPage
                plugin={plugin}
                title={title}
                areaLabel={plugin.name}
                description={area.description || undefined}
                navigation={area.navigation}
                pages={areaPages(plugin, tabs, null)}
            >
                <Panel className="overflow-hidden">
                    <ul>
                        {shortcuts.map((shortcut) => {
                            const Icon = navIcon(shortcut.icon);

                            return (
                                <li
                                    key={shortcut.key}
                                    data-test={`shortcut-${shortcut.key}`}
                                    className="border-line flex items-start gap-4 border-b px-5 py-4 last:border-b-0"
                                >
                                    <Icon
                                        aria-hidden="true"
                                        className="text-ink-2 size-5 shrink-0"
                                    />
                                    <div className="grid min-w-0 gap-0.5">
                                        {shortcut.external ? (
                                            <a
                                                href={shortcut.href}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                className={NAME}
                                            >
                                                {shortcut.label}
                                                <ExternalLink
                                                    aria-hidden="true"
                                                    className="text-ink-3 size-3.5"
                                                />
                                                <span className="sr-only">
                                                    {__('(opens in a new tab)')}
                                                </span>
                                            </a>
                                        ) : (
                                            <Link
                                                href={shortcut.href}
                                                className={NAME}
                                            >
                                                {shortcut.label}
                                            </Link>
                                        )}
                                        <span className="text-small text-ink-2 break-words">
                                            {shortcut.description}
                                        </span>
                                    </div>
                                </li>
                            );
                        })}
                    </ul>
                </Panel>
            </PluginAreaPage>
        </>
    );
}
