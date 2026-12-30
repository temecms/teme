import type { PluginSpotEntry } from '@/components/plugins/spot-props';
import type { PluginCellValue } from '@/types/plugin-columns';
import type { AccentSchemes } from './design';
import type { CardMedia } from '@/types/editor';

export type FieldType =
    | 'text'
    | 'textarea'
    | 'number'
    | 'boolean'
    | 'select'
    | 'multiselect'
    | 'url'
    | 'email'
    | 'secret'
    | 'timezone'
    | 'color'
    | 'media'
    | 'pairs'
    | 'urls'
    | 'person'
    | 'content'
    | 'time'
    | 'hours'
    | 'term'
    | 'type'
    | 'code'
    | 'repeater'
    | 'switches';

export type FieldDefinition = {
    key: string;
    type: FieldType;
    label: string;
    description: string;
    options: Record<string, string>;
    min: number | null;
    max: number | null;
    maxLength: number | null;
    required: boolean;
    example: string | null;
    /** A card field's declared default, which a select shows until a value is chosen (cards only). */
    default?: unknown;
    /** The unit a number counts in, shown beside its field; null for none. */
    unit: string | null;
    /** A person setting's choices: who may write, by name, and the chosen person while they have an account. */
    people?: { value: string; label: string }[];
    /** A term, type or person setting's: whether it holds several, ticked, rather than one. */
    multiple?: boolean;
    /** A several-person setting's: how many of its accounts are gone, dropped from the list (issue 858). */
    removed?: number;
    /** A secret the server generates: the key's length, and the address that makes a new one (issue 868). */
    generate?: { length: number; url: string } | null;
    /** The other settings' values this one shows for: every entry must hold (empty: always). */
    visibleWhen?: Record<string, VisibleWhenValue | VisibleWhenValue[]>;
    /** The other settings' values this one can be changed for; otherwise it shows greyed. */
    enabledWhen?: Record<string, VisibleWhenValue | VisibleWhenValue[]>;
    /** A multiselect's options that can't be chosen now, by value: why, and where to fix it (href null without the right to). */
    unavailable?: Record<
        string,
        { reason: string; linkLabel: string | null; href: string | null }
    >;
    /** A switches setting's switches, as its plugin gave them when the page opened. */
    choices?: SettingChoice[];
    /** A plugin's setting: the id of the section it sits in (docs/plans/plugin-sockets-2.md, A4), or null. */
    section?: string | null;
    /** A repeater setting's fields, one item's worth (A5). */
    fields?: FieldDefinition[];
    /** A repeater setting's item, as its Add button names it. */
    itemLabel?: string;
    /** The key of the field whose value titles a collapsed item. */
    itemTitle?: string | null;
    /** How a plugin asks the setting to look; null or left out for the usual look. */
    layout?: FieldLayout | null;
};

/** How a field of a plugin's form looks (docs/guides/developers/plugins/form-layout.md). */
export type FieldLayout = {
    /** Its part of a row; null for the whole of it. */
    width: 'half' | 'third' | null;
    look: 'buttons' | 'pictures' | 'slider' | null;
    /** For the look pictures: each option's picture; null for one whose file is missing. */
    pictures: Record<string, string | null>;
    /** The longer help behind a question mark. */
    help: string | null;
    above: {
        kind: 'heading' | 'note' | 'line' | 'picture';
        label: string | null;
        text: string | null;
        image: string | null;
        alt: string | null;
    }[];
    /** The label of the button beside it. */
    button: string | null;
    /** The plugin's own control in place of Teme's. */
    control: PluginSpotEntry | null;
};

/** One switch of a switches setting. */
export type SettingChoice = {
    value: string;
    label: string;
    /** A quiet note beside it, such as a count; null for none. */
    note: string | null;
    /** Why it can't be changed here; it then shows switched off and greyed. */
    unavailable: string | null;
};

/** A plugin's action, as its settings page offers it (round 1, A5). */
export type PluginActionOffer = {
    id: string;
    label: string;
    description: string | null;
    /** The words of core's confirmation dialog; null when it runs at once. */
    confirm: PluginActionConfirm | null;
};

/** A declared action's confirmation words, defaults already applied. */
export type PluginActionConfirm = {
    title: string;
    text: string | null;
    button: string;
    cancel: string;
};

/** A plugin's list, as its settings page shows it (round 1, A6). */
export type PluginListShown = {
    id: string;
    label: string;
    description: string | null;
    columns: { id: string; label: string; kind: string }[];
    rows: Record<string, PluginCellValue>[];
    failed: string | null;
};

/** One value a condition can name. */
type VisibleWhenValue = string | number | boolean;

export type SecretStatus = {
    isSet: boolean;
    source: 'database' | 'environment' | null;
};

/** An email service Settings › Email offers, with its own words for what it asks. */
export type EmailService = {
    key: string;
    name: string;
    /** Made for sending from a site, a person's mailbox, or any other. */
    kind: 'sending' | 'mailbox' | 'other';
    host: string;
    port: number;
    /** The username, where it is the same for everyone. */
    username: string | null;
    usernameLabel: string;
    passwordLabel: string;
};

/** Settings › Email (issue 646). */
export type EmailSettingsPage = {
    description: string;
    values: {
        service: string;
        host: string;
        port: number;
        username: string;
        from_name: string;
        from_address: string;
    };
    /** Whether a password is kept. */
    held: boolean;
    version: number;
    services: EmailService[];
    /** What the server's own settings say, when they come first. */
    server: {
        mailer: string;
        host: string;
        port: string;
        username: string;
        name: string;
        address: string;
    } | null;
    /** Whether an email leaves the site at all. */
    sends: boolean;
    through: string;
    lastTest: { worked: boolean; to: string; at: string } | null;
    /** The person's own address, where a test goes. */
    me: string;
    siteName: string;
    domain: string;
};

/** How a test email went. */
export type EmailTestResult = {
    ok: boolean;
    title: string;
    words: string;
    /** What the mail server said, when it refused. */
    answer: string | null;
};

/** One Settings page in the Settings menu, as `settingsNav` shares it. */
export type SettingsNavItem = {
    key: string;
    label: string;
    href: string;
};

/** What Find a setting answers: Settings pages, then settings, in the menu's order. */
export type SettingsFound = {
    screens: { key: string; label: string; href: string }[];
    settings: { key: string; label: string; screen: string; href: string }[];
};

/** Reading's Home page: the addresses group's three settings, and whether this person may change them. */
export type HomePageSection = {
    frontShows: string;
    frontPageId: string;
    postsPageId: string;
    frontModes: { latest: string; page: string };
    /** The chosen pages' titles, by ID. */
    chosenPages: Record<string, string>;
    /** The types the latest list holds, as the Home page names them: "posts", "posts and films"; "items" when none is ticked. */
    latestWords: string;
    /** The types a home page or posts page may be: public, with no archive. */
    pageTypes: string[];
    canChange: boolean;
};

/** General's brand colour (I-457): the design group's accent, and what its contrast is read against. */
export type BrandColourSection = {
    value: string;
    /** The live theme's own accent, used while the brand colour is empty. */
    themeAccent: string | null;
    /** The live theme's backgrounds: checked on light, lightened for dark. */
    bases: { light: string; dark?: string };
    /** The two text colours the brand colour can take. */
    onColors: [string, string];
    /** How each scheme draws the saved colour, as the server works it out; null while it is empty. */
    schemes: AccentSchemes | null;
    version: number;
    canChange: boolean;
};

/** Where a plugin's settings file is exported, previewed and applied. */
export type PluginTransfer = {
    export: string;
    preview: string;
    apply: string;
    onPage: boolean;
    /** The plugin's records a file can carry (issue 966); empty when none can. */
    records: { label: string; plural: string }[];
};

export type SettingsGroupPage = {
    /** The page's own heading: a renamed group's (Writing, People), else the group's. */
    heading: { key: string; label: string; description: string };
    /** The heading the group's form sits under, such as People's "Sign-in rules", or null. */
    section: string | null;
    /** `sensitive`: saving asks for a fresh password confirmation. */
    group: {
        key: string;
        label: string;
        description: string;
        sensitive: boolean;
    };
    fields: FieldDefinition[];
    values: Record<string, unknown>;
    secrets: Record<string, SecretStatus>;
    media: Record<string, CardMedia | null>;
    version: number;
    /** Reading's line under Posts per page: the live theme's name, or null, and its own number. */
    themePerPage: { theme: string | null; number: number } | null;
    /** The People page's default picture: where it comes from, and whether this person may change it; null on every other page. */
    peoplePictures?: {
        value: string;
        version: number;
        canChange: boolean;
    } | null;
    homePage: HomePageSection | null;
    brandColour: BrandColourSection | null;
    /** Media's image widths, as information: not a setting; and the server's own upload limit. */
    imageWidths: {
        rows: { term: string; value: string }[];
        hint: string;
        uploadLimit: string;
    } | null;
    /** Media's Regenerate copies: the latest run and whether this person may start one; null on every other page. */
    mediaCopies?: {
        run: {
            id: string;
            state: 'running' | 'stopped' | 'finished';
            done: number;
            total: number;
        } | null;
        canChange: boolean;
    } | null;
    /** The page's sections, each its title, its line and its settings' keys, or null for one panel. */
    panels:
        | {
              title: string;
              description: string;
              keys: string[];
              /** The plugin's own preview of the section. */
              preview?: PluginSpotEntry | null;
          }[]
        | null;
    /** A plugin's settings page: its declared actions (round 1, A5). */
    pluginActions?: PluginActionOffer[];
    /** A plugin's settings to and from a file: where it goes, and whether this page shows its two actions. */
    pluginTransfer?: PluginTransfer | null;
    /** A plugin's settings page: its declared lists (round 1, A6). */
    pluginLists?: PluginListShown[];
    /** The group's words in other languages (docs/proposals/multilingual-screens.md, 6): null on a site with one language or a group with no words. */
    words?: SettingsWordsSection | null;
    /** One sentence above the form when something needs the person, such as Updates' Dokploy key; null on most pages. */
    notice?: string | null;
    /** A plugin's settings page: the plugin's name, for its mark; null on core's pages. */
    plugin?: string | null;
    /** View only: the permission that changes the group, in words, and the roles that hold it; null for someone who may change it. */
    readOnly?: { permission: string; holders: string } | null;
};

/** A settings group's "In other languages" table. */
export type SettingsWordsSection = {
    /** The site's other languages, in order. */
    languages: { tag: string; name: string }[];
    /** The group's word settings. */
    fields: { key: string; label: string; multiline: boolean }[];
    /** The default language's words, each field's placeholder. */
    defaults: Record<string, string>;
    /** Each language's own words, by tag; a word left out falls back. */
    values: Record<string, Record<string, string>>;
    version: number;
};

export type DiscussionFieldset = {
    legend: string;
    /** The fieldset's one line, under its title. */
    description: string;
    /** A drawn line of words that isn't a setting, first in its fieldset, or null (D4). */
    info: { label: string; value: string; hint: string } | null;
    fields: FieldDefinition[];
};

export type DiscussionSettingsPage = {
    /** The discussion group's description, under the page's heading. */
    description: string;
    /** The switch (E1): its field, its value, its group's version, and whether this person may change it. */
    comments: {
        field: FieldDefinition;
        value: 'on' | 'off';
        version: number;
        canSwitch: boolean;
    };
    /** v9's five fieldsets with their settings, or [] while comments are off (E1). */
    fieldsets: DiscussionFieldset[];
    /** The discussion group's values, defaults applied; {} while comments are off. */
    values: Record<string, unknown>;
    /** The discussion group's version, to save against. */
    version: number;
};

export type SiteCodeEntry = {
    id: string;
    name: string;
    placement: 'head' | 'body-start' | 'body-end';
    code: string;
    on: boolean;
    structuredData: boolean;
    origins: string[]; // the hosts declared for it, without https://
    websites: Record<string, string[]>; // the hosts declared for it by kind (issue 872), without https://
    found: string[]; // the origins found in its code, with https://
    changedBy: string;
    changedAt: string; // ISO 8601, UTC
};

export type SiteCodeChange = {
    id: number;
    what: 'Added' | 'Changed' | 'Switched on' | 'Switched off' | 'Deleted';
    name: string;
    who: string;
    when: string; // ISO 8601, UTC
    before: string | null; // "{label}, on|off\n{code}"
    after: string | null;
    beforeOrigins: string[] | null; // the declared hosts; null where there was nothing
    afterOrigins: string[] | null;
};

export type SiteCodePage = {
    adsTxt: string;
    adsTxtMode: 'text' | 'redirect';
    adsTxtRedirect: string;
    adsTxtVersion: number;
    locked: boolean;
    siteTimezone: string;
    places: {
        key: 'head' | 'body-start' | 'body-end';
        label: string;
        where: string;
        entries: SiteCodeEntry[];
    }[];
    changes: SiteCodeChange[];
};

export type SearchAndSocialRow = {
    /** TitlesAndListing::template()'s row: `type:{key}`, `taxonomy:{key}`, `home`, `author`, `date`, `search`, `not_found`. */
    key: string;
    label: string;
    /** The template setting's key, and its default for the placeholder and an empty row. */
    template: string;
    default: string;
    /** The hide box's setting key, or null where the row has none. */
    hide: string | null;
    /** The words in the hide box's place, or null. */
    note: string | null;
    /** The example's tokens, and the home row's second page's (I-904), or null. */
    tokens: Record<string, string>;
    pageTwo: Record<string, string> | null;
};

export type SearchAndSocialSection = {
    key: string;
    label: string;
    /** Core's words under the section's settings (SearchAndSocialScreen::NOTES), or null. */
    note: string | null;
    fields: FieldDefinition[];
};

export type PublisherScreen = {
    /** Each kind in the order drawn; group names its option group, null for Nobody and A person. */
    kinds: { value: string; label: string; group: string | null }[];
    /** What an empty Name gives. */
    siteTitle: string;
    /** The person the site represents has no account (I-878). */
    personGone: boolean;
};

export type SearchAndSocialPage = {
    description: string;
    /** app()->isProduction(): false shows the notice (I-873). */
    live: boolean;
    discouraged: boolean;
    /** Absolute addresses, made now (rule 9); the sitemap's null while discouraged. */
    files: { sitemap: string | null; robots: string; feed: string };
    sections: SearchAndSocialSection[];
    titles: {
        separator: string;
        themeName: string;
        tokens: string[];
        rows: SearchAndSocialRow[];
    };
    robots: { text: string; crawlers: string[] };
    /** Settings › Site code for whoever holds site-code.manage, else null. */
    siteCodeUrl: string | null;
    /** Tools › Redirects' 404 log for whoever holds redirects.manage, else null. */
    notFoundLogUrl: string | null;
    values: Record<string, unknown>;
    media: Record<string, CardMedia | null>;
    publisher: PublisherScreen;
    home: HomePageScreen;
    version: number;
};

/** The home page's part of Search and social (issue 2014): the page it is, or each language's words while it shows the latest posts. */
export type HomePageScreen = {
    front: { title: string; edit: string | null } | null;
    languages: HomePageLanguage[];
};

export type HomePageLanguage = {
    tag: string;
    name: string;
    isDefault: boolean;
    /** The home page's address in this language. */
    address: string;
    site: string;
    tagline: string;
    /** Its own value of each setting, '' where it has none. */
    words: Record<string, string>;
    /** Its own picture. */
    media: CardMedia | null;
};
