import { router, usePage } from '@inertiajs/react';
import { useEffect, useState, useSyncExternalStore } from 'react';
import { showToast } from '@/components/flash-toast';
import { useSidebar } from '@/components/ui/sidebar';
import { __ } from '@/lib/i18n';
import { navSectionLabel } from '@/lib/nav-sections';
import type { NavSection } from '@/lib/nav-sections';
import { savePreferences } from '@/lib/preferences';
import type { AdminNavScreen, Preferences } from '@/types';

/**
 * Where a plugin stands in a person's menu (issue 1794): at the top, in the part
 * it fits, on one line under Plugins, or nowhere.
 */
export type PluginPlace = 'top' | 'fits' | 'under' | 'none';

/** A plugin as the menu lists it. */
export type PluginScreen = AdminNavScreen & {
    fits: NavSection;
    everyone: boolean;
    listed: { key: string; label: string; href: string }[];
};

/** The preference that holds each place, and the most it takes, as the server declares them (BuiltInPreferences). */
const HELD = {
    top: { key: 'nav.pinned', most: 10 },
    fits: { key: 'nav.fitted', most: 50 },
    under: { key: 'nav.pinned_under', most: 10 },
    none: { key: 'nav.left_out', most: 50 },
} as const;

const PLACES = ['top', 'fits', 'under', 'none'] as const;

type Held = Pick<Preferences, (typeof HELD)[PluginPlace]['key']>;

/** Where a plugin was held: its list and its turn there, or null when the person never put it anywhere. */
type Spot = { place: PluginPlace; turn: number } | null;

/** The preferences as last read, for an Undo pressed after the page it was offered on is gone. */
let latest: Preferences | null = null;

function spotOf(held: Held, key: string): Spot {
    const place = PLACES.find((one) => held[HELD[one].key].includes(key));

    return place === undefined
        ? null
        : { place, turn: held[HELD[place].key].indexOf(key) };
}

/** Every list with the plugin in this spot alone. */
function held(before: Held, key: string, spot: Spot): Held {
    const list = (one: PluginPlace) => {
        const others = before[HELD[one].key].filter((kept) => kept !== key);

        return spot?.place === one
            ? [...others.slice(0, spot.turn), key, ...others.slice(spot.turn)]
            : others;
    };

    return {
        'nav.pinned': list('top'),
        'nav.fitted': list('fits'),
        'nav.pinned_under': list('under'),
        'nav.left_out': list('none'),
    };
}

/** Saves the lists, then has the menu drawn from them; says so when they weren't kept. */
async function keep(next: Held): Promise<boolean> {
    const kept = await savePreferences(next);

    if (kept) {
        router.reload({ only: ['preferences'] });
    } else {
        showToast({
            type: 'error',
            message: __("Couldn't save your menu. Try again in a moment."),
        });
    }

    return kept;
}

/** The plugins this person may open, from the menu's Plugins entry. */
export function usePluginScreens(): PluginScreen[] {
    const screens =
        usePage().props.nav.find((entry) => entry.key === 'plugins')?.screens ??
        [];

    return screens.filter(
        (screen): screen is PluginScreen =>
            screen.fits !== undefined &&
            screen.everyone !== undefined &&
            screen.listed !== undefined,
    );
}

/**
 * Where each plugin stands for this person: where they put it, else in the part it
 * fits when everyone has it there, else nowhere. A plugin is in one place at most.
 */
export function usePluginPlaces(): {
    /** The plugins in a place, in the order the person put them there; those that fit a part, by name. */
    at: (place: PluginPlace, section?: NavSection) => PluginScreen[];
    placeOf: (key: string) => PluginPlace;
    put: (plugin: { key: string; label: string }, place: PluginPlace) => void;
    saving: boolean;
} {
    const { preferences } = usePage().props;
    const screens = usePluginScreens();
    const [saving, setSaving] = useState(false);

    useEffect(() => {
        latest = preferences;
    }, [preferences]);

    const placeOf = (key: string): PluginPlace =>
        PLACES.find((place) => preferences[HELD[place].key].includes(key)) ??
        (screens.find((screen) => screen.key === key)?.everyone === true
            ? 'fits'
            : 'none');

    const at = (place: PluginPlace, section?: NavSection) => {
        const here = screens.filter(
            (screen) =>
                placeOf(screen.key) === place &&
                (section === undefined || screen.fits === section),
        );

        if (place === 'fits') {
            return here;
        }

        const order = preferences[HELD[place].key];

        return here.sort((a, b) => order.indexOf(a.key) - order.indexOf(b.key));
    };

    const put = (
        { key, label: name }: { key: string; label: string },
        place: PluginPlace,
    ) => {
        if (saving || place === placeOf(key)) {
            return;
        }

        // Without the plugins that are gone, so they take no room.
        const known = new Set(screens.map((screen) => screen.key));
        const here = (one: PluginPlace) =>
            preferences[HELD[one].key].filter((kept) => known.has(kept));
        const now: Held = {
            'nav.pinned': here('top'),
            'nav.fitted': here('fits'),
            'nav.pinned_under': here('under'),
            'nav.left_out': here('none'),
        };
        const was = spotOf(now, key);
        const next = held(now, key, { place, turn: Infinity });

        if (next[HELD[place].key].length > HELD[place].most) {
            showToast({
                type: 'error',
                message: __(
                    'That place holds :count plugins at most. Take one out first.',
                    { count: HELD[place].most },
                ),
            });

            return;
        }

        const part = navSectionLabel(
            screens.find((screen) => screen.key === key)?.fits ?? 'manage',
        );

        setSaving(true);
        void keep(next).then((kept) => {
            setSaving(false);

            if (!kept) {
                return;
            }

            showToast({
                type: 'success',
                message: {
                    top: __(':name is at the top of your menu.', { name }),
                    fits: __(':name is in your menu, under :part.', {
                        name,
                        part,
                    }),
                    under: __(':name is under Plugins in your menu.', { name }),
                    none: __(
                        ':name is out of your menu. Open it from Plugins.',
                        { name },
                    ),
                }[place],
                action: {
                    label: __('Undo'),
                    // From the menu as it is by then, so nothing moved since is moved back.
                    onClick: () => void keep(held(latest ?? next, key, was)),
                },
            });
        });
    };

    return { at, placeOf, put, saving };
}

/** What the menu draws as a group: a section, or what this person has at the top. */
export type NavGroup = NavSection | 'pinned';

/** Where a group's fold is remembered, one key per group. */
const foldKey = (group: NavGroup): string => `teme.nav.folded.${group}`;

const listeners = new Set<() => void>();

/** Folds in memory, for a browser whose storage refuses. */
const folds = new Map<NavGroup, boolean>();

function isFolded(group: NavGroup): boolean {
    const held = folds.get(group);

    if (held !== undefined) {
        return held;
    }

    try {
        return window.localStorage.getItem(foldKey(group)) === '1';
    } catch {
        return false;
    }
}

/** Folds or unfolds a group, and remembers it in this browser. */
export function foldGroup(group: NavGroup, folded: boolean): void {
    folds.set(group, folded);

    try {
        window.localStorage.setItem(foldKey(group), folded ? '1' : '0');
    } catch {
        // Storage refused: the fold lasts until the page is left.
    }

    listeners.forEach((tell) => tell());
}

/** Whether each group is folded; the menu and a plugin's page read the same. */
export function useFoldedGroups(): (group: NavGroup) => boolean {
    // One word that changes with any fold, so whoever reads it draws again.
    useSyncExternalStore(
        (tell) => {
            listeners.add(tell);

            return () => listeners.delete(tell);
        },
        () =>
            (['pinned', 'content', 'structure', 'manage'] as const)
                .map((group) => (isFolded(group) ? '1' : '0'))
                .join(''),
        () => '',
    );

    return isFolded;
}

/**
 * Whether the menu lists this plugin's pages, so its page needs no tabs: they are
 * never in both. A menu narrowed to icons, or a folded part, lists none.
 */
export function useListedInMenu(code: string | undefined): boolean {
    const key = `plugin.${code ?? ''}`;
    const screen = usePluginScreens().find((one) => one.key === key);
    const place = usePluginPlaces().placeOf(key);
    const { isMobile, state } = useSidebar();
    const folded = useFoldedGroups();

    if (screen === undefined || (place !== 'top' && place !== 'fits')) {
        return false;
    }

    return (
        screen.listed.length > 1 &&
        (isMobile || state === 'expanded') &&
        !folded(place === 'top' ? 'pinned' : screen.fits)
    );
}
