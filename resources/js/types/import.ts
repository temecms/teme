import type { ImportedBlockRow } from '@/types/plugins';
import type { JobRow } from '@/types/jobs';

/** A site Teme imports from, as Tools › Import lists it. */
export type ImportSiteRow = {
    id: string;
    address: string;
    host: string;
    state: 'none' | 'running' | 'stopped' | 'finished';
    stateLabel: string;
    /** The Teme Companion version the site last reported. */
    pluginVersion: string;
    forgotten: boolean;
    /** ISO 8601, in UTC; null before its first import. */
    lastImportAt: string | null;
    href: string;
    /** Live companion site, or one brought from an export file. */
    kind: 'companion' | 'file';
    /** ISO 8601, in UTC; set when kind is file. */
    uploadedAt: string | null;
};

export type ImportIndexPage = {
    sites: ImportSiteRow[];
    companion: { version: string; releases: string | null };
    siteTimezone: string;
    /** Largest export upload, in megabytes. */
    maxFileMb: number;
    /** The import readers a plugin offers, which can read an uploaded file instead of WordPress's export. */
    readers: ImportReaderChoice[];
    /** The label of the reader behind each site an import reader's file made, by site ID. */
    sourceReaders: Record<string, string>;
};

/** An import reader a plugin offers, as the upload chooses it. */
export type ImportReaderChoice = {
    key: string;
    label: string;
    fileTypes: string[];
};

/** The export file a site reads from now. */
export type ImportSiteFile = {
    id: string;
    name: string;
    sizeBytes: number;
    /** ISO 8601, in UTC: when WordPress made the file; null when it doesn't say. */
    madeAt: string | null;
    /** ISO 8601, in UTC. */
    uploadedAt: string;
    /** ISO 8601, in UTC: when Teme deletes it, 30 days after the last import from it; null before one. */
    deletesOn: string | null;
};

export type ImportSite = {
    id: string;
    address: string;
    host: string;
    userName: string | null;
    pluginVersion: string | null;
    /** ISO 8601, in UTC; null for a site never connected live. */
    connectedAt: string | null;
    forgotten: boolean;
    /** Whether the site has been connected live through Teme Companion. */
    connected: boolean;
    /** The export file the site reads from now; null when it reads from its companion. */
    file: ImportSiteFile | null;
    /** Other old hosts kept on the source, bare. */
    otherHosts: string[];
    /** Subdomain hosts suggested from the companion’s analysis. */
    suggestedHosts: { host: string; links: number }[];
};

export type ImportStep = 'connect' | 'plan' | 'import' | 'report';

export type ImportCounts = {
    created: number;
    updated: number;
    skipped: number;
    failed: number;
    warnings: number;
};

export type ImportRunView = {
    id: string;
    kind: 'full' | 'catch-up' | 'media';
    kindLabel: string;
    state: 'running' | 'stopped' | 'finished';
    stateLabel: string;
    startedAt: string;
    endedAt: string | null;
    stopMessage: string | null;
    counts: ImportCounts;
    steps: { key: string; label: string; state: 'done' | 'now' | 'next' }[];
    /** The export file the import read; null for an import from the companion. */
    file: {
        id: string;
        name: string;
        sizeBytes: number;
        uploadedAt: string;
        deletesOn: string | null;
        deleted: boolean;
    } | null;
    /** The picture pass of an import that brought the articles first; null for any other. */
    picturePass: {
        id: string | null;
        state: 'running' | 'stopped' | 'finished' | null;
        stateLabel: string | null;
        href: string | null;
        files: number;
        /** Media files the source reported, or null when its count is no longer known. */
        total: number | null;
        waiting: number;
        again: boolean;
    } | null;
};

/** One kind on What comes across, with its count from the plan. */
export type ImportKindRow = {
    key: string;
    label: string;
    count: number | null;
};

/** A category of the old site, to bring only some posts (issue 1325). */
export type ImportCategory = {
    slug: string;
    name: string;
    /** How many categories are above it. */
    depth: number;
    /** The posts in it, not counting those under it. */
    count: number;
};

export type ImportLeftover = { key: string; title: string; line: string };

export type SiteAnalysisView = {
    reported: boolean;
    reportedAt: string | null;
    /** A null count: the site report doesn't count that kind. */
    comes: ImportKindRow[];
    stays: {
        key: string;
        wordpressKey: string | null;
        label: string;
        count: number;
        why: string;
    }[];
    warning: { custom: number; total: number } | null;
    seo: string | null;
    /** Posts and pages in statuses Teme lacks, which come across as drafts; null when none. */
    otherStatuses: {
        count: number;
        names: string[];
        more: boolean;
        /** Whether the site's companion can send them (0.4.0 or later); else they stay on the old site. */
        comes: boolean;
    } | null;
    /** Plugins' data that stays on the old site: a title and its grey line. */
    leftovers: ImportLeftover[];
};

export type ChoicesForm = {
    roles: { key: string; value: string }[];
    roleOptions: { value: string; label: string }[];
    owner: string;
    people: { value: string; label: string }[];
    outsideHosts: { host: string; count: number }[];
    pause: number;
    /** download, later, or links when media is left behind. */
    media: string;
    /** file, post or none: where an old attachment page leads. */
    attachmentPages: string;
    pauses: { value: number; label: string }[];
    kinds: ImportKindRow[];
    left: string[];
    drafts: boolean;
};

/** The choices of a site read from its export file, with their defaults. */
export type FileChoicesForm = {
    owner: string;
    people: { value: string; label: string }[];
    pause: number;
    authors: {
        login: string;
        name: string;
        email: string;
        items: number;
        /** The person here with the same email or login, by ID. */
        matched: string | null;
        /** match:{id}, to:{id} or new:{role}. */
        value: string;
    }[];
    fileRoles: string[];
    types: {
        key: string;
        label: string;
        count: number;
        /** The Teme type that brings them; null when this site has none. */
        type: string | null;
        typeLabel: string | null;
        value: string;
    }[];
    media: string;
    /** file, post or none: where an old attachment page leads. */
    attachmentPages: string;
    categoryBase: string;
    tagBase: string;
    /** A real category's and tag's slug from the file, for the examples; empty when it has none. */
    categoryExample: string;
    tagExample: string;
    /** The file holds Polylang's languages, which don't come across. */
    polylang: boolean;
    /** What a reader's file holds that Teme doesn't bring; empty for WordPress's file. */
    notes: {
        kind: string;
        group: string;
        count: number;
        examples: string[];
        sentence: string;
    }[];
    drafts: boolean;
    comments: boolean;
    postCount: number;
    pageCount: number;
    mediaCount: number;
    kinds: ImportKindRow[];
    left: string[];
};

/** The choices kept across the password's confirmation. */
export type RememberedChoices = {
    roles: Record<string, string>;
    owner: string;
    outside_images: string[];
    media?: string;
    attachment_pages?: string;
    pause: number;
    left?: string[];
    drafts?: boolean;
    /** The only categories whose posts come; absent for every one. */
    categories?: string[];
};

export type ImportPlan = {
    analysis: SiteAnalysisView | null;
    /** The old site's categories, each after the one above it; empty when it has fewer than two. */
    categoryList: ImportCategory[];
    /** The categories the last import was limited to; null when it brought every one. */
    chosenCategories: string[] | null;
    problem: string | null;
    form: ChoicesForm | null;
    /** An export file's choices, in place of form. */
    fileForm: FileChoicesForm | null;
    /** For a site read from its file: whether the old site answers, so its media can be downloaded. */
    oldSiteAnswers: boolean | null;
    /** Whether a ready uploads copy is attached, so the media can come from it. */
    copyReady: boolean;
    remembered: RememberedChoices | null;
    /** A start the password's confirmation interrupted: sent again once, at once. */
    resumeStart: boolean;
    rememberedHosts: string[] | null;
    suggestedHosts: { host: string; links: number }[];
};

/** One of a site's imports, as the list under its report draws it. */
export type ImportRunRow = {
    id: string;
    kind: 'full' | 'catch-up' | 'media';
    kindLabel: string;
    state: 'running' | 'stopped' | 'finished';
    stateLabel: string;
    startedAt: string;
    endedAt: string | null;
    counts: { created: number; failed: number };
    href: string;
};

export type RunReport = {
    /** The pictures the run brought, by where their files came from. */
    pictures: { copy: number; site: number };
    /** What the site's uploads copy left out; null when the site has no copy. */
    leftOut: LeftOut | null;
    /** Kinds left behind on Choose, with the counts kept at the start. */
    leftBehind: ImportKindRow[];
    /** Whether the import was limited to chosen categories, and more can be brought now. */
    moreCategories: boolean;
    /** Whether the plan can open again, to change what comes across. */
    plansAgain: boolean;
    /** Posts and pages that came across as drafts, by their status on WordPress. */
    drafts: { status: string; name: string; count: number }[];
    /** Plugins' data the plan said stays on the old site. */
    notImported: ImportLeftover[];
    types: {
        type: string;
        label: string;
        created: number;
        updated: number;
        skipped: number;
        failed: number;
        /** Objects of this kind with a warning; null for a plugin's records, which share one kind. */
        warnings: number | null;
    }[];
    messages: {
        code: string;
        level: 'error' | 'warning';
        levelLabel: string;
        words: string;
        count: number;
        /** Plain name for the report tab’s foldable groups (issue 699). */
        group: string;
        /** What the group means; null when the first message’s words stand in. */
        sentence: string | null;
    }[];
    more: boolean;
    /** Every error and warning of the run, not only the codes listed. */
    levels: { error: number; warning: number };
    problems: number;
    ready: boolean | null;
};

/** A carry-on or catch-up press the password interrupted: the page POSTs once. */
export type ImportResume = {
    action: 'carry-on' | 'catch-up';
    run: string | null;
};

/** One step of a run on the import timeline, with what its phase log says of it. */
export type TimelineStep = {
    key: string;
    label: string;
    state: 'done' | 'now' | 'next' | 'stopped';
    /** Seconds the step took, or has taken so far; null when it has not started or was not timed. */
    seconds: number | null;
    done: number | null;
    total: number | null;
    /** Seconds left, once enough is done to work it out. */
    secondsLeft: number | null;
    /** The step has a total but too little done to tell the time left. */
    estimating: boolean;
};

/** One run's block on the import timeline. */
export type TimelineBlock = {
    id: string;
    title: string;
    runLabel: string;
    state: 'running' | 'stopped' | 'finished';
    stateLabel: string;
    seconds: number;
    stopMessage: string | null;
    /** For a picture pass: the posts that still show pictures from the old site. */
    waiting: number | null;
    steps: TimelineStep[];
};

/** The import page's timeline: four figures, a block per run, and the whole import's table. */
export type ImportTimeline = {
    figures: {
        imported: number;
        warnings: number;
        failed: number;
        left: {
            state: 'none' | 'working-out' | 'time';
            seconds: number | null;
        };
    };
    blocks: TimelineBlock[];
    whole: {
        runs: {
            id: string;
            label: string;
            state: 'running' | 'stopped' | 'finished';
            stateLabel: string;
            counts: ImportCounts;
            href: string;
        }[];
        everything: string;
        attention: string;
    };
};

export type ImportShowPage = {
    /** Imported blocks a running plugin can take over, and how converting them goes. */
    importedBlocks?: ImportedBlockRow[];
    site: ImportSite;
    step: ImportStep;
    run: ImportRunView | null;
    job: JobRow | null;
    /** Deferred, and only at the plan step. */
    plan?: ImportPlan | null;
    /** Whether the run shown is the site's latest. */
    latest: boolean;
    runs: ImportRunRow[];
    report: RunReport | null;
    timeline: ImportTimeline | null;
    downloads: { everything: string; attention: string } | null;
    /** Carry on or catch-up after the password: POST once; null when none. */
    resume: ImportResume | null;
    /** Hosts kept across the password confirmation; null when none. */
    rememberedHosts: string[] | null;
    siteTimezone: string;
    /** Largest export upload, in megabytes. */
    maxFileMb: number;
    /** The site's uploads copy, or null when it has none. */
    uploadsCopy: ImportUploadCopy | null;
    /** Largest uploads copy the browser may send, in megabytes. */
    maxUploadsMb: number;
    /** The companion's newest version, and its download page. */
    companion: { version: string; releases: string | null };
};

/** Files an uploads copy leaves out, by the protected plugin folder each is in. */
export type LeftOut = {
    files: number;
    folders: Record<string, number>;
};

/** A site's uploads copy as its import screen shows it. */
export type ImportUploadCopy = {
    id: string;
    /** Whether Teme stored the file itself, so deleting the copy deletes it. */
    keptByTeme: boolean;
    /** The files in a protected plugin's folder, which a copy never brings; null when not counted. */
    leftOut: LeftOut | null;
    name: string;
    sizeBytes: number;
    kind: string;
};
