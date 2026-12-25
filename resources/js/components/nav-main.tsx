import { Link, usePage } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import { useState } from 'react';
import { showToast } from '@/components/flash-toast';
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
import { SoonTag } from '@/components/ui/soon-tag';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { __ } from '@/lib/i18n';
import { navIcon } from '@/lib/nav-icons';
import { NAV_SECTIONS, navSectionLabel } from '@/lib/nav-sections';
import type { NavSection } from '@/lib/nav-sections';
import { usePluginPins } from '@/lib/pins';
import { cn } from '@/lib/utils';
import type { AdminNavChild, AdminNavEntry } from '@/types';

/** What the menu draws as a group: a section, or the person's own pins. */
type Group = NavSection | 'pinned';

/** Where a section's fold is remembered, one key per section. */
const foldKey = (group: Group): string => `teme.nav.folded.${group}`;

/** Whether a section was left folded; storage may be missing or refused. */
function readFolded(group: Group): boolean {
    try {
        return window.localStorage.getItem(foldKey(group)) === '1';
    } catch {
        return false;
    }
}

/** Remembers a section's fold, when storage lets it. */
function writeFolded(group: Group, folded: boolean): void {
    try {
        window.localStorage.setItem(foldKey(group), folded ? '1' : '0');
    } catch {
        // Storage refused: the fold lasts until the page is left.
    }
}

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
}: {
    item: Pick<
        AdminNavChild,
        'key' | 'label' | 'icon' | 'href' | 'badge' | 'soon'
    >;
    isActive: boolean;
}) {
    const Icon = navIcon(item.icon);

    if (item.soon) {
        return (
            <SidebarMenuButton
                aria-disabled="true"
                data-test={`nav-${item.key}`}
                tooltip={{ children: item.label }}
                onClick={() => sayPlanned(item.label)}
                className={cn(LINE, SOON)}
            >
                <Icon />
                <span className="min-w-0 flex-1 truncate">{item.label}</span>
                <SoonTag className="group-data-[collapsible=icon]:hidden" />
            </SidebarMenuButton>
        );
    }

    return (
        <div className="relative flex min-w-0 flex-1 items-center">
            <SidebarMenuButton
                asChild
                isActive={isActive}
                data-test={`nav-${item.key}`}
                tooltip={{ children: item.label }}
                className={LINE}
            >
                <Link
                    href={item.href}
                    prefetch
                    aria-current={isActive ? 'page' : undefined}
                >
                    <Icon />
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
 * The main menu, drawn from the server's `nav` in its section groups, with
 * the plugins this person pinned: at the top under Pinned, and under
 * Plugins (issue 1758). The server has already sorted it as they arranged
 * it and removed what they may not open; hidden entries are left out here,
 * and only here. What a hub holds, such as Tools and Settings, is listed on
 * its own page and never in the menu as well.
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
    const { top, under } = usePluginPins();
    const items = all.filter((item) => !item.hidden);
    const groups = NAV_SECTIONS.flatMap((section): Group[] => [
        ...(items.some((item) => item.section === section) ? [section] : []),
        // The person's own pins, right after Home.
        ...(section === 'home' && top.length > 0 ? (['pinned'] as const) : []),
    ]);
    // Read as a group is first drawn: Pinned can appear at any time.
    const [folded, setFolded] = useState<Record<string, boolean>>({});
    const isFolded = (group: Group) => folded[group] ?? readFolded(group);

    const toggle = (group: Group) => {
        const next = !isFolded(group);
        writeFolded(group, next);
        setFolded((now) => ({ ...now, [group]: next }));
    };

    // The rail has no headings to unfold, so a folded section still shows its icons there.
    const { isMobile, state, overlayOpen } = useSidebar();
    const onRail = !isMobile && state === 'collapsed' && !overlayOpen;
    // A plugin's page is its pin's; one with no pin is Plugins'.
    const onPinned = [...top, ...under].some((plugin) => within(plugin.href));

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
                !(isPlugins && onPinned));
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

    const lines = (group: Group) =>
        group === 'pinned'
            ? top.map((plugin) => (
                  <SidebarMenuItem key={plugin.key}>
                      <EntryButton
                          item={{ ...plugin, badge: 0 }}
                          isActive={within(plugin.href)}
                      />
                  </SidebarMenuItem>
              ))
            : items.filter((item) => item.section === group).map(entry);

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
                                onToggle={() => toggle(group)}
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
