import { Component } from 'react';
import type { ReactNode } from 'react';
import { NavMark } from '@/components/nav-mark';
import { InPageNav } from '@/components/patterns/in-page-nav';
import { SideNav } from '@/components/patterns/side-nav';
import { Page } from '@/components/patterns/page';
import { PageHeader } from '@/components/patterns/page-header';
import { MenuPlaceButton } from '@/components/plugins/place-menu';
import { ErrorState } from '@/components/ui/error-state';
import { Panel } from '@/components/ui/panel';
import { PluginIcon } from '@/components/ui/plugin-icon';
import { PluginMark } from '@/components/ui/plugin-mark';
import { __ } from '@/lib/i18n';
import { useListedInMenu, usePluginScreens } from '@/lib/plugin-places';
import { sameName } from '@/lib/same-name';

export type PluginAreaPageProps = {
    /** The plugin whose area this is: its name, its picture when it ships one, and its code where the page offers Add to menu. */
    plugin: { name: string; icon?: string | null; code?: string };
    title: string;
    description?: ReactNode;
    actions?: ReactNode;
    /** The area's pages, as InPageNav draws them; none or one draws no navigation. */
    pages?: {
        href: string;
        label: string;
        count?: number;
        counting?: boolean;
        current?: boolean;
        soon?: boolean;
        /** The heading it is listed under at the side. */
        group?: string | null;
    }[];
    /** The pages as a row of tabs, or from 1024px as a list at the side (issue 1186); `menu`, which once put them in the menu, is the list too (issue 1758). */
    navigation?: 'tabs' | 'sidebar' | 'menu';
    /** The area's own name, when the title is a page's or a record's: the plugin's mark shows only when it differs from the plugin's. */
    areaLabel?: string;
    /** `div` where the page already has its h1, as in the catalogue. */
    titleAs?: 'h1' | 'div';
    /** Keep the large title when it is not the breadcrumb's last crumb. */
    showTitle?: boolean;
    children: ReactNode;
};

/** What a plugin draws can fail; the admin around it must not (docs/architecture/plugins.md). */
class PluginAreaBoundary extends Component<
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
                <Panel data-test="plugin-area-failed">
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
 * A plugin's own area (docs/architecture/design-system.md, section 5): the
 * plugin's icon at 32 leading the page header, its mark when the area has
 * another name, the area's pages as in-page navigation, five shown and the
 * rest under More, or as a list at the side when the area asks for one, and
 * neither while the menu lists them under the plugin's own line,
 * then what the plugin draws, inside a boundary that keeps a failure to one
 * sentence naming the plugin.
 */
export function PluginAreaPage({
    plugin,
    title,
    description,
    actions,
    pages = [],
    titleAs,
    showTitle,
    navigation = 'tabs',
    areaLabel,
    children,
}: PluginAreaPageProps) {
    // The plugin is named once: its mark only beside a different name (issue 1192).
    const marked = !sameName(plugin.name, areaLabel ?? title);
    // Its pages are in the menu or here, never in both (issue 1794).
    const listed = useListedInMenu(plugin.code);
    // With no picture, the icon the menu shows for it, so the two look alike (issue 1193).
    const symbol =
        usePluginScreens().find(
            (screen) => screen.key === `plugin.${plugin.code}`,
        )?.icon ?? 'puzzle';
    const navigates = pages.length > 1 && !listed;
    const sidebar = navigation !== 'tabs' && navigates;
    // A new page of the area starts afresh, so a failure doesn't follow it.
    const current = pages.find((page) => page.current)?.href ?? title;

    const drawn = (
        <PluginAreaBoundary key={current} plugin={plugin.name}>
            {children}
        </PluginAreaBoundary>
    );

    return (
        <Page>
            <PageHeader
                title={title}
                description={
                    marked && !showTitle ? (
                        <span className="flex flex-wrap items-center gap-x-2">
                            {description}
                            <PluginMark name={plugin.name} />
                        </span>
                    ) : (
                        description
                    )
                }
                actions={
                    plugin.code === undefined ? (
                        actions
                    ) : (
                        <>
                            {actions}
                            <MenuPlaceButton code={plugin.code} />
                        </>
                    )
                }
                plugin={marked && showTitle ? plugin.name : undefined}
                showTitle={showTitle}
                as={titleAs}
                leading={
                    <PluginIcon
                        size={32}
                        name={plugin.name}
                        src={plugin.icon ?? null}
                        stand={
                            plugin.code === undefined ? undefined : (
                                <NavMark icon={symbol} className="size-5" />
                            )
                        }
                        className="shrink-0"
                    />
                }
            />
            {navigates && (
                <InPageNav
                    label={__(':name pages', { name: plugin.name })}
                    items={pages}
                    className={sidebar ? 'lg:hidden' : undefined}
                />
            )}
            {sidebar ? (
                <div className="items-start gap-6 lg:flex">
                    <SideNav
                        label={__(':name pages', { name: plugin.name })}
                        items={pages}
                    />
                    <div className="min-w-0 flex-1">{drawn}</div>
                </div>
            ) : (
                drawn
            )}
        </Page>
    );
}
