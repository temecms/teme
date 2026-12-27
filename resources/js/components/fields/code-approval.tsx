import { router } from '@inertiajs/react';
import { createContext, useContext, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import PluginAreaController from '@/actions/App/Http/Admin/PluginAreaController';
import PluginWebsitesController from '@/actions/App/Http/Admin/Settings/PluginWebsitesController';
import {
    UnusableWebsites,
    useWebsiteDecision,
    websiteKind,
} from '@/components/fields/ad-websites';
import type {
    AdWebsitesBox,
    PluginWebsiteRow,
} from '@/components/fields/ad-websites';
import { FreshPasswordDialog } from '@/components/patterns/fresh-password';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { SelectField } from '@/components/ui/select-field';
import { __, __n } from '@/lib/i18n';
import { ChevronRightIcon } from 'lucide-react';

/** One of a code field's inline scripts that isn't approved: it waits, or was refused. */
export type UndecidedScript = {
    id: string;
    script: string;
    state: 'waiting' | 'refused';
    requestedBy: string;
    decidedBy: string | null;
};

type Decide = (approve: boolean, scripts: string[], websites: string[]) => void;

/**
 * A form's code that isn't approved, by its field's path, the websites its
 * plugin may load from, and, for a person who may change site code, how to
 * decide.
 */
type CodeApprovals = {
    waiting: Record<string, UndecidedScript[]>;
    decide?: Decide;
    busy: boolean;
    websites?: AdWebsitesBox;
};

const ApprovalsContext = createContext<CodeApprovals>({
    waiting: {},
    busy: false,
});

/** Hands the form's approvals to every code field under it. */
export const CodeApprovalsProvider = ApprovalsContext.Provider;

/**
 * Approves or refuses what a form's code waits for, asking for the password
 * in place when its window has closed (bootstrap/app.php answers 423), then
 * sending the same decision again, so nothing typed in the form is lost.
 */
export function useCodeDecision(code: string): {
    decide: Decide;
    busy: boolean;
    password: ReactNode;
} {
    const [busy, setBusy] = useState(false);
    const [asking, setAsking] = useState(false);
    const again = useRef<Parameters<Decide> | null>(null);

    const decide: Decide = (approve, scripts, websites) => {
        setBusy(true);
        router.post(
            PluginAreaController.decideCode.url({ code }),
            { approve, scripts, websites },
            {
                preserveScroll: true,
                preserveState: true,
                headers: { 'X-Teme-Ask-In-Place': '1' },
                onHttpException: (response) => {
                    if (response.status === 423) {
                        again.current = [approve, scripts, websites];
                        setAsking(true);

                        return false;
                    }
                },
                onFinish: () => setBusy(false),
            },
        );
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
                    'Putting a script on the site’s pages asks for your password.',
                )}
                onConfirmed={() => {
                    const sent = again.current;
                    again.current = null;

                    if (sent !== null) {
                        decide(...sent);
                    }
                }}
            />
        ),
    };
}

/** What every code field of a form waits for, together: the notice at the top of the form decides on all of it. */
export function waitingIn({
    waiting,
    websites,
}: Pick<CodeApprovals, 'waiting' | 'websites'>): {
    scripts: string[];
    websites: string[];
    people: string[];
} {
    const scripts = Object.values(waiting)
        .flat()
        .filter((script) => script.state === 'waiting');
    const rows =
        Object.keys(websites?.named ?? {}).length === 0
            ? []
            : (websites?.rows ?? []).filter((row) => row.state === 'waiting');

    return {
        scripts: [...new Set(scripts.map((script) => script.id))],
        websites: rows.map((row) => row.id),
        people: [
            ...new Set([
                ...scripts.map((script) => script.requestedBy),
                ...rows.flatMap((row) => row.requestedBy ?? []),
            ]),
        ],
    };
}

/** One script or website of the code, in a list that waits or was refused. */
function Held({
    scripts,
    websites,
}: {
    scripts: UndecidedScript[];
    websites: PluginWebsiteRow[];
}) {
    return (
        <ul className="divide-line grid divide-y">
            {scripts.map((script) => (
                <li
                    key={script.id}
                    className="grid gap-1 py-2"
                    data-test="held-script"
                >
                    <span className="text-small text-ink font-medium">
                        {__('A script in this code')}
                    </span>
                    <pre className="text-caption text-ink-2 font-mono wrap-anywhere whitespace-pre-wrap">
                        {script.script.trim()}
                    </pre>
                </li>
            ))}
            {websites.map((row) => (
                <li
                    key={row.id}
                    className="grid gap-0.5 py-2"
                    data-test="held-website"
                >
                    <code className="text-small text-ink font-mono break-all">
                        {row.host}
                    </code>
                    <span className="text-caption text-ink-2">
                        {[
                            websiteKind(row.kind),
                            row.source === 'plugin' &&
                                __('suggested by :plugin', {
                                    plugin: row.pluginName,
                                }),
                            row.note,
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                    </span>
                </li>
            ))}
        </ul>
    );
}

/**
 * What stands under a plugin's code field that may hold scripts (issues 872,
 * 1875 and 1877): nothing until there is saved code; what its code waits
 * for, with one Approve and one Refuse for a person who may change site
 * code; what was refused; and one quiet line that opens on the websites the
 * plugin may load from, where one can be added by hand or removed.
 */
export function CodeApproval({
    id,
    path,
    place,
}: {
    id: string;
    /** Where the field's code is keyed, as in values.versions.0.code. */
    path: string;
    /** The field's name, kept with a website added here. */
    place: string;
}) {
    const {
        waiting,
        decide,
        busy,
        websites: box,
    } = useContext(ApprovalsContext);
    const decision = useWebsiteDecision();
    const [open, setOpen] = useState(false);
    const [kind, setKind] = useState<string>('script');
    const [host, setHost] = useState('');
    const named = box?.named[path];
    const unusable = box?.unusable?.[path] ?? [];

    if (box === undefined || named === undefined) {
        return unusable.length > 0 ? (
            <UnusableWebsites addresses={unusable} />
        ) : null;
    }

    const everyName = Object.values(box.named).flat();
    const nameOf = (row: PluginWebsiteRow) => `${row.kind} ${row.host}`;
    // A website no field names, such as one the plugin suggested, is asked about once, under the first field with code.
    const first = Object.keys(box.named)[0] === path;
    const rows = box.rows.filter(
        (row) =>
            named.includes(nameOf(row)) ||
            (first && !everyName.includes(nameOf(row))),
    );
    const scripts = waiting[path] ?? [];
    const waits = {
        scripts: scripts.filter((script) => script.state === 'waiting'),
        websites: rows.filter((row) => row.state === 'waiting'),
    };
    const refused = {
        scripts: scripts.filter((script) => script.state === 'refused'),
        websites: rows.filter(
            (row) => row.state === 'refused' && named.includes(nameOf(row)),
        ),
    };
    const allowed = box.rows.filter((row) => row.state === 'allowed');
    const send = (approve: boolean, held: typeof waits) =>
        decide?.(
            approve,
            held.scripts.map((script) => script.id),
            held.websites.map((row) => row.id),
        );

    return (
        <div className="mt-3 grid gap-3" data-test="code-approval">
            {waits.scripts.length + waits.websites.length > 0 && (
                <section
                    aria-labelledby={`${id}-waits`}
                    className="bg-warn-soft grid gap-1 rounded-md px-4 py-3"
                    data-test="code-waits"
                >
                    <p
                        id={`${id}-waits`}
                        className="text-body text-ink font-semibold"
                    >
                        {decide === undefined
                            ? __('Waiting for approval')
                            : __('Waiting for you')}
                    </p>
                    <Held {...waits} />
                    {decide !== undefined && (
                        <div className="flex flex-wrap gap-2 pt-1">
                            <Button
                                type="button"
                                disabled={busy}
                                onClick={() => send(true, waits)}
                                data-test="code-approve"
                            >
                                {__('Approve')}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={busy}
                                onClick={() => send(false, waits)}
                                data-test="code-refuse"
                            >
                                {__('Refuse')}
                            </Button>
                        </div>
                    )}
                </section>
            )}
            {refused.scripts.length + refused.websites.length > 0 && (
                <section
                    aria-labelledby={`${id}-refused`}
                    className="bg-surface-2 grid gap-1 rounded-md px-4 py-3"
                    data-test="code-refused"
                >
                    <p
                        id={`${id}-refused`}
                        className="text-body text-ink font-semibold"
                    >
                        {__('Refused, so it stays blocked')}
                    </p>
                    <Held {...refused} />
                    {decide !== undefined && (
                        <div className="pt-1">
                            <Button
                                type="button"
                                variant="outline"
                                disabled={busy}
                                onClick={() => send(true, refused)}
                                data-test="code-approve-after-all"
                            >
                                {__('Approve after all')}
                            </Button>
                        </div>
                    )}
                </section>
            )}
            <UnusableWebsites addresses={unusable} />
            <Collapsible open={open} onOpenChange={setOpen}>
                <CollapsibleTrigger
                    className="text-small text-ink-2 hover:text-ink focus-visible:outline-ring group flex min-h-(--ctl-h-sm) items-center gap-1.5 rounded-md font-medium focus-visible:outline-2"
                    data-test="code-websites"
                >
                    <ChevronRightIcon
                        aria-hidden="true"
                        className="size-4 transition-transform group-data-[state=open]:rotate-90"
                    />
                    {allowed.length === 0
                        ? __('Loads from no other website')
                        : __n(
                              'Loads from :count website|Loads from :count websites',
                              allowed.length,
                          )}
                </CollapsibleTrigger>
                <CollapsibleContent className="grid gap-3 pt-1">
                    {allowed.length > 0 && (
                        <>
                            <ul
                                className="divide-line grid divide-y"
                                aria-label={__('Allowed websites')}
                            >
                                {allowed.map((row) => (
                                    <li
                                        key={row.id}
                                        className="flex items-center justify-between gap-3 py-2"
                                        data-test="ad-website"
                                    >
                                        <span className="grid min-w-0 gap-0.5">
                                            <code className="text-small text-ink font-mono break-all">
                                                {row.host}
                                            </code>
                                            <span className="text-caption text-ink-3">
                                                {websiteKind(row.kind)}
                                                {' · '}
                                                {row.source === 'kept'
                                                    ? __('kept on the update')
                                                    : __('allowed by :who', {
                                                          who:
                                                              row.decidedBy ??
                                                              '',
                                                      })}
                                            </span>
                                        </span>
                                        {box.approver && (
                                            <Button
                                                type="button"
                                                variant="neutral"
                                                size="sm"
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
                                                <span className="sr-only">
                                                    {' '}
                                                    {row.host}
                                                </span>
                                            </Button>
                                        )}
                                    </li>
                                ))}
                            </ul>
                            <p className="text-caption text-ink-3">
                                {__(
                                    'These count for everything :plugin shows.',
                                    { plugin: box.pluginName },
                                )}
                            </p>
                        </>
                    )}
                    {box.approver && (
                        <div className="bg-surface-2 grid gap-2 rounded-md p-3">
                            <p className="text-small text-ink-2">
                                {__(
                                    'If it stays blank, its service may use a website the code doesn’t name.',
                                )}
                            </p>
                            <div className="flex flex-wrap items-end gap-2">
                                <Label
                                    htmlFor={`${id}-website-kind`}
                                    className="sr-only"
                                >
                                    {__('What it loads')}
                                </Label>
                                <SelectField
                                    id={`${id}-website-kind`}
                                    value={kind}
                                    onValueChange={setKind}
                                    options={(
                                        [
                                            'script',
                                            'frame',
                                            'img',
                                            'connect',
                                        ] as const
                                    ).map((value) => ({
                                        value,
                                        label: websiteKind(value),
                                    }))}
                                />
                                <Label
                                    htmlFor={`${id}-website-host`}
                                    className="sr-only"
                                >
                                    {__('Website')}
                                </Label>
                                <Input
                                    id={`${id}-website-host`}
                                    value={host}
                                    onChange={(event) =>
                                        setHost(event.target.value)
                                    }
                                    placeholder={__('ads.example.com')}
                                    spellCheck={false}
                                    autoCapitalize="off"
                                    autoCorrect="off"
                                    className="min-w-40 flex-1 font-mono"
                                    data-test="ad-website-host"
                                />
                                <Button
                                    type="button"
                                    variant="secondary"
                                    disabled={
                                        decision.busy || host.trim() === ''
                                    }
                                    data-test="ad-website-add"
                                    onClick={() =>
                                        decision.decide(
                                            PluginWebsitesController.allow.url(),
                                            {
                                                plugin: box.plugin,
                                                kind,
                                                host,
                                                place,
                                            },
                                            () => setHost(''),
                                        )
                                    }
                                >
                                    {__('Add website')}
                                </Button>
                            </div>
                        </div>
                    )}
                </CollapsibleContent>
            </Collapsible>
            {decision.password}
        </div>
    );
}
