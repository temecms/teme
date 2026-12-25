import { __ } from '@/lib/i18n';
import type { AdminNavEntry } from '@/types';

export type NavSection = AdminNavEntry['section'];

/** The menu's sections, in order. */
export const NAV_SECTIONS: NavSection[] = [
    'home',
    'content',
    'structure',
    'manage',
];

/** A section's heading, looked up while drawing. */
export function navSectionLabel(section: NavSection): string {
    switch (section) {
        case 'home':
            return __('Home');
        case 'content':
            return __('Content');
        case 'structure':
            return __('Structure');
        case 'manage':
            return __('Manage');
    }
}
