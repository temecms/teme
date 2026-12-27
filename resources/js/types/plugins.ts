import type { PluginCodeLists } from '@/components/plugins/plugin-code-access';
import type { ExtensionOrigin, ExtensionsData } from './extensions';

/** One line of what a plugin asks to do, in words, and whether an update adds it. */
export type PluginAccessLine = { words: string; new: boolean };

export type PluginState =
    | 'not_enabled'
    | 'enabled'
    | 'disabled'
    | 'disabled_on_server'
    | 'stopped_by_teme'
    | 'waiting'
    | 'cant_be_used'
    | 'code_gone'
    | 'some_parts_stopped';

/** What the page posts to enable a plugin: exactly what the dialog showed. */
export type PluginEnablePost = {
    version: string;
    capabilities: string[];
    hosts: string[];
    hooks: string[];
    settingHosts?: string[];
    /** Whether everyone who may use it has it in their menu; sent only for a plugin that asks. */
    inMenu?: boolean;
};

/**
 * The settings a plugin takes hosts from, by their labels, and the hosts
 * they name now; the outbound line the dialog shows in place of the plain
 * one it replaces, and the hosts under it.
 */
export type PluginSettingHosts = {
    settings: string[];
    hosts: string[];
    replaces: string;
    line: string;
    now: string;
};

/** One of a plugin’s recorded tables, with its approximate row count (-1 unknown). */
export type PluginTableRow = { name: string; rows: number };

/** One tool a plugin offers on the management API, as the consent dialog lists it (issue 785). */
export type PluginToolRow = {
    id: string;
    label: string;
    description: string;
    writes: boolean;
    permission: string | null;
};

/** One plugin as Manage › Plugins draws it (I-3353, I-3442). */
/** A host people named in a plugin's records or settings (issue 469). */
export type PluginHostRow = {
    host: string;
    waiting: boolean;
    by: string | null;
    at: string | null;
    /** The record that named it last; empty for a host its settings name. */
    title: string;
    setting: boolean;
};

export type PluginRowPage = {
    name: string;
    code: string;
    label: string;
    version: string;
    description: string;
    author: string;
    authorUrl: string;
    homepage: string;
    /** The address of the plugin’s own icon, or null to draw its initials. */
    icon: string | null;
    state: PluginState;
    badge: string;
    reason: string;
    /** Why its schedules don't run, with what to do; null when they do or it has none (docs/plans/plugin-sockets-1.md). */
    schedules: string | null;
    /** How big its declared scripts are, compressed, and whether they pass the 20 KB budget; null when it declares none. A warning, never a block. */
    scripts: { bytes: number; over: boolean } | null;
    /** Whether this version was found writing scripts straight into pages without declaring them. A warning, never a block. */
    undeclaredScripts: boolean;
    enabled: boolean;
    /** Turned off with every other plugin at once, to find a fault. */
    offWithAll: boolean;
    needsAttention: boolean;
    action: 'enable' | 'review' | 'migrate' | 'disable' | null;
    hasSettings: boolean;
    adds: string[];
    /** It asks to be in everyone's menu: the part it fits, and whether the dialog has that ticked; null when it doesn't ask (issue 1794). */
    menu: { fits: 'content' | 'structure' | 'manage'; ticked: boolean } | null;
    /** Each tool it offers on the management API, with the permission it needs; null permission: administrators only (issue 785). */
    tools: PluginToolRow[];
    /** Every setting's label, for the collapsed "Show its settings" part of the dialogs (issue 877). */
    settings: string[];
    agreedVersion: string | null;
    agreed: PluginAccessLine[];
    asks: PluginAccessLine[];
    listensFor: string[];
    /** The plugins it needs, by their own names, each with whether it is new (docs/plans/plugin-sockets-3.md). */
    requires: PluginAccessLine[];
    /** The plugins that need it, by their own names. */
    requiredBy: string[];
    shown: PluginEnablePost;
    agreedBefore: boolean;
    asksMore: boolean;
    /** The hosts people named that it may reach, waiting ones first; null when it takes none (issue 469). */
    hosts: PluginHostRow[] | null;
    tables: PluginTableRow[];
    /** What removing its data may also take; mayHoldValues says whether items may hold its own values, which the dialog counts when it opens. */
    savedData: { saved: boolean; secrets: number; mayHoldValues: boolean };
    canRemoveData: boolean;
    /** Part of the site's build, or installed here from the admin (I-211). */
    origin: ExtensionOrigin;
    /** The source kind it was installed from, when installed here. */
    source: string | null;
    canForget: boolean;
    /** Teme holds a record of it, so Uninstall… may be offered (greyed while enabled). */
    canUninstall: boolean;
    /** For a plugin granted ai: its AI cost this month and its own budget (null: the site's only), in micro-dollars; else null. */
    ai: { costMicrounits: number; budgetMicrounits: number | null } | null;
    /** What its types file last changed: each outcome, then types with field labels; empty when none. */
    typesChanges: {
        outcome: string;
        types: { handle: string; label: string; fields: string[] }[];
    }[];
};

/** The site’s AI budget and hourly limit, for the consent dialog’s figures. */
export type PluginAiSite = {
    /** Monthly budget in micro-dollars, or null when none is set. */
    budgetMicrounits: number | null;
    hourlyLimit: number;
};

/** A block or shortcode an import kept that a running plugin can take over, and its latest run. */
export type ImportedBlockRow = {
    plugin: string;
    pluginLabel: string;
    kind: 'block' | 'shortcode';
    name: string;
    count: number;
    run: {
        id: string;
        state: 'running' | 'stopped';
        done: number;
        total: number;
        failed: number;
    } | null;
    canChange: boolean;
};

export type PluginsPage = {
    plugins: PluginRowPage[];
    /** Each plugin's own page, by its code; none for one that opens nothing. */
    homes: Record<string, string>;
    importedBlocks?: ImportedBlockRow[];
    settingHosts: Record<string, PluginSettingHosts>;
    aiSite: PluginAiSite;
    /** Installing from the admin; null for anyone who may not install. */
    extensions: ExtensionsData | null;
    /** Where a page is put together from the ready-made parts; null on a live site. */
    tryParts?: string | null;
    /** What each plugin may run and load (issue 1879); null for a person who may not change site code. */
    codeLists?: PluginCodeLists | null;
};
