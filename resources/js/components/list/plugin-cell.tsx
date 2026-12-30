import { ExternalLink } from 'lucide-react';
import { LongText } from '@/components/list/long-text';
import { PluginCellGroup } from '@/components/list/plugin-cell-group';
import { StatusPill } from '@/components/ui/status-pill';
import { formatAgo, formatDateTime } from '@/lib/dates';
import { __ } from '@/lib/i18n';
import type { PluginCellValue } from '@/types/plugin-columns';

/**
 * One cell of a plugin list column: plain text, a tabular number, a Status
 * pill, several counts and icons, or an empty dash; in an area's table, an
 * outside link, how long ago something was, or code too. Never
 * interprets markup.
 */
export function PluginCell({
    value,
    emptyLabel,
    inLink = false,
}: {
    value: PluginCellValue | undefined;
    /** Whether it is drawn inside a link, which has the focus and the tap already. */
    inLink?: boolean;
    /** Empty link cell; core default is None when the column declared none. */
    emptyLabel?: string;
}) {
    if (value === undefined) {
        return (
            <>
                <span aria-hidden="true">—</span>
                <span className="sr-only">{__('No value')}</span>
            </>
        );
    }

    if (value.kind === 'number') {
        return (
            <span className="block truncate">
                {new Intl.NumberFormat().format(value.value)}
            </span>
        );
    }

    if (value.kind === 'badge') {
        return <StatusPill tone={value.tone}>{value.value}</StatusPill>;
    }

    if (value.kind === 'link') {
        if (value.href === null || value.host === null) {
            return (
                <span className="text-ink-3 text-small">
                    {emptyLabel ?? __('None')}
                </span>
            );
        }

        return (
            <span className="grid grid-cols-1 gap-0.5">
                <a
                    href={value.href}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="text-accent-ink inline-flex items-center gap-1 font-medium underline-offset-2 hover:underline"
                >
                    <LongText plain>{value.value}</LongText>
                    <ExternalLink
                        aria-hidden="true"
                        className="size-3.5 shrink-0"
                    />
                    <span className="sr-only">
                        {__('(opens :host in a new tab and leaves this site)', {
                            host: value.host,
                        })}
                    </span>
                </a>
                <span
                    className="text-ink-3 text-small truncate"
                    aria-hidden="true"
                >
                    {value.host}
                </span>
            </span>
        );
    }

    // Where the row can't be switched, such as a table on Home, it reads as a word.
    if (value.kind === 'switch') {
        return <span>{value.value === 1 ? __('On') : __('Off')}</span>;
    }

    if (value.kind === 'time') {
        const at = value.value * 1000;

        return (
            <time
                dateTime={new Date(at).toISOString()}
                title={formatDateTime(at)}
                className="whitespace-nowrap"
            >
                {formatAgo(at)}
                <span className="sr-only">{`, ${formatDateTime(at)}`}</span>
            </time>
        );
    }

    if (value.kind === 'code') {
        return (
            <code className="bg-surface-2 text-small inline-block max-w-full rounded-sm px-2 align-middle font-mono">
                <LongText plain={inLink}>{value.value}</LongText>
            </code>
        );
    }

    if (value.kind === 'group') {
        return <PluginCellGroup parts={value.parts} />;
    }

    return <LongText plain={inLink}>{value.value}</LongText>;
}
