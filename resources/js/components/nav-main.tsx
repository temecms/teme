import { Link, usePage } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import { useState } from 'react';
import { showToast } from '@/components/flash-toast';
import { NavMark } from '@/components/nav-mark';
import {
    SidebarGroup,
    SidebarGroupFold,
    SidebarMenu,
    SidebarMenuBadge,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
    SidebarMenuSubSoon,
    useSidebar,
} from '@/components/ui/sidebar';
import { Button } from '@/components/ui/button';
import { SoonTag } from '@/components/ui/soon-tag';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { __ } from '@/lib/i18n';
import { NAV_SECTIONS, navSectionLabel } from '@/lib/nav-sections';
import {
    foldGroup,
    useFoldedGroups,
    usePluginPlaces,
} from '@/lib/plugin-places';
import type { NavGroup, PluginScreen } from '@/lib/plugin-places';
import { cn } from '@/lib/utils';
import type { AdminNavChild, AdminNavEntry } from '@/types';

/** Says that a planned entry opens nothing yet. */
function sayPlanned(label: string): void {
    showToast({
        type: 'info',
        message: __(':label is planned and not built yet.', { label }),
    });
}

/** A planned entry stays clickable, to say so, and stays quiet. */
const SOON =
    'text-ink-3 aria-disabled:pointer-events-auto aria-disabled:opacity-100';

/**
 * What waits for the person at an entry: drawn above 0, "99+" above
 * 99, and said as "Comments, 12 need action"; a dot on the folded rail.
 */
function NavBadge({ count }: { count: number }) {
    if (count <= 0) {
        return null;
    }

    return (
        <>
            <SidebarMenuBadge>
                <span className="sr-only">, </span>
                {count > 99 ? '99+' : count}
                <span className="sr-only">
                    {count === 1 ? __(' needs action') : __(' need action')}
                </span>
            </SidebarMenuBadge>
            <span
                aria-hidden="true"
                className="bg-accent pointer-events-none absolute end-1 top-1 hidden size-2 rounded-full group-data-[collapsible=icon]:block"
            />
        </>
    );
}

/** A group's heading: a button that folds the group; a short line on the rail. */
function GroupHeading({
    label,
    folded,
    onToggle,
}: {
    label: string;
    folded: boolean;
    onToggle: () => void;
}) {
    return (
        <>
            <SidebarGroupFold
                aria-expanded={!folded}
                aria-label={__('Show or hide :group', { group: label })}
                onClick={onToggle}
            >
                <span>{label}</span>
                <ChevronDown
                    aria-hidden="true"
                    className={cn(
                        'transition-transform duration-(--dur-1) ease-(--ease)',
                        folded && '-rotate-90',
                    )}
                />
            </SidebarGroupFold>
            <span
                aria-hidden="true"
                className="bg-line mx-auto mb-2 hidden h-0.5 w-5 rounded-full group-data-[collapsible=icon]:block"
            />
        </>
    );
}

/**
 * A line's height: 36 with 2 between, and 32 on a wide screen whose window is
 * short. A phone keeps the taller lines a thumb needs.
 */
const LINE = 'md:min-h-9 short:min-h-8';

/** One entry: its icon, its label and its count, or its Soon tag. */
function EntryButton({
    item,
    isActive,
    railActive = false,
    roomAfter = false,
}: {
    item: Pick<
        AdminNavChild,
        'key' | 'label' | 'icon' | 'href' | 'badge' | 'soon'
    > & { picture?: string };
    isActive: boolean;
    /** Marked as current on the rail alone, where a line under it isn't drawn. */
    railActive?: boolean;
    /** Room at the end for the arrow that stands there. */
    roomAfter?: boolean;
}) {
    const mark = <NavMark icon={item.icon} picture={item.picture} />;
    const { isMobile, state, overlayOpen } = useSidebar();
    const active =
        isActive ||
        (railActive && !isMobile && state === 'collapsed' && !overlayOpen);

    if (item.soon) {
        return (
            <SidebarMenuButton
                aria-disabled="true"
                data-test={`nav-${item.key}`}
                tooltip={{ children: item.label }}
                onClick={() => sayPlanned(item.label)}
                className={cn(LINE, SOON)}
            >
                {mark}
                <span className="min-w-0 flex-1 truncate">{item.label}</span>
                <SoonTag className="group-data-[collapsible=icon]:hidden" />
            </SidebarMenuButton>
        );
    }

    return (
        <div className="relative flex min-w-0 flex-1 items-center">
            <SidebarMenuButton
                asChild
                isActive={active}
                data-test={`nav-${item.key}`}
                tooltip={{ children: item.label }}
                className={cn(LINE, roomAfter && 'pe-10 max-md:pe-12')}
            >
                <Link
                    href={item.href}
                    prefetch
                    aria-current={active ? 'page' : undefined}
                >
                    {mark}
                    <span className="min-w-0 flex-1 truncate">
                        {item.label}
                    </span>
                </Link>
            </SidebarMenuButton>
            <NavBadge count={item.badge} />
        </div>
    );
}

/** One sub-entry, 32 tall: a child of the current entry, or a plugin pinned under Plugins. */
function SubEntry({
    item,
    isActive,
}: {
    item: Pick<AdminNavChild, 'key' | 'label' | 'href' | 'soon'> & {
        badge?: number;
    };
    isActive: boolean;
}) {
    return (
        <SidebarMenuSubItem>
            {item.soon ? (
                <SidebarMenuSubSoon
                    data-test={`nav-${item.key}`}
                    onClick={() => sayPlanned(item.label)}
                >
                    <span>{item.label}</span>
                    <SoonTag />
                </SidebarMenuSubSoon>
            ) : (
                <>
                    <SidebarMenuSubButton asChild isActive={isActive}>
                        <Link
                            href={item.href}
                            prefetch
                            data-test={`nav-${item.key}`}
                            aria-current={isActive ? 'page' : undefined}
                        >
                            <span className="min-w-0 flex-1 truncate">
                                {item.label}
                            </span>
                        </Link>
                    </SidebarMenuSubButton>
                    <NavBadge count={item.badge ?? 0} />
                </>
            )}
        </SidebarMenuSubItem>
    );
}

/**
 * A plugin with a line of its own (issue 1794), at the top or in the part it
 * fits, and its pages under it: open while one of them is, and from elsewhere
 * behind an arrow. They are listed here instead of as tabs, never both.
 */
function PluginLine({
    plugin,
    within,
}: {
    plugin: PluginScreen;
    within: (href: string) => boolean;
}) {
    const [opened, setOpened] = useState(false);
    const here = within(plugin.href);
    const pages = plugin.listed.length > 1 ? plugin.listed : [];
    const shown = pages.length > 0 && (here || opened);
    // A page with no line of its own, such as a record's form, is the first page's.
    const current =
        pages.find((page) => within(page.href)) ??
        (here ? pages[0] : undefined);

    return (
        <SidebarMenuItem>
            <div className="relative">
                <EntryButton
                    item={{ ...plugin, badge: 0 }}
                    isActive={here && pages.length === 0}
                    // On the rail its pages aren't listed, so its icon says where the person is.
                    railActive={here}
                    roomAfter={pages.length > 0 && !here}
                />
                {pages.length > 0 && !here && (
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        aria-expanded={opened}
                        aria-label={__(':name pages', { name: plugin.label })}
                        data-test={`nav-pages-${plugin.key}`}
                        className="absolute end-0 top-0 group-data-[collapsible=icon]:hidden max-md:size-11"
                        onClick={() => setOpened(!opened)}
                    >
                        <ChevronDown
                            aria-hidden="true"
                            className={cn(
                                'transition-transform duration-(--dur-1) ease-(--ease)',
                                opened && 'rotate-180',
                            )}
                        />
                    </Button>
                )}
            </div>
            {shown && (
                <SidebarMenuSub>
                    {pages.map((page) => (
                        <SubEntry
                            key={page.key}
                            item={page}
                            isActive={page === current}
                        />
                    ))}
                </SidebarMenuSub>
            )}
        </SidebarMenuItem>
    );
}

/**
 * The main menu, drawn from the server's `nav` in its section groups, with
 * the plugins where this person has them (issues 1758, 1794): at the top under
 * Pinned, in the part each fits, or under Plugins. The server has already
 * sorted it as they arranged it and removed what they may not open; hidden
 * entries are left out here, and only here. What a hub holds, such as Tools
 * and Settings, is listed on its own page and never in the menu as well.
 */
export function NavMain({ items: all }: { items: AdminNavEntry[] }) {
    const { currentUrl } = useCurrentUrl();
    // A page is within an entry when it is the entry's page or under its address.
    // Home's address is the admin's root, which every page is under: Home is current there only.
    const within = (href: string): boolean => {
        const path = currentUrl.split(/[?#]/)[0].replace(/\/$/, '');

        if (href === '/admin') {
            return path === href;
        }

        return href !== '' && (path === href || path.startsWith(`${href}/`));
    };
    // Releases waiting for this site, counted on Tools (issue 1002).
    const { updatesWaiting } = usePage().props;
    const { at } = usePluginPlaces();
    const top = at('top');
    const under = at('under');
    const items = all.filter((item) => !item.hidden);
    const groups = NAV_SECTIONS.flatMap((section): NavGroup[] => [
        ...(items.some((item) => item.section === section) ||
        at('fits', section).length > 0
            ? [section]
            : []),
        // What the person has at the top, right after Home.
        ...(section === 'home' && top.length > 0 ? (['pinned'] as const) : []),
    ]);
    const isFolded = useFoldedGroups();

    // The rail has no headings to unfold, so a folded section still shows its icons there.
    const { isMobile, state, overlayOpen } = useSidebar();
    const onRail = !isMobile && state === 'collapsed' && !overlayOpen;
    // A plugin's page is its own line's; one that isn't in the menu is Plugins'.
    const onPlaced = [...top, ...at('fits'), ...under].some((plugin) =>
        within(plugin.href),
    );

    const entry = (item: AdminNavEntry) => {
        if (item.soon) {
            return (
                <SidebarMenuItem key={item.key}>
                    <EntryButton item={item} isActive={false} />
                </SidebarMenuItem>
            );
        }

        const isPlugins = item.key === 'plugins';
        const isCurrent =
            within(item.href) ||
            (item.screens.some((screen) => within(screen.href)) &&
                !(isPlugins && onPlaced));
        const childOpen = item.children.some((child) => within(child.href));

        return (
            <SidebarMenuItem key={item.key}>
                <EntryButton
                    item={
                        item.key === 'tools'
                            ? { ...item, badge: item.badge + updatesWaiting }
                            : item
                    }
                    isActive={isCurrent}
                />
                {/* Children under the current entry, so the menu stays short. */}
                {item.children.length > 0 &&
                    (within(item.href) || childOpen) && (
                        <SidebarMenuSub>
                            {item.children.map((child) => (
                                <SubEntry
                                    key={child.key}
                                    item={child}
                                    isActive={within(child.href)}
                                />
                            ))}
                        </SidebarMenuSub>
                    )}
                {/* The plugins this person keeps here stay in sight. */}
                {isPlugins && under.length > 0 && (
                    <SidebarMenuSub>
                        {under.map((plugin) => (
                            <SubEntry
                                key={plugin.key}
                                item={plugin}
                                isActive={within(plugin.href)}
                            />
                        ))}
                    </SidebarMenuSub>
                )}
            </SidebarMenuItem>
        );
    };

    const plugins = (screens: PluginScreen[]) =>
        screens.map((plugin) => (
            <PluginLine key={plugin.key} plugin={plugin} within={within} />
        ));

    const lines = (group: NavGroup) => {
        if (group === 'pinned') {
            return plugins(top);
        }

        const own = items.filter((item) => item.section === group);
        // After what the part holds; in Manage before Tools and Settings, which close it.
        const last =
            group === 'manage'
                ? own.findIndex((item) => item.key === 'tools')
                : -1;
        const split = last === -1 ? own.length : last;

        return [
            ...own.slice(0, split).map(entry),
            ...plugins(at('fits', group)),
            ...own.slice(split).map(entry),
        ];
    };

    return (
        // The menu's own landmark, for those who jump between regions.
        <nav
            aria-label="Main"
            className="short:gap-0 flex flex-col gap-2 md:gap-1"
        >
            {groups.map((group) => {
                const heading = group !== 'home';
                const shut = heading && isFolded(group);

                return (
                    <SidebarGroup key={group} className="px-2 py-0">
                        {heading && (
                            <GroupHeading
                                label={
                                    group === 'pinned'
                                        ? __('Pinned')
                                        : navSectionLabel(group)
                                }
                                folded={shut}
                                onToggle={() => foldGroup(group, !shut)}
                            />
                        )}
                        {(!shut || onRail) && (
                            <SidebarMenu className="short:gap-px group-data-[collapsible=icon]:items-center md:gap-0.5">
                                {lines(group)}
                            </SidebarMenu>
                        )}
                    </SidebarGroup>
                );
            })}
        </nav>
    );
}
