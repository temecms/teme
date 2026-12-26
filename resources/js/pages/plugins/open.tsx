import { Head, Link, setLayoutProps } from '@inertiajs/react';
import { MoreHorizontal } from 'lucide-react';
import { ListPage } from '@/components/patterns/list-page';
import { PlaceItems } from '@/components/plugins/place-menu';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Panel } from '@/components/ui/panel';
import { PluginIcon } from '@/components/ui/plugin-icon';
import { useSectionCrumb } from '@/lib/crumbs';
import { __ } from '@/lib/i18n';
import { index as pluginsIndex } from '@/routes/plugins';

type OpenPlugin = {
    code: string;
    label: string;
    description: string;
    icon: string | null;
    href: string;
};

/**
 * Plugins for someone who may open some and manage none (issue 1758): each
 * by name with Open and its place in their own menu, and nothing else to change.
 */
export default function OpenPlugins({ plugins }: { plugins: OpenPlugin[] }) {
    const title = __('Plugins');

    setLayoutProps({
        breadcrumbs: [
            useSectionCrumb('manage'),
            { title, href: pluginsIndex() },
        ],
    });

    return (
        <>
            <Head title={title} />
            <ListPage
                title={title}
                description={__('The plugins you can use here.')}
            >
                <Panel className="overflow-hidden">
                    <ul>
                        {plugins.map((plugin) => (
                            <li
                                key={plugin.code}
                                data-test={`plugin-${plugin.code}`}
                                className="border-line flex flex-wrap items-center gap-4 border-b px-5 py-5 last:border-b-0"
                            >
                                <PluginIcon
                                    size={56}
                                    name={plugin.label}
                                    src={plugin.icon}
                                />
                                <div className="grid min-w-0 flex-1 basis-56 gap-1">
                                    <h2 className="text-lead text-ink font-semibold">
                                        {plugin.label}
                                    </h2>
                                    <p className="text-body text-ink-2">
                                        {plugin.description}
                                    </p>
                                </div>
                                <Button variant="neutral" size="sm" asChild>
                                    <Link
                                        href={plugin.href}
                                        data-test="plugin-open"
                                    >
                                        {__('Open')}
                                        <span className="sr-only">
                                            {' '}
                                            {plugin.label}
                                        </span>
                                    </Link>
                                </Button>
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon-sm"
                                            aria-label={__('More for :name', {
                                                name: plugin.label,
                                            })}
                                            data-test="plugin-menu"
                                        >
                                            <MoreHorizontal aria-hidden="true" />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end">
                                        <PlaceItems code={plugin.code} />
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </li>
                        ))}
                    </ul>
                </Panel>
            </ListPage>
        </>
    );
}
