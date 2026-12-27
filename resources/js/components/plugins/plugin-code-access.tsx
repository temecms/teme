import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import PluginWebsitesController from '@/actions/App/Http/Admin/Settings/PluginWebsitesController';
import SiteCodeController from '@/actions/App/Http/Admin/Settings/SiteCodeController';
import {
    useWebsiteDecision,
    websiteKind,
} from '@/components/fields/ad-websites';
import type { PluginWebsiteRow } from '@/components/fields/ad-websites';
import { Button } from '@/components/ui/button';
import { ScrollArea } from '@/components/ui/scroll-area';
import { StatusPill } from '@/components/ui/status-pill';
import { __ } from '@/lib/i18n';
import { formatInZone } from '@/lib/zoned-time';

/** One inline script a plugin asked to keep, and what was decided about it. */
export type PluginScriptRow = {
    id: string;
    plugin: string;
    pluginName: string;
    /** The field it was written in, such as "Sponsor banner: Code". */
    name: string;
    script: string;
    state: 'waiting' | 'approved' | 'refused';
    requestedBy: string;
    requestedAt: string;
    decidedBy: string | null;
    decidedAt: string | null;
};

/** Every plugin's scripts and websites, for a person who may change site code. */
export type PluginCodeLists = {
    scripts: PluginScriptRow[];
    websites: PluginWebsiteRow[];
    /** The host has switched site code off: shown, and not to be changed. */
    locked: boolean;
};

const WAITING_FIRST = { waiting: 0, approved: 1, allowed: 1, refused: 2 };

/** One script or website: what it is, who decided and when, and its buttons. */
function Line({
    test,
    waits,
    refused,
    said,
    children,
    buttons,
}: {
    test: string;
    waits: boolean;
    refused: boolean;
    said: string;
    children: ReactNode;
    buttons: ReactNode;
}) {
    return (
        <li
            className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 py-3"
            data-test={test}
        >
            <div className="grid min-w-0 flex-1 basis-56 gap-1">
                {children}
                <p className="text-caption text-ink-3 flex flex-wrap items-center gap-2">
                    {waits && (
                        <StatusPill tone="warn">{__('Waiting')}</StatusPill>
                    )}
                    {refused && (
                        <StatusPill tone="danger">{__('Refused')}</StatusPill>
                    )}
                    <span className="min-w-0">{said}</span>
                </p>
            </div>
            <div className="flex flex-wrap gap-2">{buttons}</div>
        </li>
    );
}

/**
 * The scripts one plugin may run on the site's pages and the websites it may
 * load from (issue 1879), in its "What it may do": who allowed each and when,
 * and the way to take it back; those that wait, first. Nothing at all for a
 * plugin with none.
 */
export function PluginCodeAccess({
    code,
    lists,
}: {
    code: string;
    lists: PluginCodeLists;
}) {
    const { siteTimezone } = usePage().props;
    const decision = useWebsiteDecision();
    const when = (at: string) => formatInZone(at, siteTimezone);
    const order = <Row extends { plugin: string; state: string }>(
        rows: Row[],
    ): Row[] =>
        rows
            .filter((row) => row.plugin === code)
            .sort(
                (a, b) =>
                    WAITING_FIRST[a.state as keyof typeof WAITING_FIRST] -
                    WAITING_FIRST[b.state as keyof typeof WAITING_FIRST],
            );
    const scripts = order(lists.scripts);
    const websites = order(lists.websites);
    const said = (row: {
        state: string;
        requestedBy: string | null;
        requestedAt: string;
        decidedBy: string | null;
        decidedAt: string | null;
    }) => {
        const who = row.decidedBy ?? __('a removed account');
        const at = when(row.decidedAt ?? row.requestedAt);

        return row.state === 'waiting'
            ? row.requestedBy === null
                ? __('Asked for :when.', { when: at })
                : __('Asked for by :who, :when.', {
                      who: row.requestedBy,
                      when: at,
                  })
            : row.state === 'refused'
              ? __('Refused by :who, :when.', { who, when: at })
              : __('Allowed by :who, :when.', { who, when: at });
    };
    const button = (
        words: string,
        what: string,
        test: string,
        url: string,
        data?: Record<string, string>,
    ) => (
        <Button
            type="button"
            variant="neutral"
            size="sm"
            disabled={decision.busy}
            data-test={test}
            onClick={() => decision.decide(url, data)}
        >
            {words}
            <span className="sr-only"> {what}</span>
        </Button>
    );

    return (
        <>
            {scripts.length > 0 && (
                <section
                    aria-labelledby="details-scripts"
                    data-test="details-scripts"
                >
                    <h3
                        id="details-scripts"
                        className="text-small font-semibold"
                    >
                        {__('Scripts it may run')}
                    </h3>
                    <ul className="divide-line divide-y">
                        {scripts.map((row) => {
                            const to = { script: row.id };

                            return (
                                <Line
                                    key={row.id}
                                    test="plugin-script"
                                    waits={row.state === 'waiting'}
                                    refused={row.state === 'refused'}
                                    said={`${row.name}. ${said(row)}`}
                                    buttons={
                                        !lists.locked && (
                                            <>
                                                {row.state !== 'approved' &&
                                                    button(
                                                        __('Approve'),
                                                        row.name,
                                                        'plugin-script-approve',
                                                        SiteCodeController.approveScript.url(
                                                            to,
                                                        ),
                                                    )}
                                                {row.state === 'waiting' &&
                                                    button(
                                                        __('Refuse'),
                                                        row.name,
                                                        'plugin-script-refuse',
                                                        SiteCodeController.refuseScript.url(
                                                            to,
                                                        ),
                                                    )}
                                                {row.state !== 'waiting' &&
                                                    button(
                                                        row.state === 'approved'
                                                            ? __('Take back')
                                                            : __('Forget'),
                                                        row.name,
                                                        'plugin-script-revoke',
                                                        SiteCodeController.revokeScript.url(
                                                            to,
                                                        ),
                                                    )}
                                            </>
                                        )
                                    }
                                >
                                    <ScrollArea
                                        className="max-h-32"
                                        label={__('The script in :field', {
                                            field: row.name,
                                        })}
                                    >
                                        <pre className="text-caption text-ink font-mono wrap-anywhere whitespace-pre-wrap">
                                            {row.script.trim()}
                                        </pre>
                                    </ScrollArea>
                                </Line>
                            );
                        })}
                    </ul>
                </section>
            )}
            {websites.length > 0 && (
                <section
                    aria-labelledby="details-websites"
                    data-test="details-websites"
                >
                    <h3
                        id="details-websites"
                        className="text-small font-semibold"
                    >
                        {__('Websites it may load from')}
                    </h3>
                    <ul className="divide-line divide-y">
                        {websites.map((row) => (
                            <Line
                                key={row.id}
                                test="plugin-website"
                                waits={row.state === 'waiting'}
                                refused={row.state === 'refused'}
                                said={[
                                    `${websiteKind(row.kind)}.`,
                                    row.source === 'kept' &&
                                    row.state === 'allowed'
                                        ? __('Kept on the update.')
                                        : said(row),
                                    row.note,
                                ]
                                    .filter(Boolean)
                                    .join(' ')}
                                buttons={
                                    !lists.locked && (
                                        <>
                                            {row.state !== 'allowed' &&
                                                button(
                                                    __('Allow'),
                                                    row.host,
                                                    'plugin-website-allow',
                                                    PluginWebsitesController.allow.url(),
                                                    {
                                                        plugin: row.plugin,
                                                        kind: row.kind,
                                                        host: row.host,
                                                    },
                                                )}
                                            {row.state === 'waiting' &&
                                                button(
                                                    __('Refuse'),
                                                    row.host,
                                                    'plugin-website-refuse',
                                                    PluginWebsitesController.refuse.url(
                                                        { website: row.id },
                                                    ),
                                                )}
                                            {row.state === 'allowed' &&
                                                button(
                                                    __('Remove'),
                                                    row.host,
                                                    'plugin-website-remove',
                                                    PluginWebsitesController.remove.url(
                                                        { website: row.id },
                                                    ),
                                                )}
                                        </>
                                    )
                                }
                            >
                                <code className="text-small text-ink font-mono break-all">
                                    {row.host}
                                </code>
                            </Line>
                        ))}
                    </ul>
                </section>
            )}
            {decision.password}
        </>
    );
}
