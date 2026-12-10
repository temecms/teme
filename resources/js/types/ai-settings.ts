import type {
    AiMonthSummary,
    CardMedia,
    FieldDefinition,
    SecretStatus,
} from '@/types';

/** A service's key: set here, set by the server, or not set (I-1308). Never the key. */
export type AiKeyState = 'set' | 'set-by-server' | 'not-set';

export type AiServiceBlock = {
    kind: 'service';
    key: string;
    label: string;
    state: AiKeyState;
    stateLabel: string;
    variable: string;
    keyField: string;
    fields: FieldDefinition[];
    /** What Teme uses the service for, when it is only some things (issue 948). */
    usedFor: string | null;
};

/** A model a task may use; prices in micro-dollars per million tokens, or null when unknown. */
export type AiModelOption = {
    value: string;
    label: string;
    provider: string;
    ready: boolean;
    input: number | null;
    output: number | null;
    note: string | null;
};

export type AiTaskRow = {
    key: string;
    label: string;
    note: string | null;
    modelField: string;
    fallbackField: string;
    on: boolean;
    status: string;
    options: AiModelOption[];
};

export type AiModelsBlock = {
    kind: 'models';
    key: string;
    label: string;
    tasks: AiTaskRow[];
    /** The one model every plugin's runs with tools use; only models that can use tools are offered. */
    runs: AiTaskRow;
};

/** One tool the assistant may call in a run: it reads the site, or only proposes (never changes). */
export type AiToolRow = {
    id: string;
    name: string;
    kind: 'reads' | 'proposes';
    description: string;
    /** The key of its switch in the group. */
    field: string;
};

/** Settings › AI's "Tools the assistant may use". */
export type AiToolsBlock = {
    kind: 'tools';
    key: string;
    label: string;
    tools: AiToolRow[];
    roundsField: string;
    fields: FieldDefinition[];
};

export type AiFieldsBlock = {
    kind: 'limits' | 'other';
    key: string;
    label: string;
    fields: FieldDefinition[];
};

/** One task a plugin declares, with what it sends (its own brief, a draft, or published text). */
export type AiPluginTaskRow = AiTaskRow & {
    sends: 'brief' | 'draft' | 'published';
    sendsWords: string;
};

/** A plugin granted ai: its switch, budget and limit settings, its month, and its tasks. */
export type AiPluginRow = {
    code: string;
    label: string;
    onField: string;
    budgetField: string;
    hourlyField: string;
    on: boolean;
    budgetMicrounits: number | null;
    hourly: number;
    requestsThisHour: number;
    month: {
        costMicrounits: number;
        requests: number;
        unpricedRequests: number;
    };
    tasks: AiPluginTaskRow[];
};

/** Settings › AI's plugins: each plugin's own panel, its controls drawn from these fields. */
export type AiPluginsBlock = {
    kind: 'plugins';
    key: string;
    label: string;
    fields: FieldDefinition[];
    plugins: AiPluginRow[];
};

export type AiSettingsBlock =
    | AiServiceBlock
    | AiModelsBlock
    | AiToolsBlock
    | AiFieldsBlock
    | AiPluginsBlock;

/** One embedding model the Meaning section offers, and what the first run would cost with it. */
export type AiMeaningModel = {
    value: string;
    label: string;
    dimensions: number;
    /** Micro-dollars, or null when the model has no price. */
    costMicrounits: number | null;
    tokens: number;
};

/** Settings › AI's Meaning section (issue 948). */
export type AiMeaningSection = {
    state: 'no-extension' | 'no-provider' | 'off' | 'running' | 'on';
    guideUrl: string;
    models: AiMeaningModel[];
    model: string | null;
    items: number;
    /** About how many tokens every article holds, for the estimate where no model is offered. */
    tokens: number;
    budgetMicrounits: number | null;
    progress: {
        done: number;
        wanted: number;
        secondsLeft: number | null;
        spendMicrounits: number;
        waiting: 'budget' | 'rate-limited' | null;
    } | null;
    paused: boolean;
    /** Why the run stopped on its own; null when it didn't. */
    stopped: 'unavailable' | 'failed' | null;
    ready: {
        items: number;
        model: string;
        monthSpendMicrounits: number;
    } | null;
    kept: number;
    /** About how many bytes removing what was learned frees. */
    freedBytes: number;
};

export type AiSettingsPage =
    | { enabled: false }
    | {
          enabled: true;
          description: string;
          anyTaskOn: boolean;
          sections: AiSettingsBlock[];
          month: AiMonthSummary;
          mostUsedTask: string | null;
          activityUrl: string | null;
          values: Record<string, unknown>;
          secrets: Record<string, SecretStatus>;
          media: Record<string, CardMedia | null>;
          version: number;
          meaning: AiMeaningSection;
      };
