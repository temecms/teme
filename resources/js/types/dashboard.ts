import type { PluginSpotEntry } from '@/components/plugins/spot-props';
import type {
    AreaBlock,
    AreaChartData,
    AreaFiguresData,
    AreaRowsData,
} from '@/types/plugin-area';

/** One row of a dashboard panel: an item, a line in words, where it opens. */
export type DashboardRow = {
    id: string;
    title: string;
    subtitle: string;
    url: string;
    /** ISO 8601: the time the panel's rows are sorted by. */
    at: string;
};

/** How wide a panel is drawn. */
export type PanelSize = 'small' | 'medium' | 'large' | 'full';

/** What a panel draws: rows from its query, the quick draft form, or site status. */
export type PanelKind =
    | 'rows'
    | 'quick-draft'
    | 'site-status'
    | 'plugin'
    | 'figures'
    | 'part'
    | 'needs'
    | 'latest'
    | 'work'
    | 'publishing'
    | 'comments';

/** What Needs you draws beside the site status's problems, which every page has (issue 1900). */
export type NeedsData = {
    returned: DashboardRow[];
    reviews: {
        count: number;
        oldest: string;
        url: string;
        first: {
            id: string;
            title: string;
            by: string | null;
            at: string;
            url: string;
        }[];
    } | null;
    comments: {
        count: number;
        newest: string | null;
        /** False for someone who looks after the comments on their own posts only. */
        everyones: boolean;
        url: string;
    } | null;
    updates: { plugins: string[]; themes: string[]; url: string } | null;
};

/** The posts published last, each with how it does. */
export type LatestData = {
    everyones: boolean;
    /** Whether something counts views. */
    counting: boolean;
    seeAll: string;
    items: {
        id: string;
        title: string;
        by: string | null;
        at: string;
        url: string;
        /** Views over 30 days; null while nothing counts them. */
        views: number | null;
        /** Approved comments; null while comments are off. */
        comments: number | null;
    }[];
};

/** What a person worked on last, and what happened last across the site. */
export type WorkData = {
    mine: {
        id: string;
        title: string;
        url: string;
        state:
            | 'returned'
            | 'review'
            | 'scheduled'
            | 'published'
            | 'changed'
            | 'draft';
        at: string;
    }[];
    /** Null for someone who works on their own posts only. */
    everyones:
        | {
              id: string;
              title: string;
              url: string;
              did: 'published' | 'changed' | 'submitted';
              by: string | null;
              at: string;
          }[]
        | null;
};

/** How many were published in each of eight weeks, this one last. */
export type PublishingData = { weeks: number[] };

/** The newest comments that wait. */
export type NewCommentsData = {
    comments: { id: string; by: string | null; on: string; text: string }[];
    seeAll: string;
};

/** The site status checks a person may act on, by what each is about. */
export type SiteHealthData = { checks: { label: string; keys: string[] }[] };

/** What the Readers panel draws, from the figures cache (issue 609). */
export type ReaderFigures = {
    span: 7 | 28;
    /** off: no source chosen; new: chosen, nothing counted yet; failing: the last ask failed. */
    state: 'off' | 'new' | 'ok' | 'failing';
    source: { plugin: string; label: string } | null;
    freshness: 'live' | 'minutes' | 'hours' | null;
    asOf: string | null;
    failedAt: string | null;
    lastOkAt: string | null;
    views: number;
    previousViews: number;
    visitors: number | null;
    previousVisitors: number | null;
    /** A bar each: a day of the 7, or a week of the 28, from `day` to `until`. */
    days: { day: string; until: string; views: number; today: boolean }[];
    top: { id: string; title: string; views: number; url: string }[];
    zone: string;
    postsUrl: string;
    /** The buttons for a person who manages plugins; null for everyone else. */
    actions: { plugins: string; choices: string; retry: string | null } | null;
};

/** One panel the person's Home screen shows; empty panels are never sent. */
export type DashboardPanelData = {
    key: string;
    label: string;
    rows: DashboardRow[];
    /** The list that answers the panel in full, or null. */
    seeAll: string | null;
    /** True when this panel's query failed; the rest of Home still shows. */
    failed: boolean;
    /** A plugin's panel: its blocks, each read for the person; empty for other panels. */
    blocks?: DashboardPluginBlock[];
    /** The Readers panel's figures; absent for other panels. */
    figures?: ReaderFigures;
    /** What core's own panels with more than rows draw, by the panel's kind; null when it couldn't be read. */
    data?:
        | NeedsData
        | LatestData
        | WorkData
        | PublishingData
        | NewCommentsData
        | SiteHealthData
        | null;
    /** A panel its plugin draws itself (issue 1362); absent for other panels. */
    part?: PluginSpotEntry;
};

/** One block of a plugin's Home panel: its area frame, with its data read for the person (null for a notice). */
export type DashboardPluginBlock = AreaBlock & {
    data: AreaFiguresData | AreaChartData | AreaRowsData | null;
    /** True when the block couldn't be read at all. */
    failed?: boolean;
};

/** One panel the person may see, empty or hidden, for Customize. */
export type DashboardCatalogueEntry = {
    key: string;
    label: string;
    size: PanelSize;
    kind: PanelKind;
    owner: string;
    /** The plugin's name when owner is not core; null for core. */
    ownerName: string | null;
};

/** The person's arrangement of Home panels. */
export type DashboardLayout = {
    order: string[];
    hidden: string[];
    sizes: Record<string, PanelSize>;
    /** Two columns, as Home starts; false for one arranged before them, which keeps its grid until it is reset (issue 1900). */
    columns: boolean;
};

/** One of the site's figures, from the maintained counts. */
export type SiteFigure = {
    key: string;
    label: string;
    /** Its status dot: the colour token's name, such as `ok` or `warn`. */
    dot: string;
    value: number;
    /** Its screen, or null when the person may not open it. */
    url: string | null;
};

/** One step of Getting started, ticked off from the site's real state. */
export type GettingStartedStep = {
    key: string;
    label: string;
    done: boolean;
    url: string;
};

/** The props of the Home screen. */
export type DashboardPage = {
    panels: DashboardPanelData[];
    catalogue: DashboardCatalogueEntry[];
    layout: DashboardLayout;
    figures: SiteFigure[];
    /** The Readers panel's 28 days, once its button has asked for them. */
    month?: ReaderFigures;
    /** The type Home writes and links to; posts today. */
    mainType: { singular: string; segment: string; canCreate: boolean };
    /** Post and Page create actions for the header (+ Post, + Page). */
    create: { singular: string; segment: string }[];
    /** For someone who may manage the site, until it is done or hidden. */
    gettingStarted: { steps: GettingStartedStep[] } | null;
    canQuickDraft: boolean;
    canUpload: boolean;
    /** While search engines are asked to stay away, for whoever may change Search and social (I-873). */
    searchEngines: {
        message: string;
        detail: string;
        actionLabel: string;
        actionUrl: string;
    } | null;
    /** A release waiting, for someone who may update (issue 1002); a security one can't be hidden. */
    updateNotice: {
        version: string;
        security: boolean;
        summary: string;
        url: string;
    } | null;
};
