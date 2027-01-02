import type { ListPages } from '@/types/list-pages';

/** A tool the hub lists: one the person may open (I-467). */
export type ToolPage = {
    key: string;
    label: string;
    icon: string;
    description: string;
    href: string;
};

/** What a person can do about a tool from its row: go somewhere, or start it there. */
export type ToolAction = {
    label: string;
    href: string | null;
    does?: 'backup' | 'clear-cache' | 'copy' | null;
};

/** How a tool is doing (issue 1379). */
export type ToolState = {
    words: string;
    pill: string | null;
    tone: 'ok' | 'info' | 'warn' | 'danger';
    /** It belongs first, under Needs you. */
    needs: boolean;
    action: ToolAction | null;
};

/** Something the site's checks found that no tool speaks for. */
export type ToolCheck = {
    key: string;
    label: string;
    words: string;
    tone: 'info' | 'warn' | 'danger';
    plugin: string | null;
    action: ToolAction | null;
};

export type ToolsIndexPage = {
    tools: ToolPage[];
    /** By the tool's key; one with nothing to say has none. */
    states: Record<string, ToolState>;
    checks: ToolCheck[];
};

export type PageCachePage = {
    on: boolean;
    /** How many pages are saved now; null when the store can't be read. */
    stored: {
        all: number;
        items: number;
        searches: number;
        notFound: number;
    } | null;
    /** How far a warming that runs now has got. */
    warming: { done: number; total: number } | null;
    /** The most pages one warming draws. */
    warms: number;
    keptIn: string;
    lives: { any: string; search: string; notFound: string };
    cdn: string | null;
    cleared: { at: string; by: string } | null;
    siteTimezone: string;
};

/** Where a redirect sends readers, as the list shows it (I-694, I-860). */
export type RedirectTo = {
    kind: 'address' | 'outside' | 'content' | 'media' | null;
    address: string | null;
    title: string | null;
    contentId: string | null;
    mediaId: string | null;
};

/** One redirect as the list shows it, with what it does now (I-857, I-858). */
export type RedirectRow = {
    id: string;
    from: string;
    pattern: boolean;
    status: number;
    statusLabel: string;
    to: RedirectTo;
    note: string;
    origin: 'manual' | 'import' | 'plugin';
    addedBy: string | null;
    hits: number;
    lastHitAt: string | null;
    on: boolean;
    state: string;
    stateLabel: string;
};

export type RedirectCounts = { redirects: number; notFound: number };

/** What an import left out, line by line, shown once. */
export type ImportReport = {
    added: number;
    refused: { line: number; reason: string }[];
};

/** An imported site's old attachment pages, which one rule answers (issue 1860). */
export type AttachmentPagesRow = {
    source: string;
    host: string;
    count: number;
    /** `file`, to the file itself; else to the post or page it was uploaded for. */
    to: string;
    on: boolean;
};

export type RedirectsPage = {
    rows: RedirectRow[];
    attachmentPages: AttachmentPagesRow[];
    paging: ListPages;
    search: string;
    /** The filters in force, each null when none is chosen. */
    filters: {
        on: 'on' | 'off' | null;
        status: number | null;
        origin: 'manual' | 'import' | 'plugin' | null;
    };
    /** The statuses a redirect can answer with, for the filter. */
    statuses: { value: number; label: string }[];
    counts: RedirectCounts;
    siteTimezone: string;
    canManageAddresses: boolean;
    prefill: { from: string } | null;
    imported: ImportReport | null;
};

/** One address of the 404 log, and the redirect that answers it now, if any (I-871). */
export type NotFoundRow = {
    path: string;
    address: string;
    count: number;
    firstSeenAt: string;
    lastSeenAt: string;
    referrerHost: string | null;
    redirectId: string | null;
};

export type NotFoundPage = {
    rows: NotFoundRow[];
    paging: ListPages;
    keep: number;
    counts: RedirectCounts;
    siteTimezone: string;
    /** Settings › Search and social's 404 log section for whoever holds settings.seo.manage, else null. */
    settingsUrl: string | null;
};

/** One line under a run: a proposal it made, where it stands, or a proposal it was refused. */
export type AiRunLine = {
    state:
        | 'waiting'
        | 'used'
        | 'discarded'
        | 'stale'
        | 'denied'
        | 'expired'
        | 'refused';
    title: string | null;
};

/** One call a run made, as figures: never its arguments or its answer. */
export type AiRunCall = {
    position: number;
    tool: string;
    kind: 'reads' | 'proposes';
    round: number;
    itemId: string | null;
    itemTitle: string | null;
    count: number | null;
    outcome: 'answered' | 'refused' | 'proposed';
    refusal: 'not-allowed' | 'not-found' | 'limit' | 'invalid' | null;
    proposal: {
        id: string;
        kind: 'draft' | 'change';
        state: Exclude<AiRunLine['state'], 'refused'>;
        title: string;
        contentId: string | null;
        madeTitle: string | null;
        revisionId: string | null;
    } | null;
};

/** What a run with tools did, for the list's row and the drawer. */
export type AiRunSummary = {
    rounds: number;
    /** The most rounds a run may take now. */
    max: number;
    stop: 'finished' | 'limit' | 'time' | 'budget' | null;
    tools: number;
    items: { id: string; title: string | null }[];
    moreItems: number;
    looked: number;
    lines: AiRunLine[];
    /** In the drawer only: every call in order, and where the person sees the proposals. */
    calls?: AiRunCall[];
    where?: string | null;
};

/** One AI request as Tools › AI activity draws it (I-1307). */
export type AiActivityRow = {
    id: string;
    at: string;
    person: { id: number | null; name: string | null };
    task: { key: string; label: string };
    variant: { key: string; label: string } | null;
    /** The plugin that asked, by code and name; null for Teme's own requests. */
    plugin: { code: string; label: string } | null;
    subject: {
        kind: 'content' | 'media' | 'none';
        id: string;
        title: string | null;
        kindLabel: string;
        state: 'present' | 'trashed' | 'gone' | 'none';
    };
    outcome: {
        key:
            | 'suggested'
            | 'applied'
            | 'discarded'
            | 'failed'
            | 'refused'
            | 'stale'
            | 'answered';
        label: string;
    };
    why: string | null;
    provider: string | null;
    model: string | null;
    prompt: { key: string; version: number };
    tokens: {
        input: number;
        output: number;
        cacheRead: number;
        cacheWrite: number;
    };
    costMicrounits: number | null;
    latencyMs: number;
    /** How many web searches the AI service ran for it; never what they looked for. */
    searches: number;
    /** A run with tools: its rounds, calls and proposals; null for any other request. */
    run: AiRunSummary | null;
    /** In the drawer's details only: the alt text from before and after a used alt-text suggestion (I-1312), or null. */
    altText?: { before: string | null; after: string } | null;
};

/** The figures above Tools › AI activity's list: one month's spend, and the budget for this month. */
export type AiMonthSummary = {
    month: string;
    label: string;
    current: boolean;
    costMicrounits: number;
    requests: number;
    unpricedRequests: number;
    budgetMicrounits: number | null;
    reached: boolean;
};

/** One row of Tools › AI activity's By plugin table: Teme's own requests (`teme`) or one plugin's, in a month. */
export type AiPluginMonth = {
    code: string;
    label: string;
    costMicrounits: number;
    requests: number;
    unpricedRequests: number;
    /** This month only: the limit, what it counts (for Teme, the site's whole spend) and whether it is reached; null for none. */
    budget: {
        limitMicrounits: number;
        countedMicrounits: number;
        reached: boolean;
    } | null;
};

export type AiActivityPage = {
    rows: AiActivityRow[];
    paging: ListPages;
    filters: {
        person: number | null;
        task: string | null;
        month: string | null;
        plugin: string | null;
        /** Only runs with tools. */
        runs: boolean;
    };
    people: { value: number; label: string }[];
    tasks: { value: string; label: string }[];
    months: { value: string; label: string }[];
    /** The filter's choices after "Teme and plugins": `teme` (Teme only), then each plugin with requests. */
    plugins: { value: string; label: string }[];
    summary: AiMonthSummary;
    /** The By plugin table: Teme, then each plugin that asked; empty when no plugin asked that month. */
    pluginMonths: AiPluginMonth[];
    details: AiActivityRow | null;
    missing: boolean;
    siteTimezone: string;
    aiOn: boolean;
    canChangeSettings: boolean;
};

export type UpdateRelease = {
    version: string;
    prerelease: boolean;
    security: boolean;
    maintenance: boolean;
    publishedAt: string;
    url: string | null;
};

/** What a release says of itself (issue 1918): one to three highlights, then the smaller changes. */
export type ReleaseWords = {
    highlights: {
        title: string;
        words: string;
        /** The screen it is on, as the menu names it. */
        where: string;
        /** That screen's address, once this site runs the release. */
        show: string | null;
        picture: {
            src: string;
            alt: string;
            width: number;
            height: number;
        } | null;
    }[];
    small: string[];
};

/** A release as What's new draws it: its own words, else the changelog's, else, for the older of many, neither. */
export type ReleaseWithWords = UpdateRelease & {
    said: ReleaseWords | null;
    changes: {
        intro: string | null;
        groups: {
            heading: string;
            items: { title: string; words: string }[];
        }[];
    } | null;
};

/** Tools › Updates (I-3329). */
export type UpdatesPage = {
    hostKeepsRestorePoint: boolean;
    /** Whether Teme takes a backup before an update changes the database; false when backups aren't set up. */
    backsUpFirst: boolean;
    running: {
        version: string;
        tagged: boolean;
        revision: string | null;
        channel: 'stable' | 'prerelease';
        channelSet: boolean;
    };
    newer: ReleaseWithWords[];
    /** The release this site runs, with what it brought; null while a newer one waits. */
    current: ReleaseWithWords | null;
    /** The host the updater runs on, by its driver's name. */
    platform: string | null;
    newest: UpdateRelease | null;
    check: {
        enabled: boolean;
        checkedAt: string | null;
        succeededAt: string | null;
        error: string | null;
        tokenSet: boolean;
        /** Someone pressed Check now, and the scheduler hasn't looked yet. */
        asked: boolean;
    };
    deploys: {
        version: string;
        outcome: string;
        startedAt: string;
        finishedAt: string;
        migrations: number;
        backupRun: string | null;
        sentence: string;
    }[];
    update: TemeUpdate | null;
    rollback: { version: string; refusal: string | null } | null;
    updaterSeenAt: string | null;
    canUpdate: string | null;
    /**
     * Why the updater can't run here (issue 1002), or, when not `certain`,
     * what the host said to its last check, and when an update last went
     * through; null when nothing is known against it, or an update showed
     * the check wrong (issue 1919).
     */
    cannotRun: {
        words: string;
        certain: boolean;
        checkedAt: string | null;
        updatedAt: string | null;
    } | null;
    siteTimezone: string;
    /** The long-running work an update would meet now, by kind (issue 796). */
    runningWork: { kind: string; count: number }[];
    /** How many minutes the last update took on this site; null before the first (issue 2006). */
    lastTookMinutes: number | null;
    /** What an update would wait for from beginning to end, running now (issue 2118). */
    waitsFor: 'backup' | 'export' | null;
};

/** One step of an update, with the five keys the updater's record shares with the page. */
export type TemeUpdateStep = {
    step: string;
    state: string;
    startedAt: string | null;
    finishedAt: string | null;
    detail: string | null;
};

/** The update request Tools › Updates shows: open, or ended within seven days. */
export type TemeUpdate = {
    id: string;
    kind: 'update' | 'rollback';
    from: string;
    to: string;
    status:
        | 'requested'
        | 'running'
        | 'done'
        | 'switched_back'
        | 'failed'
        | 'cancelled';
    step: string | null;
    steps: TemeUpdateStep[];
    error: string | null;
    /** Whether a person stopped it at the host before anything moved. */
    stopped: boolean;
    backupRun: string | null;
    requestedBy: string | null;
    requestedAt: string;
    startedAt: string | null;
    finishedAt: string | null;
    canCancel: boolean;
};
