import PluginAreaController from '@/actions/App/Http/Admin/PluginAreaController';
import { __ } from '@/lib/i18n';
import { index as pluginsIndex } from '@/routes/plugins';
import type { BreadcrumbItem } from '@/types';
import type { AreaPluginRef, PluginAreaPageProps } from '@/types/plugin-area';

type Tab = PluginAreaPageProps['tabs'][number];

/** The address of one of the area's pages; a tab such as Settings brings its own. */
export function areaPageHref(plugin: AreaPluginRef, tab: Tab): string {
    return (
        tab.href ??
        PluginAreaController.show.url({ code: plugin.code, page: tab.id })
    );
}

/**
 * The trail to a place on a plugin's page (issue 1758): Plugins, the plugin,
 * then the open tab unless that is its first.
 */
export function useAreaTrail({
    plugin,
    tabs,
}: Pick<PluginAreaPageProps, 'plugin' | 'tabs'>): BreadcrumbItem[] {
    const current = tabs.find((tab) => tab.current);

    return [
        { title: __('Plugins'), href: pluginsIndex() },
        {
            title: plugin.name,
            href: PluginAreaController.show.url({ code: plugin.code }),
        },
        ...(current === undefined || current.id === tabs[0]?.id
            ? []
            : [
                  {
                      title: current.label,
                      href: areaPageHref(plugin, current),
                  },
              ]),
    ];
}

/**
 * The area's pages as its navigation draws them, each with its count: the
 * one given for the page itself, else the plugin's own, which may still be
 * on its way (undefined) or not be given at all (null).
 */
export function areaPages(
    plugin: AreaPluginRef,
    tabs: Tab[],
    counts: Record<string, number> | null | undefined,
    currentCount?: number,
) {
    return tabs.map((tab) => {
        const given = counts?.[tab.id];
        // The page's own table knows its count best; the plugin's stands in until it is read.
        const count =
            tab.count ??
            (tab.current ? currentCount : undefined) ??
            (typeof given === 'number' ? given : undefined);

        return {
            href: areaPageHref(plugin, tab),
            label: tab.label,
            group: tab.group ?? null,
            current: tab.current,
            count,
            counting:
                count === undefined && !tab.current && counts === undefined,
        };
    });
}
