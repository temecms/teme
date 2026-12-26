/** What a plugin or theme request asks the installer to do. */
export type ExtensionAction =
    | 'install'
    | 'update'
    | 'remove'
    | 'rollback'
    | 'rebuild';

/** Whether a request is for a plugin or a theme. */
export type ExtensionKind = 'plugin' | 'theme';

/** Where a request stands. */
export type ExtensionStatus =
    | 'requested'
    | 'running'
    | 'waiting'
    | 'done'
    | 'failed'
    | 'cancelled';

/** One of the installer's steps, as it recorded it. */
export type ExtensionStep = {
    step: string;
    state: string;
    startedAt: string | null;
    finishedAt: string | null;
    detail: string | null;
};

/** The commands that carry a request out on the server when no installer runs. */
export type ExtensionCommands = {
    docker: string | null;
    server: string | null;
    build: string | null;
};

/** One request, as the rows and cards read it. */
export type ExtensionRequestLine = {
    id: string;
    action: ExtensionAction;
    kind: ExtensionKind;
    package: string | null;
    constraint: string | null;
    sourceKind: string | null;
    status: ExtensionStatus;
    step: string | null;
    error: string | null;
    requestedBy: string | null;
    requestedAt: string;
    finishedAt: string | null;
};

/** One request as its sheet draws it. */
export type ExtensionRequestDetail = ExtensionRequestLine & {
    /** What the directory calls its package, else the package's name; null for an undo or a rebuild. */
    label: string | null;
    steps: ExtensionStep[];
    needs: Record<string, unknown>;
    agreed: Record<string, unknown>;
    report: Record<string, unknown>;
    startedAt: string | null;
    canCancel: boolean;
    canAgree: boolean;
    commands: ExtensionCommands | null;
};

/** A saved package source, never with its key. */
export type ExtensionSourceLine = {
    id: string;
    kind: string;
    label: string;
    url: string | null;
    username: string | null;
    hasKey: boolean;
    createdAt: string;
};

/** The change that made what runs now, which can be undone. */
export type ExtensionLastChange = {
    kind: ExtensionKind;
    action: ExtensionAction;
    package: string;
    label: string;
    /** The version that runs now; null when the change took it out. */
    version: string | null;
    /** The version that ran before it; null when there was none. */
    before: string | null;
    at: string;
};

/** A failed request that no installed plugin or theme shows on its own row or card. */
export type ExtensionFailure = {
    id: string;
    action: ExtensionAction;
    kind: ExtensionKind;
    /** Null for a failed undo. */
    label: string | null;
    error: string | null;
    canTryAgain: boolean;
};

/** What the Plugins and Themes screens know of installing from the admin (I-211). */
export type ExtensionsData = {
    requests: ExtensionRequestLine[];
    open: ExtensionRequestDetail | null;
    installerSeenAt: string | null;
    installerPresent: boolean;
    folder: boolean;
    held: { release: string; reason: string | null } | null;
    sources: ExtensionSourceLine[];
    sourceKinds: string[];
    packagist: boolean;
    /** Whether Teme's plugin and theme directory is offered: on, and holding its key. */
    directory: boolean;
    lastChange: ExtensionLastChange | null;
    failures: ExtensionFailure[];
    uploadMax: number;
    /** When the installer last looked for newer versions, why it couldn't, and whether it was asked to look since. */
    checked: { at: string | null; error: string | null; asked: boolean };
    /** The newer version of each installed package, by its name. */
    updates: Record<string, ExtensionUpdate>;
    /** What is being changed now, or waits its turn, by the package's name. */
    active: Record<string, ExtensionActive>;
    /** The version each package was last updated from, while the new one runs. */
    earlier: Record<string, { version: string; to: string; at: string }>;
};

/** A newer version of an installed package. */
export type ExtensionUpdate = {
    latest: string;
    releasedAt: string | null;
    /** What changed, from its changelog (Markdown); null when nobody says. */
    notes: string | null;
    /** Why it doesn't fit this Teme, in Composer's words; null when it does. */
    blocked: string | null;
};

/** A change to a package that hasn't ended. */
export type ExtensionActive = {
    /** The request's; null while it waits its turn. */
    id: string | null;
    action: ExtensionAction;
    status: ExtensionStatus | 'queued';
    step: string | null;
};

/** Where a plugin or theme comes from: the site's build, or installed here. */
export type ExtensionOrigin = 'image' | 'extensions';

/** What the Add sheet's Upload tab read from an uploaded archive. */
export type ExtensionUpload = {
    id: string;
    package: string;
    version: string;
    /** What its own manifest says; the package's name when it has no label. */
    label: string;
    summary: string;
    author: string;
    permissions: string[];
};
