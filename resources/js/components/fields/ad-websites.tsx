import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { ReactNode } from 'react';
import PluginWebsitesController from '@/actions/App/Http/Admin/Settings/PluginWebsitesController';
import { FreshPasswordDialog } from '@/components/patterns/fresh-password';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { SelectField } from '@/components/ui/select-field';
import { StatusPill } from '@/components/ui/status-pill';
import { __ } from '@/lib/i18n';

/** One outside website a plugin's markup may load from, and what was decided about it. */
export type PluginWebsiteRow = {
    id: string;
    plugin: string;
    pluginName: string;
    kind: 'script' | 'frame' | 'img' | 'connect';
    host: string;
    state: 'waiting' | 'allowed' | 'refused';
    /** How it came: typed by a person, suggested by the plugin, found in its markup, or kept on the update. */
    source: string;
    place: string | null;
    note: string | null;
    requestedBy: string | null;
    requestedAt: string;
    decidedBy: string | null;
    decidedAt: string | null;
};

/** What the box under an ad's code needs: the plugin, its websites, and whether this person may decide. */
export type AdWebsitesBox = {
    plugin: string;
    pluginName: string;
    rows: PluginWebsiteRow[];
    approver: boolean;
    /** By the code field's path, the addresses it loads from that can never be allowed (issue 883): plain http://, or a port. */
    unusable?: Record<string, string[]>;
};

/** Each kind of website, as a person reads it. */
export function websiteKind(kind: PluginWebsiteRow['kind']): string {
    switch (kind) {
        case 'script':
            return __('Scripts');
        case 'frame':
            return __('Frames');
        case 'img':
            return __('Images');
        default:
            return __('Connections');
    }
}

/**
 * Each kind of website site code or a Custom HTML card may name, its
 * field's label, and whether it shows before the rarer kinds are opened
 * (issues 872 and 883).
 */
export function websiteKinds(): {
    kind: string;
    label: string;
    first: boolean;
}[] {
    return [
        { kind: 'script', label: __('Scripts from'), first: true },
        { kind: 'connect', label: __('Connects to'), first: true },
        { kind: 'frame', label: __('Frames from'), first: true },
        { kind: 'img', label: __('Images from'), first: true },
        { kind: 'style', label: __('Styles from'), first: false },
        { kind: 'font', label: __('Fonts from'), first: false },
        { kind: 'media', label: __('Audio and video from'), first: false },
        { kind: 'form', label: __('Forms sent to'), first: false },
    ];
}

/**
 * Sends a decision on a website, asking for the password in place when its
 * window has closed (bootstrap/app.php answers 423), then sending the same
 * decision again.
 */
export function useWebsiteDecision(): {
    decide: (
        url: string,
        data?: Record<string, string>,
        done?: () => void,
    ) => void;
    busy: boolean;
    password: ReactNode;
} {
    const [busy, setBusy] = useState(false);
    const [asking, setAsking] = useState(false);
    const again = useRef<{
        url: string;
        data: Record<string, string>;
        done?: () => void;
    } | null>(null);

    const decide = (
        url: string,
        data: Record<string, string> = {},
        done?: () => void,
    ) => {
        setBusy(true);
        router.post(url, data, {
            preserveScroll: true,
            preserveState: true,
            headers: { 'X-Teme-Ask-In-Place': '1' },
            onSuccess: () => done?.(),
            onHttpException: (response) => {
                if (response.status === 423) {
                    again.current = { url, data, done };
                    setAsking(true);

                    return false;
                }
            },
            onFinish: () => setBusy(false),
        });
    };

    return {
        decide,
        busy,
        password: (
            <FreshPasswordDialog
                open={asking}
                onOpenChange={setAsking}
                title={__('Confirm your password')}
                text={__(
                    'Deciding which websites the site’s pages load from asks for your password.',
                )}
                onConfirmed={() => {
                    const sent = again.current;
                    again.current = null;

                    if (sent !== null) {
                        decide(sent.url, sent.data, sent.done);
                    }
                }}
            />
        ),
    };
}

/**
 * The addresses a code field's markup loads from that can never be allowed
 * (issue 883), plain http:// or a port, each named, with the sentence that
 * says pages never load from them; nothing when there are none.
 */
export function UnusableWebsites({ addresses }: { addresses: string[] }) {
    if (addresses.length === 0) {
        return null;
    }

    return (
        <div
            className="bg-surface-2 grid gap-1 rounded-md p-3"
            data-test="ad-websites-unusable"
        >
            <ul
                className="grid gap-2"
                aria-label={__('Websites that can’t be allowed')}
            >
                {addresses.map((address) => (
                    <li
                        key={address}
                        className="flex flex-wrap items-center gap-2"
                        data-test="ad-website-unusable"
                    >
                        <code className="text-small text-ink font-mono break-all">
                            {address}
                        </code>
                        <StatusPill tone="danger">
                            {__('Can’t be allowed')}
                        </StatusPill>
                    </li>
                ))}
            </ul>
            <p className="text-caption text-ink-3">
                {__(
                    'Pages never load from these: a website an ad loads from must start with https:// and have no port. Ask the ad’s service for its https:// address.',
                )}
            </p>
        </div>
    );
}

/**
 * "This ad also loads from" (issue 872), under a plugin's code field that
 * may hold scripts: the websites allowed for the plugin's markup, each by
 * kind, and those it suggested or its markup named, waiting with Allow and
 * Refuse. A person who may change site code adds and decides here, with
 * the password asked again; anyone else sees what is allowed and waits.
 */
export function AdWebsites({
    box,
    place,
    id,
}: {
    box: AdWebsitesBox;
    /** The field's name, such as "Ad: Code", kept with a website typed here. */
    place: string;
    id: string;
}) {
    const decision = useWebsiteDecision();
    const [kind, setKind] = useState<string>('script');
    const [host, setHost] = useState('');
    const allowed = box.rows.filter((row) => row.state === 'allowed');
    const waiting = box.rows.filter((row) => row.state === 'waiting');
    const allow = (row: { kind: string; host: string }, done?: () => void) =>
        decision.decide(
            PluginWebsitesController.allow.url(),
            { plugin: box.plugin, kind: row.kind, host: row.host, place },
            done,
        );

    return (
        <section
            className="bg-surface-2 grid gap-3 rounded-md p-3"
            aria-labelledby={`${id}-websites`}
            data-test="ad-websites"
        >
            <div className="grid gap-1">
                {/* A label, not a heading: the box sits inside a field, at whatever depth the form is. */}
                <p
                    id={`${id}-websites`}
                    className="text-small text-ink font-semibold"
                >
                    {__('This ad also loads from')}
                </p>
                <p className="text-caption text-ink-3">
                    {__(
                        'Ad code often loads more from websites it doesn’t name, and pages block them until someone allows them. A website allowed here applies to everything :plugin shows.',
                        { plugin: box.pluginName },
                    )}
                </p>
            </div>

            {allowed.length > 0 && (
                <ul
                    className="grid gap-2"
                    aria-label={__('Allowed websites')}
                    data-test="ad-websites-allowed"
                >
                    {allowed.map((row) => (
                        <li
                            key={row.id}
                            className="flex flex-wrap items-center gap-2"
                            data-test="ad-website"
                        >
                            <code className="text-small text-ink font-mono break-all">
                                {row.host}
                            </code>
                            <StatusPill tone="neutral" flat>
                                {websiteKind(row.kind)}
                            </StatusPill>
                            {row.source === 'kept' && (
                                <StatusPill
                                    tone="neutral"
                                    flat
                                    data-test="ad-website-kept"
                                >
                                    {__('Kept on the update')}
                                </StatusPill>
                            )}
                            {box.approver && (
                                <Button
                                    type="button"
                                    variant="neutral"
                                    size="sm"
                                    className="ms-auto"
                                    disabled={decision.busy}
                                    data-test="ad-website-remove"
                                    onClick={() =>
                                        decision.decide(
                                            PluginWebsitesController.remove.url(
                                                { website: row.id },
                                            ),
                                        )
                                    }
                                >
                                    {__('Remove')}
                                    <span className="sr-only"> {row.host}</span>
                                </Button>
                            )}
                        </li>
                    ))}
                </ul>
            )}

            {waiting.length > 0 && (
                <ul
                    className="grid gap-2"
                    aria-label={__('Websites waiting for a decision')}
                    data-test="ad-websites-waiting"
                >
                    {waiting.map((row) => (
                        <li
                            key={row.id}
                            className="grid gap-1"
                            data-test="ad-website-waiting"
                        >
                            <div className="flex flex-wrap items-center gap-2">
                                <code className="text-small text-ink font-mono break-all">
                                    {row.host}
                                </code>
                                <StatusPill tone="neutral" flat>
                                    {websiteKind(row.kind)}
                                </StatusPill>
                                <StatusPill tone="warn">
                                    {__('Waiting')}
                                </StatusPill>
                                {box.approver && (
                                    <span className="flex gap-2 sm:ms-auto">
                                        <Button
                                            type="button"
                                            variant="neutral"
                                            size="sm"
                                            disabled={decision.busy}
                                            data-test="ad-website-allow"
                                            onClick={() => allow(row)}
                                        >
                                            {__('Allow')}
                                            <span className="sr-only">
                                                {' '}
                                                {row.host}
                                            </span>
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="neutral"
                                            size="sm"
                                            disabled={decision.busy}
                                            data-test="ad-website-refuse"
                                            onClick={() =>
                                                decision.decide(
                                                    PluginWebsitesController.refuse.url(
                                                        { website: row.id },
                                                    ),
                                                )
                                            }
                                        >
                                            {__('Refuse')}
                                            <span className="sr-only">
                                                {' '}
                                                {row.host}
                                            </span>
                                        </Button>
                                    </span>
                                )}
                            </div>
                            <p className="text-caption text-ink-3">
                                {row.source === 'plugin'
                                    ? __('Suggested by :plugin.', {
                                          plugin: row.pluginName,
                                      })
                                    : __('Found in the ad’s code.')}
                                {row.note !== null && ` ${row.note}`}
                            </p>
                        </li>
                    ))}
                </ul>
            )}

            {box.approver ? (
                <div className="flex flex-wrap items-end gap-2">
                    <div className="grid gap-1">
                        <Label htmlFor={`${id}-website-kind`}>
                            {__('What it loads')}
                        </Label>
                        <SelectField
                            id={`${id}-website-kind`}
                            value={kind}
                            onValueChange={setKind}
                            options={(
                                ['script', 'frame', 'img', 'connect'] as const
                            ).map((value) => ({
                                value,
                                label: websiteKind(value),
                            }))}
                        />
                    </div>
                    <div className="grid min-w-48 flex-1 gap-1">
                        <Label htmlFor={`${id}-website-host`}>
                            {__('Website')}
                        </Label>
                        <Input
                            id={`${id}-website-host`}
                            value={host}
                            onChange={(event) => setHost(event.target.value)}
                            placeholder={__('ads.example.com')}
                            spellCheck={false}
                            autoCapitalize="off"
                            autoCorrect="off"
                            className="font-mono"
                            data-test="ad-website-host"
                        />
                    </div>
                    <Button
                        type="button"
                        variant="secondary"
                        disabled={decision.busy || host.trim() === ''}
                        data-test="ad-website-add"
                        onClick={() => allow({ kind, host }, () => setHost(''))}
                    >
                        {__('Allow website')}
                    </Button>
                </div>
            ) : (
                allowed.length === 0 &&
                waiting.length === 0 && (
                    <p className="text-caption text-ink-3">
                        {__(
                            'None yet. Someone who may change the site’s code can allow one here.',
                        )}
                    </p>
                )
            )}

            {decision.password}
        </section>
    );
}
