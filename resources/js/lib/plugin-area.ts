import PluginAreaController from '@/actions/App/Http/Admin/PluginAreaController';
import { useSectionCrumb } from '@/lib/crumbs';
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
 * The trail to a place in a plugin's area, as core's screens have it
 * (issue 1191): the menu's section, or Tools for an area placed there, the
 * area, then its page unless that is the area's first.
 */
export function useAreaTrail({
    plugin,
    area,
    parent,
    tabs,
}: Pick<
    PluginAreaPageProps,
    'plugin' | 'area' | 'parent' | 'tabs'
>): BreadcrumbItem[] {
    const section = useSectionCrumb(
        area.section === 'content' ? 'content' : 'site',
    );
    const current = tabs.find((tab) => tab.current);
    const home = PluginAreaController.show.url({ code: plugin.code });

    return [
        parent ?? section,
        { title: area.label, href: home },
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
