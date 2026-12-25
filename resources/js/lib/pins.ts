import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { showToast } from '@/components/flash-toast';
import { __ } from '@/lib/i18n';
import { savePreferences } from '@/lib/preferences';
import type { AdminNavScreen } from '@/types';

/** Where a person pinned a plugin: a line at the top of the menu, one under Plugins, or nowhere. */
export type PinPlace = 'top' | 'under' | null;

/** The most plugins one place holds, as the server declares it (BuiltInPreferences). */
export const MOST_PINS = 10;

/** The plugins this person may open, from the menu's Plugins entry. */
export function usePluginScreens(): AdminNavScreen[] {
    return (
        usePage().props.nav.find((entry) => entry.key === 'plugins')?.screens ??
        []
    );
}

/**
 * This person's pins of plugins (issue 1758), read from their preferences
 * and saved there at once. A plugin is in one place at most, and one they
 * can no longer open is passed over.
 */
export function usePluginPins(): {
    top: AdminNavScreen[];
    under: AdminNavScreen[];
    placeOf: (key: string) => PinPlace;
    pin: (plugin: { key: string; label: string }, place: PinPlace) => void;
    saving: boolean;
} {
    const { preferences } = usePage().props;
    const screens = usePluginScreens();
    const [saving, setSaving] = useState(false);
    const known = (keys: string[]) =>
        keys
            .map((key) => screens.find((screen) => screen.key === key))
            .filter((screen) => screen !== undefined);
    const top = known(preferences['nav.pinned']);
    const under = known(preferences['nav.pinned_under']).filter(
        (screen) => !top.includes(screen),
    );
    const placeOf = (key: string): PinPlace =>
        top.some((screen) => screen.key === key)
            ? 'top'
            : under.some((screen) => screen.key === key)
              ? 'under'
              : null;

    const pin = (plugin: { key: string; label: string }, place: PinPlace) => {
        const { key, label: name } = plugin;

        if (saving || place === placeOf(key)) {
            return;
        }

        const without = (screenList: AdminNavScreen[]) =>
            screenList
                .map((screen) => screen.key)
                .filter((kept) => kept !== key);
        const next = { top: without(top), under: without(under) };

        if (place !== null) {
            if (next[place].length >= MOST_PINS) {
                showToast({
                    type: 'error',
                    message: __(
                        'That place holds :count plugins at most. Take one out first.',
                        { count: MOST_PINS },
                    ),
                });

                return;
            }

            next[place].push(key);
        }

        setSaving(true);
        void savePreferences({
            'nav.pinned': next.top,
            'nav.pinned_under': next.under,
        }).then((kept) => {
            setSaving(false);

            if (!kept) {
                showToast({
                    type: 'error',
                    message: __(
                        "Couldn't save your menu. Try again in a moment.",
                    ),
                });

                return;
            }

            showToast({
                type: 'success',
                message:
                    place === 'top'
                        ? __(':name is at the top of your menu.', { name })
                        : place === 'under'
                          ? __(':name is under Plugins in your menu.', { name })
                          : __(':name is out of your menu.', { name }),
            });
            router.reload({ only: ['preferences'] });
        });
    };

    return { top, under, placeOf, pin, saving };
}
