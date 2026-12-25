import { usePage } from '@inertiajs/react';
import { navSectionLabel } from '@/lib/nav-sections';
import type { NavSection } from '@/lib/nav-sections';
import type { BreadcrumbItem } from '@/types';

/**
 * The first crumb of a screen in one of the menu's sections
 * (docs/architecture/design-system.md, section 4.31): the section's name,
 * leading to its first entry, whose crumb opens the section's switcher.
 */
export function useSectionCrumb(
    section: Exclude<NavSection, 'home'>,
): BreadcrumbItem {
    const { nav } = usePage().props;
    const first = nav.find(
        (entry) => entry.section === section && !entry.hidden && !entry.soon,
    );

    return { title: navSectionLabel(section), href: first?.href ?? '' };
}
