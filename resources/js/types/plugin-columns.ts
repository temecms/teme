export type PluginColumn = {
    key: string;
    label: string;
    plugin: string;
    kind: 'text' | 'number' | 'badge' | 'group';
    width: number;
};

export type PluginCellValue =
    | { kind: 'text'; value: string }
    | { kind: 'number'; value: number }
    | {
          kind: 'badge';
          value: string;
          tone: 'ok' | 'neutral' | 'info' | 'warn' | 'danger';
      }
    | {
          kind: 'link';
          value: string;
          href: string | null;
          host: string | null;
      }
    /** A moment, in seconds, in an area table. */
    | { kind: 'time'; value: number }
    /** Text a machine reads, in an area table. */
    | { kind: 'code'; value: string }
    /** Whether an area table's row is on: 1 or 0. */
    | { kind: 'switch'; value: number }
    | { kind: 'group'; value?: undefined; parts: PluginCellPart[] };

type Tone = 'ok' | 'neutral' | 'info' | 'warn' | 'danger';

/** One count or icon of a grouped cell, and where it leads. */
export type PluginCellPart = {
    count: number | null;
    icon: string;
    label: string;
    tone: Tone;
    href: string | null;
};
