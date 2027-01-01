import type { CardMedia } from './editor';
import type { ExtensionOrigin, ExtensionsData } from './extensions';
import type { RegionsIndexPage } from './regions';
import type { FieldType } from './settings';

/** Settings › Design's four sections of theme settings. */
export type DesignFieldset = 'site' | 'latest' | 'content' | 'archive';

export type DesignField = {
    key: string;
    type: FieldType | 'menu' | 'term' | 'terms';
    label: string;
    description: string;
    options: Record<string, string>;
    /** Shown only while every other setting named here has this value, or one of these. */
    visibleWhen: Record<string, unknown>;
    /** A foldable section inside the fieldset; null when the setting sits at the top. */
    group: string | null;
    min: number | null;
    max: number | null;
    step: number | null;
    unit: string | null;
    /** A links (repeater) setting's fields. */
    fields?: DesignField[];
    itemTitle?: string | null;
    /** A term or terms setting's taxonomy, and the names of the terms chosen, by slug. */
    taxonomy?: string;
    names?: Record<string, string>;
};

/** A theme's state on Structure › Themes, as the server names it. */
export type ThemeState =
    | 'active'
    | 'previewing'
    | 'available'
    | 'incompatible'
    | 'broken';

/** The theme the design's draft would make live, while one is previewed. */
export type ThemePreview = {
    code: string;
    name: string;
    version: string;
    /** Whether its own settings or menu places hold unpublished changes. */
    changed: boolean;
};

export type DesignTheme = {
    code: string;
    name: string;
    version: string;
    description: string;
    author: string;
    authorUrl: string;
    homepage: string;
    usable: boolean;
    errors: string[];
    /** The theme the public site is drawn with now. */
    live: boolean;
    state: ThemeState;
    screenshot: string | null;
    /** Part of the site's build, or installed here from the admin (I-211). */
    origin: ExtensionOrigin;
    /** The source kind it was installed from, when installed here. */
    source: string | null;
    /** Its Composer package, when installed here. */
    package: string | null;
};

export type DesignSlot = {
    slot: string;
    key: string;
    label: string;
    navigationId: string;
};

/** The accent on one colour scheme, as the page draws it. */
export type AccentScheme = {
    accent: string;
    onAccent: string;
    ratio: number;
};

/** The site accent on each scheme the theme shows (I-457): lightened for the dark one. */
export type AccentSchemes = {
    light: AccentScheme;
    dark: AccentScheme | null;
};

export type DesignDraft = {
    by: string | null;
    at: string;
    /** How many settings the draft changes. */
    count: number;
    /** The draft's values by group, which Undo after a discard saves again. */
    values: Record<string, Record<string, unknown>>;
};

/** One of the site's languages, as a theme's words are written in it. */
export type WordsLanguage = {
    tag: string;
    /** Its own name, such as Français. */
    name: string;
    direction: 'ltr' | 'rtl';
    isDefault: boolean;
    /** The address each of the live preview's pages has in it; none for the default, whose pages have their own. */
    paths: Record<string, string>;
};

/** A theme's words per language (ThemeWords). */
export type ThemeWordsData = {
    /** The settings that hold words. */
    keys: string[];
    /** The default first. */
    languages: WordsLanguage[];
    /** The site's own words in each other language, by setting, the draft's over the live. */
    values: Record<string, Record<string, string>>;
    /** The words the theme brings, by setting, then language. */
    brought: Record<string, Record<string, string>>;
    /** The theme's own default for a setting it brings words for, and the language it is in. */
    own: Record<string, { words: string; language: string }>;
};

export type DesignPage = {
    themes: DesignTheme[];
    /** The theme chosen: the draft's, else the live one. */
    theme: string;
    /** The theme being previewed, or null. */
    preview: ThemePreview | null;
    themeGroup: string | null;
    fieldsets: Record<DesignFieldset, DesignField[]>;
    values: {
        design: Record<string, unknown>;
        theme: Record<string, unknown>;
    };
    /** Each media setting's chosen image, or null when none or gone. */
    media: Record<string, CardMedia | null>;
    slots: DesignSlot[];
    menus: { id: string; name: string }[];
    draft: DesignDraft | null;
    /** The theme's words in each of the site's languages; null for a theme whose settings hold none (issue 1940). */
    words: ThemeWordsData | null;
    /** Whether the chosen theme draws the site's logo, which it declares with images.logo. */
    themeShowsLogo: boolean;
    /** The active theme's regions and the rows it leaves unplaced, as Structure › Regions reads them. */
    regions: RegionsIndexPage;
    /** Whether the viewer may edit regions, so each links to where it is edited. */
    canEditRegions: boolean;
    /** The active theme's own cards its regions hold, which a switch away hides. */
    hiddenCards: HiddenThemeCard[];
    /** What a switch to another theme does, by its code. */
    switches: Record<string, ThemeSwitch>;
    /** Installing from the admin; null for anyone who may not install. */
    extensions: ExtensionsData | null;
};

/** A theme's own settings page: the chosen theme's fields, with its regions as chips. */
export type DesignSettingsPage = Omit<DesignPage, 'extensions'>;

/** A theme's settings page: the same, with the pages its live preview can show (Home, an article, an archive). */
export type LiveSettingsPage = DesignSettingsPage & {
    previewPages: { key: string; label: string; path: string }[];
};

/** What switching the site to a theme does, asked before it (issue 1750). */
export type ThemeSwitch = {
    /** Its menu places, each with the name of the menu it will show; null for none. */
    menus: { key: string; label: string; menu: string | null }[];
    /** The regions whose contents can be copied; `whole` is false when some of it can't come along. */
    copy: { key: string; label: string; whole: boolean }[];
    /** The labels of the filled regions it has no place for. */
    kept: string[];
    /** How many other saved design changes go live with it. */
    waiting: number;
};

/** One of the active theme's own cards that a switch hides (ThemeSwitchNotes::hiddenByLeaving). */
export type HiddenThemeCard = {
    /** "{theme}:{id}". */
    card: string;
    label: string;
    /** How many of the theme's regions hold it. */
    regions: number;
};
