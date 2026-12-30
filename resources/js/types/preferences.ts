/** A list's filters under the name their person gave them. */
export type SavedView = { name: string; filters: Record<string, string> };

/**
 * The signed-in person's preferences, defaults applied (PreferencesFor), as
 * every screen reads them from the shared `preferences` prop. Keyed by the
 * built-in keys; a preference a later part declares arrives as another key.
 */
export type Preferences = {
    'editor.spellcheck': boolean;
    'editor.smart_quotes': boolean;
    'editor.rail_width': number;
    'editor.focus_mode_default': boolean;
    /** The tools pinned to the editor's bar, in order (DS 4.39). */
    'editor.pinned_tools': string[];
    'lists.per_page': number;
    'appearance.mode': 'light' | 'dark' | 'system';
    'dashboard.getting_started_hidden': boolean;
    /** The period menu's Compare switch on a plugin's statistics (issue 891). */
    'plugins.statistics.compare': boolean;
    /** The release whose Home notice this person hid; empty when none (issue 1002). */
    'updates.hidden_version': string;
    'dashboard.order': string[];
    'dashboard.hidden': string[];
    'dashboard.sizes': string[];
    /** Whether that arrangement was made on the two-column Home (issue 1900). */
    'dashboard.columns': boolean;
    /** Screen options: the columns each type's list shows, by column id. */
    [key: `lists.${string}.columns`]: string[];
    /** The list as the person left it, and the filters they saved under a name (issue 1375). */
    [key: `lists.${string}.kept_filters`]: Record<string, string>;
    [key: `lists.${string}.saved_views`]: SavedView[];
    'nav.hidden': string[];
    'nav.order': string[];
    /** Plugins this person pinned (issue 1758): at the top of the menu, and under Plugins. */
    'nav.pinned': string[];
    'nav.pinned_under': string[];
    /** Plugins in the part of the menu they fit, and those left out of it (issue 1794). */
    'nav.fitted': string[];
    'nav.left_out': string[];
    [key: string]: unknown;
};
