import type { InertiaLinkProps } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';

export type BreadcrumbItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
};

export type NavItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon | null;
    isActive?: boolean;
};

/** A child of a main-menu entry, as the server shares it. */
export type AdminNavChild = {
    key: string;
    label: string;
    icon: string;
    href: string;
    /** What waits for this person here (I-220); a parent's includes its children's. 0 draws none. */
    badge: number;
    /** Planned and not built (I-3408): drawn with a Soon tag, opening nothing; its href is empty. */
    soon?: true;
};

/** One of a plugin's tabs or shortcuts, for the palette's Go to. */
export type AdminNavPage = {
    key: string;
    label: string;
    href: string;
    /** Another site, or a file to download: opened outside the admin. */
    external: boolean;
};

/** A screen of a hub, such as Settings › General or one plugin, for the palette's Go to. */
export type AdminNavScreen = {
    key: string;
    label: string;
    icon: string;
    /** A plugin's own picture, shown before its icon (issue 1193); absent when it ships none. */
    picture?: string;
    href: string;
    /** A plugin's own tabs and shortcuts (issue 1758); absent for Teme's own screens. */
    tabs?: AdminNavPage[];
    /** The part of the menu a plugin fits, whether everyone has it there, and the pages listed under it (issue 1794). */
    fits?: 'home' | 'content' | 'structure' | 'manage';
    everyone?: boolean;
    listed?: { key: string; label: string; href: string }[];
};

/** One entry of the admin's main menu, as the server shares it in `nav`. */
export type AdminNavEntry = AdminNavChild & {
    section: 'home' | 'content' | 'structure' | 'manage';
    /** Hidden by this person (nav.hidden): out of the sidebar, still in the palette. */
    hidden: boolean;
    children: AdminNavChild[];
    /** A hub's screens (Plugins, Tools, Settings) this person may open, which the menu itself never lists; empty for other entries. */
    screens: AdminNavScreen[];
};
