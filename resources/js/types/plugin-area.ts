import type { PluginSpotEntry } from '@/components/plugins/spot-props';
import type { FieldLayout, PluginActionConfirm } from '@/types/settings';
import type { VisibleWhenRule } from '@/lib/visible-when';
import type { PluginWebsiteRow } from '@/components/fields/ad-websites';
import type { UndecidedScript } from '@/components/fields/code-approval';
import type { PluginCellValue } from '@/types/plugin-columns';

/** The plugin an area belongs to: its code, its own name, and its picture when it has one (I-3468). */
export type AreaPluginRef = {
    code: string;
    name: string;
    /** The area-header icon URL, or null when the package has none. */
    icon?: string | null;
};

export type AreaFiguresBlock = {
    id: string;
    type: 'figures';
    /** Empty-state description; core default when the plugin declared none. */
    empty: string;
    items: {
        id: string;
        label: string;
        format: 'number' | 'percent' | 'text';
    }[];
};

export type AreaChartBlock = {
    id: string;
    type: 'chart';
    label: string;
    kind: 'line' | 'bar';
    series: { id: string; label: string }[];
};

export type AreaRowConfirm = {
    title: string;
    text: string | null;
    button: string;
    cancel: string;
};

export type AreaCustomRowAction = {
    id: string;
    label: string;
    confirm: AreaRowConfirm | null;
    /** Quiet pill after status while the job runs. */
    queued: string;
    icon: string | null;
};

/** One of the plugin's own buttons on a record's page; its choices open a menu. */
export type AreaRecordAction = AreaCustomRowAction & {
    choices: { value: string; label: string }[] | null;
};

export type AreaTableBlock = {
    id: string;
    type: 'table';
    record: { id: string; label: string; plural: string };
    columns: {
        id: string;
        label: string;
        kind: 'text' | 'number' | 'badge' | 'link' | 'switch' | 'time' | 'code';
        sortable: boolean;
        /** Empty link cell text; only on link columns. */
        empty?: string;
    }[];
    /** Whether a new record can be started; false for a report. */
    add: boolean;
    /** A report's rows open to read. */
    readOnly: boolean;
    search: boolean;
    filters: {
        id: string;
        label: string;
        options: { value: string; label: string }[];
    }[];
    perPage: number;
    rowActions: string[];
    bulkActions: string[];
    /** Declared actions marked for rows, in menu order before Enable/Disable. */
    customActions?: AreaCustomRowAction[];
};

export type AreaActionsBlock = {
    id: string;
    type: 'actions';
    actions: {
        id: string;
        label: string;
        description: string | null;
        /** The confirmation dialog's words; null when it runs at once. */
        confirm: PluginActionConfirm | null;
    }[];
};

export type AreaNoticeBlock = {
    id: string;
    type: 'notice';
    text: string;
    tone: 'ok' | 'neutral' | 'info' | 'warn' | 'danger';
};

/** Core's approval block for the plugin's AI proposals: it takes no data from the plugin. */
export type AreaProposalsBlock = {
    id: string;
    type: 'proposals';
};

export type AreaBlock =
    | AreaFiguresBlock
    | AreaChartBlock
    | AreaTableBlock
    | AreaActionsBlock
    | AreaNoticeBlock
    | AreaProposalsBlock;

export type AreaFiguresData = {
    items: {
        id: string;
        label: string;
        format: 'number' | 'percent' | 'text';
        value: string | number | null;
        change: number | null;
        thing?: string | null;
        before?: string | null;
    }[];
    failed: string | null;
    empty?: boolean;
};

export type AreaChartData = {
    labels: string[];
    series: {
        id: string;
        label: string;
        values: number[];
        dashed?: boolean;
    }[];
    failed: string | null;
    empty?: boolean;
};

/** One period of the menu, and the key that chooses it (issue 891). */
export type AreaPeriodOption = {
    id: string;
    label: string;
    key: string | null;
};

/** What a chart's label stands for: an hour, a day, a week from Monday, or a month. */
export type AreaChartUnit = 'hour' | 'day' | 'week' | 'month';

export type AreaPeriodProps = {
    id: string;
    options: { id: string; label: string }[];
    /** The menu's groups: Days, Months and year, Longer. */
    groups?: { id: string; label: string; options: AreaPeriodOption[] }[];
    /** The chosen period's name, as the menu's button shows it. */
    label?: string;
    range: string;
    /** The comparison sentence; null when the person compares nothing. */
    compare: string | null;
    /** The person's Compare switch. */
    compares?: boolean;
    unit?: AreaChartUnit;
    /** A custom range's dates, as Y-m-d; null for any other period. */
    from?: string | null;
    to?: string | null;
    timezone: string;
    lower: string;
    before: string;
};

export type AreaRecordHeader = {
    status: string | null;
    tone: 'ok' | 'neutral' | 'info' | 'warn' | 'danger';
    meta: string[];
};

export type AreaRowsData = {
    rows: {
        id: string;
        cells: Record<string, PluginCellValue>;
        unavailable: string[];
        /** By action, what it may be run for on this row; an action with none here runs as it is. */
        choices?: Record<string, { value: string; label: string }[]>;
        /** Custom action ids with a waiting or running job for this row. */
        queued?: string[];
    }[];
    total: number | null;
    failed: string | null;
};

/** What one table asks: its search, filters, sort and page. */
export type AreaTableAsk = {
    page?: string;
    search?: string;
    filters?: Record<string, string>;
    sort?: string;
    direction?: 'asc' | 'desc';
};

/** A button of a part: `href` for one that opens a page, else the action it asks of the plugin. */
export type AreaPartButton = {
    label: string;
    href: string | null;
    action: string | null;
    value: string;
    /** What it asks first; empty for one that acts at once. */
    question: string;
    explanation: string;
};

type HeldParts = { title: string; parts: AreaPart[] }[];

/** One ready-made part of a plugin's page, as the server checked it (issue 1785). */
export type AreaPart =
    | { kind: 'heading' | 'small' | 'copy'; title: string; text: string }
    | {
          kind: 'text' | 'nothing-yet';
          title: string;
          text: string;
          button: AreaPartButton | null;
      }
    | {
          kind: 'bars';
          title: string;
          bars: {
              label: string;
              value: number;
              outOf: number;
              shown: string;
          }[];
      }
    | {
          kind: 'values';
          title: string;
          values: { name: string; value: string; href: string | null }[];
      }
    | { kind: 'picture'; src: string; alt: string }
    | { kind: 'block'; id: string }
    | {
          kind: 'side-by-side' | 'fold';
          label: string;
          inside: HeldParts;
      }
    | { kind: 'tabs'; label: string; inside: HeldParts };

export type PluginAreaPageProps = {
    plugin: AreaPluginRef;
    area: {
        label: string;
        description: string;
        /** Its pages as a row of tabs, or as a list at the side (issue 1186); `menu` is drawn as the list (issue 1758). */
        navigation: 'tabs' | 'sidebar' | 'menu';
    };
    tabs: {
        id: string;
        label: string;
        /** The heading it is listed under at the side; null for none. */
        group?: string | null;
        current: boolean;
        href?: string;
        /** Drawn beside the tab label when the page has a count. */
        count?: number;
    }[];
    current: { id: string; label: string };
    blocks: AreaBlock[];
    /** What the page shows, for one the plugin draws from parts, and the line shown when it couldn't say (issue 1787). */
    parts?: { list: AreaPart[]; failed: string | null };
    asks: Record<string, AreaTableAsk>;
    /** Statistics period when the page has figures or charts. */
    period?: AreaPeriodProps | null;
    /** Deferred tab counts by page id. */
    counts?: Record<string, number> | null;
    /** How many of this plugin's scripts wait for approval. */
    waitingScripts?: number;
    waitingNoun?: string;
    waitingNouns?: string;
    reviewScripts?: string;
} & Record<`block_${string}`, unknown>;

export type AreaChoice = { value: string; label: string };

export type AreaField = {
    key: string;
    type:
        | 'text'
        | 'textarea'
        | 'number'
        | 'boolean'
        | 'select'
        | 'multiselect'
        | 'email'
        | 'url'
        | 'color'
        | 'code'
        | 'datetime'
        | 'time'
        | 'secret'
        | 'types'
        | 'terms'
        | 'items'
        | 'region'
        | 'repeater'
        | 'person';
    label: string;
    description: string;
    required: boolean;
    min: number | null;
    max: number | null;
    maxLength: number | null;
    visibleWhen: VisibleWhenRule;
    scripts: boolean;
    choices: AreaChoice[];
    fields: AreaField[];
    minItems: number;
    maxItems: number;
    itemLabel: string;
    itemTitle: string | null;
    empty: unknown;
    /** A terms field stores each term's slug, not its ID. */
    storeAs: 'id' | 'slug' | null;
    /** A select whose options the plugin lists as the form opens. */
    fromPlugin?: boolean;
    /** The line shown when the plugin couldn't list its options this time; null when it could. */
    choicesFailed?: string | null;
    /** The chosen items, or the stored slugs, with the name each one has now (null: none). */
    chips: {
        value: string;
        label: string | null;
        kind?: string;
        /** Where a chosen item opens. */
        href?: string;
    }[];
    /** The slugs a terms field stores that no term has now. */
    stale: string[];
    /** The taxonomy a terms field draws its terms from. */
    taxonomy?: string | null;
    /** The taxonomy's singular name in lower case, for a sentence about one of its terms. */
    taxonomySingular?: string | null;
    taxonomyPlural?: string | null;
    /** The plugin's name, as the words it shows name it. */
    plugin?: string;
    /** A person field: whether several accounts may be chosen (issue 894). */
    multiple?: boolean;
    /** A secret field: whether a key can be generated for it. */
    generate?: boolean;
    /** A person field's choices: who may write, by name. */
    people?: AreaChoice[];
    /** A several-person field's: how many of its accounts are gone, dropped from the list. */
    removed?: number;
    /** The unit a number counts in: a repeater setting's fields alone have one. */
    unit?: string | null;
    /** How the plugin asks it to look; null for the usual look. */
    layout?: FieldLayout | null;
};

export type PluginRecordPageProps = {
    plugin: AreaPluginRef;
    back: string;
    /** The area, its pages and their counts, for the crumbs and the list at the side. */
    area: PluginAreaPageProps['area'];
    tabs: PluginAreaPageProps['tabs'];
    counts?: Record<string, number> | null;
    /** A report: opened to read, with no Save (issue 1187). */
    readOnly: boolean;
    record: { id: string; label: string; plural: string };
    id: string | null;
    title: string;
    sections: {
        id: string;
        label: string;
        description: string;
        /** Whether it stands in the column beside the others, where there is room. */
        side: boolean;
        /** The plugin's own preview of the section. */
        preview: PluginSpotEntry | null;
        fields: AreaField[];
    }[];
    values: Record<string, unknown>;
    failed: string | null;
    deletable: boolean;
    /** Whether another of its kind can be added, so its page offers Add too (issue 1884). */
    adds: boolean;
    /** Opens the item the record is in the editor; null when it isn't one this person may edit. */
    editor: string | null;
    /** Status and meta under the title; null means title only. */
    header?: AreaRecordHeader | null;
    /** The plugin's own buttons on the page; none for a record not yet saved. */
    actions: AreaRecordAction[];
    /**
     * The code fields' scripts that aren't approved, by the field's path,
     * and whether this person may approve them here (the decided Q2).
     */
    scripts: {
        waiting: Record<string, UndecidedScript[]>;
        approver: boolean;
        /** The websites the plugin's markup may load from (issue 872). */
        websites: {
            pluginName: string;
            rows: PluginWebsiteRow[];
            /** By the code field's path, the addresses it loads from that can never be allowed (issue 883). */
            unusable: Record<string, string[]>;
            /** By the code field's path, the websites its saved code names, each "kind host" (issue 1875). */
            named: Record<string, string[]>;
        };
    };
    /** The hosts this record names that no one agreed to yet, by field, and whether this person may agree (issue 469). */
    hosts: { waiting: Record<string, string>; manager: boolean };
    /** The record's own statistics blocks (issue 892); null without a Statistics tab. */
    statistics?: (AreaFiguresBlock | AreaChartBlock)[] | null;
    /** The period those statistics follow; null without a Statistics tab. */
    period?: AreaPeriodProps | null;
    /** The tab the page opens on. */
    tab?: 'details' | 'statistics';
} & Record<`block_${string}`, unknown>;
