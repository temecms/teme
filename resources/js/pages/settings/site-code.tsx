import type { FormComponentRef } from '@inertiajs/core';
import { Form, Head, router, setLayoutProps } from '@inertiajs/react';
import { ChevronRightIcon, Trash2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { CSSProperties, ReactNode } from 'react';
import PluginWebsitesController from '@/actions/App/Http/Admin/Settings/PluginWebsitesController';
import SiteCodeController from '@/actions/App/Http/Admin/Settings/SiteCodeController';
import { ConfirmAction } from '@/components/confirm-action';
import {
    useWebsiteDecision,
    websiteKind,
} from '@/components/fields/ad-websites';
import type { PluginWebsiteRow } from '@/components/fields/ad-websites';
import { SettingsPanel } from '@/components/fields/settings-panel';
import InputError from '@/components/input-error';
import { EmptyState } from '@/components/list/empty-state';
import {
    FreshPasswordDialog,
    FreshPasswordInline,
} from '@/components/patterns/fresh-password';
import { ResponsiveSheetContent } from '@/components/patterns/responsive-sheet';
import { SettingsPage } from '@/components/patterns/settings-page';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { Field, FieldInline } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Notice } from '@/components/ui/notice';
import {
    RadioGroup,
    RadioGroupCard,
    RadioGroupChoice,
} from '@/components/ui/radio-group';
import { ScrollArea } from '@/components/ui/scroll-area';
import {
    Sheet,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { StatusPill } from '@/components/ui/status-pill';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { __ } from '@/lib/i18n';
import { formatInZone } from '@/lib/zoned-time';
import { index as settingsIndex } from '@/routes/settings';
import type { SiteCodeChange, SiteCodeEntry, SiteCodePage } from '@/types';

/** A placement as the page draws it: its chip on an entry, and its line in the form. */
type Place = SiteCodePage['places'][number] & { chip: string; hint: string };

/** One inline script a plugin asked to keep, and what was decided about it. */
type PluginScriptRow = {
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

type Props = Omit<SiteCodePage, 'places'> & {
    places: Place[];
    pluginScripts: PluginScriptRow[];
    pluginWebsites: PluginWebsiteRow[];
};

/** What is open in the sheet: nothing, a new entry, or one being edited. */
type Editing = null | 'new' | SiteCodeEntry;

/** The code of an entry or a script, in its box: it wraps, and scrolls past twelve lines. */
function CodeBox({ label, children }: { label: string; children: string }) {
    return (
        <ScrollArea
            label={label}
            className="bg-surface inset-ring-edge max-h-48 rounded-md px-4 py-3 inset-ring"
        >
            <pre className="text-small text-ink font-mono wrap-anywhere whitespace-pre-wrap">
                {children}
            </pre>
        </ScrollArea>
    );
}

/** An entry or a script: a grey card with its head, its code and the line under it. */
function Card({ label, children }: { label: string; children: ReactNode }) {
    return (
        <article
            aria-label={label}
            className="bg-surface-2 grid gap-3 rounded-lg p-4"
        >
            {children}
        </article>
    );
}

/** The hosts an entry connects to: those found in its code, then those declared for it. */
function hostsOf(entry: SiteCodeEntry): string[] {
    const found = entry.found.map((origin) =>
        origin.replace(/^[a-z]+:\/\//i, ''),
    );

    return [...new Set([...found, ...entry.origins])];
}

function EntryCard({
    entry,
    chip,
    locked,
    siteTimezone,
    onEdit,
}: {
    entry: SiteCodeEntry;
    chip: string;
    locked: boolean;
    siteTimezone: string;
    onEdit: (entry: SiteCodeEntry) => void;
}) {
    const hosts = hostsOf(entry);
    const changed = __('Last changed by :who, :when.', {
        who: entry.changedBy,
        when: formatInZone(entry.changedAt, siteTimezone),
    });

    return (
        <Card label={entry.name}>
            <div
                data-test="site-code-entry"
                className="flex flex-wrap items-center gap-3"
            >
                <span className="text-body text-ink font-semibold">
                    {entry.name}
                </span>
                {entry.on ? (
                    <StatusPill tone={locked ? 'warn' : 'ok'}>
                        {locked
                            ? __('On, but switched off by the host')
                            : __('On')}
                    </StatusPill>
                ) : (
                    <StatusPill tone="neutral">{__('Off')}</StatusPill>
                )}
                <StatusPill tone="neutral" flat>
                    {chip}
                </StatusPill>

                {!locked && (
                    <div className="flex flex-wrap items-center gap-2 sm:ms-auto">
                        <Button
                            type="button"
                            variant="neutral"
                            size="sm"
                            data-test="site-code-edit"
                            onClick={() => onEdit(entry)}
                        >
                            {__('Edit')}
                            <span className="sr-only"> {entry.name}</span>
                        </Button>

                        <Form
                            {...SiteCodeController.toggle.form({
                                entry: entry.id,
                            })}
                            options={{ preserveScroll: true }}
                        >
                            {({ processing }) => (
                                <>
                                    <input
                                        type="hidden"
                                        name="on"
                                        value={entry.on ? '0' : '1'}
                                    />
                                    <Button
                                        type="submit"
                                        variant="neutral"
                                        size="sm"
                                        disabled={processing}
                                        data-test="site-code-switch"
                                    >
                                        {entry.on
                                            ? __('Switch off')
                                            : __('Switch on')}
                                        <span className="sr-only">
                                            {' '}
                                            {entry.name}
                                        </span>
                                    </Button>
                                </>
                            )}
                        </Form>

                        <Form
                            {...SiteCodeController.destroy.form({
                                entry: entry.id,
                            })}
                            options={{ preserveScroll: true }}
                        >
                            {({ processing }) => (
                                <ConfirmAction
                                    title={__('Delete “:name”?', {
                                        name: entry.name,
                                    })}
                                    description={__(
                                        'It’s taken out of every public page. The list of changes keeps a copy of its code.',
                                    )}
                                    confirmLabel={__('Delete code')}
                                >
                                    <Button
                                        type="submit"
                                        variant="danger-quiet"
                                        size="sm"
                                        disabled={processing}
                                        data-test="site-code-delete"
                                    >
                                        <Trash2 aria-hidden="true" />
                                        {__('Delete')}
                                        <span className="sr-only">
                                            {' '}
                                            {entry.name}
                                        </span>
                                    </Button>
                                </ConfirmAction>
                            )}
                        </Form>
                    </div>
                )}
            </div>

            <CodeBox label={__('Code of :name', { name: entry.name })}>
                {entry.code}
            </CodeBox>

            {entry.structuredData && <StructuredDataNotice />}

            <p className="text-small text-ink-3 wrap-anywhere">
                {hosts.length === 0
                    ? __('Connects to no other address.')
                    : __('Connects to :hosts.', {
                          hosts: hosts.join(', '),
                      })}{' '}
                {changed}
            </p>
        </Card>
    );
}

function StructuredDataNotice() {
    return (
        <Notice tone="warn" data-test="site-code-structured-data">
            <p>
                <strong className="font-semibold">
                    {__('This code holds structured data.')}
                </strong>{' '}
                {__(
                    'Teme already describes each page to search engines. A script of type application/ld+json here adds a second description, which search engines read separately and may find at odds with Teme’s.',
                )}
            </p>
        </Notice>
    );
}

/** One change as a line: who did what to which entry, and when under it. */
function ChangeLine({
    change,
    siteTimezone,
}: {
    change: SiteCodeChange;
    siteTimezone: string;
}) {
    const who = { who: change.who, name: change.name };
    const words = {
        Added: __(':who added “:name”', who),
        Changed: __(':who edited “:name”', who),
        'Switched on': __(':who switched on “:name”', who),
        'Switched off': __(':who switched off “:name”', who),
        Deleted: __(':who deleted “:name”', who),
    } satisfies Record<SiteCodeChange['what'], string>;

    return (
        <li className="grid gap-0.5">
            <span className="text-body text-ink font-medium">
                {words[change.what]}
            </span>
            <span className="text-small text-ink-3">
                {formatInZone(change.when, siteTimezone)}
            </span>
        </li>
    );
}

/** Each kind of website an entry may name, its field's label, and whether it shows before More kinds is opened (issue 872). */
function websiteKinds(): { kind: string; label: string; first: boolean }[] {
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

/** One kind's websites, one a line. */
function WebsiteKindField({
    kind,
    label,
    hosts,
    error,
    found,
}: {
    kind: string;
    label: string;
    hosts: string[];
    error?: string;
    /** Whether the addresses found in the code are shown under the fields. */
    found: boolean;
}) {
    const id = `site-code-websites-${kind}`;

    return (
        <div className="grid gap-1">
            <Label htmlFor={id}>{label}</Label>
            <Textarea
                id={id}
                name={`websites[${kind}]`}
                rows={2}
                spellCheck={false}
                autoComplete="off"
                defaultValue={hosts.join('\n')}
                aria-describedby={[
                    'site-code-origins-hint',
                    found && 'site-code-found',
                    error && `${id}-error`,
                ]
                    .filter(Boolean)
                    .join(' ')}
                aria-invalid={error ? true : undefined}
                className="font-mono"
                data-test={id}
            />
            <InputError id={`${id}-error`} message={error} />
        </div>
    );
}

/**
 * The websites an entry's code also loads from (I-3375, issue 872), by
 * kind, one a line: each joins only its kind of the page's policy. Forms
 * and the rarer kinds wait under More kinds. For a saved entry, the
 * addresses found in its code, which are allowed on their own.
 */
function OriginsField({
    entry,
    errors,
}: {
    entry: SiteCodeEntry | null;
    errors: Record<string, string | undefined>;
}) {
    const [before, after] = __('Found in the code: :origins.', {
        origins: '\u0000',
    }).split('\u0000');
    const websites = entry?.websites ?? {};
    const kinds = websiteKinds();
    const field = (one: (typeof kinds)[number]) => (
        <WebsiteKindField
            key={one.kind}
            kind={one.kind}
            label={one.label}
            hosts={websites[one.kind] ?? []}
            error={errors[`websites.${one.kind}`]}
            found={entry !== null}
        />
    );
    const later = kinds.filter((one) => !one.first);

    return (
        <fieldset
            className="grid gap-3"
            aria-describedby={
                (errors.origins ?? errors.websites) !== undefined
                    ? 'site-code-websites-error'
                    : undefined
            }
        >
            <legend className="text-body text-ink mb-1 font-medium">
                {__('This code also loads from')}
            </legend>
            <p id="site-code-origins-hint" className="text-caption text-ink-3">
                {__(
                    'Analytics and chat code often send data to, or load more from, websites that aren’t written in it. List each website under what it’s used for, one a line: plausible.io, or *.example.com for every website under it. Addresses written in the code are found on their own.',
                )}
            </p>
            {kinds.filter((one) => one.first).map(field)}
            <Collapsible
                defaultOpen={later.some(
                    (one) => (websites[one.kind] ?? []).length > 0,
                )}
                className="grid gap-3"
            >
                <CollapsibleTrigger asChild>
                    <Button
                        variant="ghost"
                        className="group justify-self-start"
                    >
                        <ChevronRightIcon className="transition-[rotate] duration-(--dur-2) ease-(--ease) group-data-[state=open]:rotate-90 rtl:-scale-x-100" />
                        {__(
                            'More kinds: styles, fonts, audio and video, forms',
                        )}
                    </Button>
                </CollapsibleTrigger>
                {/* Kept in the form while closed, so what it holds is sent with the rest. */}
                <CollapsibleContent
                    forceMount
                    className="grid gap-3 data-[state=closed]:hidden"
                >
                    {later.map(field)}
                </CollapsibleContent>
            </Collapsible>
            <InputError
                id="site-code-websites-error"
                message={errors.origins ?? errors.websites}
            />
            {entry !== null && (
                <p
                    id="site-code-found"
                    data-test="site-code-found"
                    className="text-caption text-ink-3 wrap-anywhere"
                >
                    {entry.found.length === 0 ? (
                        __('No addresses found in the code.')
                    ) : (
                        <>
                            {before}
                            {entry.found.map((origin, index) => (
                                <span key={origin}>
                                    {index > 0 && ', '}
                                    <code className="font-mono">{origin}</code>
                                </span>
                            ))}
                            {after}
                        </>
                    )}
                </p>
            )}
        </fieldset>
    );
}

function CodeForm({
    entry,
    places,
    onClose,
}: {
    entry: SiteCodeEntry | null;
    places: Place[];
    onClose: () => void;
}) {
    const form =
        entry === null
            ? SiteCodeController.store.form()
            : SiteCodeController.update.form({ entry: entry.id });
    const [placement, setPlacement] = useState<string>(
        entry?.placement ?? 'head',
    );
    const [on, setOn] = useState(entry === null ? true : entry.on);
    const formRef = useRef<FormComponentRef | null>(null);
    const [asking, setAsking] = useState(false);

    return (
        <Form
            {...form}
            ref={formRef}
            headers={{ 'X-Teme-Ask-In-Place': '1' }}
            onHttpException={(response) => {
                if (response.status === 423) {
                    setAsking(true);

                    return false;
                }
            }}
            options={{ preserveScroll: true }}
            onSuccess={onClose}
            className="grid gap-5 px-4 pb-4"
        >
            {({ processing, errors }) => (
                <>
                    {errors.entry && (
                        <Notice tone="danger" role="alert">
                            <p>{errors.entry}</p>
                        </Notice>
                    )}

                    <Field
                        htmlFor="site-code-name"
                        label={__('Name')}
                        required
                        help={__(
                            'So you can find it later, such as “Plausible analytics”.',
                        )}
                        error={errors.name}
                    >
                        <Input
                            id="site-code-name"
                            name="name"
                            maxLength={120}
                            required
                            defaultValue={entry?.name ?? ''}
                        />
                    </Field>

                    <div className="grid gap-2">
                        <Label id="site-code-placement-label">
                            {__('Where it goes')}
                        </Label>
                        <input
                            type="hidden"
                            name="placement"
                            value={placement}
                        />
                        <RadioGroup
                            value={placement}
                            onValueChange={setPlacement}
                            aria-labelledby="site-code-placement-label"
                            aria-describedby="site-code-placement-error"
                            className="grid-cols-1"
                        >
                            {places.map((place) => (
                                <RadioGroupCard
                                    key={place.key}
                                    id={`site-code-placement-${place.key}`}
                                    value={place.key}
                                    label={place.chip}
                                    description={place.hint}
                                />
                            ))}
                        </RadioGroup>
                        <InputError
                            id="site-code-placement-error"
                            message={errors.placement}
                        />
                    </div>

                    <Field
                        htmlFor="site-code-code"
                        label={__('Code')}
                        required
                        help={__(
                            'A script, style or link tag, as the service gives it to you.',
                        )}
                        error={errors.code}
                    >
                        <Textarea
                            id="site-code-code"
                            name="code"
                            rows={7}
                            spellCheck={false}
                            defaultValue={entry?.code ?? ''}
                            className="font-mono"
                        />
                    </Field>

                    <OriginsField
                        entry={entry}
                        errors={errors as Record<string, string | undefined>}
                    />

                    <FieldInline
                        htmlFor="site-code-on"
                        label={__('Switched on')}
                        help={__(
                            'Off keeps the code here but leaves it off every page.',
                        )}
                    >
                        <Switch
                            id="site-code-on"
                            checked={on}
                            onCheckedChange={setOn}
                        />
                    </FieldInline>
                    <input type="hidden" name="on" value={on ? '1' : '0'} />

                    <FreshPasswordInline
                        open={asking}
                        onOpenChange={setAsking}
                        title={__('Confirm your password')}
                        text={__(
                            'Changing site code asks for your password. What you typed stays here.',
                        )}
                        onConfirmed={() => formRef.current?.submit()}
                    />

                    {!asking && (
                        <div className="flex flex-wrap items-center justify-end gap-2">
                            <Button
                                type="button"
                                variant="neutral"
                                onClick={onClose}
                            >
                                {__('Cancel')}
                            </Button>
                            <Button
                                type="submit"
                                disabled={processing}
                                data-test="site-code-save"
                            >
                                {__('Save code')}
                            </Button>
                        </div>
                    )}
                </>
            )}
        </Form>
    );
}

/**
 * Decides on a plugin's script, asking for the password in place when its
 * window has closed (bootstrap/app.php answers 423), then sending the same
 * decision again.
 */
function useScriptDecision(): {
    decide: (url: string) => void;
    busy: boolean;
    password: ReactNode;
} {
    const [busy, setBusy] = useState(false);
    const [asking, setAsking] = useState(false);
    const again = useRef<string | null>(null);

    const decide = (url: string) => {
        setBusy(true);
        router.post(
            url,
            {},
            {
                preserveScroll: true,
                headers: { 'X-Teme-Ask-In-Place': '1' },
                onHttpException: (response) => {
                    if (response.status === 423) {
                        again.current = url;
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
                    'Deciding on a script for the site’s pages asks for your password.',
                )}
                onConfirmed={() => {
                    const url = again.current;
                    again.current = null;

                    if (url !== null) {
                        decide(url);
                    }
                }}
            />
        ),
    };
}

function ScriptCard({
    script,
    locked,
    siteTimezone,
    busy,
    onDecide,
}: {
    script: PluginScriptRow;
    locked: boolean;
    siteTimezone: string;
    busy: boolean;
    onDecide: (url: string) => void;
}) {
    const label = __(':name, from :plugin', {
        name: script.name,
        plugin: script.pluginName,
    });
    const asked = __('Asked for by :who, :when.', {
        who: script.requestedBy,
        when: formatInZone(script.requestedAt, siteTimezone),
    });
    const decided =
        script.decidedAt === null
            ? null
            : script.state === 'approved'
              ? __('Approved by :who, :when.', {
                    who: script.decidedBy ?? '',
                    when: formatInZone(script.decidedAt, siteTimezone),
                })
              : __('Refused by :who, :when.', {
                    who: script.decidedBy ?? '',
                    when: formatInZone(script.decidedAt, siteTimezone),
                });

    return (
        <Card label={label}>
            <div
                data-test="site-code-script"
                className="flex flex-wrap items-center gap-3"
            >
                <span className="text-body text-ink font-semibold">
                    {script.name}
                </span>
                {script.state === 'waiting' && (
                    <StatusPill tone="warn">{__('Waiting')}</StatusPill>
                )}
                {script.state === 'approved' && (
                    <StatusPill tone="ok">{__('Approved')}</StatusPill>
                )}
                {script.state === 'refused' && (
                    <StatusPill tone="danger">{__('Refused')}</StatusPill>
                )}
                <StatusPill tone="neutral" flat>
                    {__('From :plugin', { plugin: script.pluginName })}
                </StatusPill>

                {!locked && (
                    <div className="flex flex-wrap items-center gap-2 sm:ms-auto">
                        {script.state === 'waiting' ? (
                            <>
                                <Button
                                    type="button"
                                    variant="neutral"
                                    size="sm"
                                    disabled={busy}
                                    data-test="site-code-script-approve"
                                    onClick={() =>
                                        onDecide(
                                            SiteCodeController.approveScript.url(
                                                { script: script.id },
                                            ),
                                        )
                                    }
                                >
                                    {__('Approve')}
                                    <span className="sr-only"> {label}</span>
                                </Button>
                                <Button
                                    type="button"
                                    variant="neutral"
                                    size="sm"
                                    disabled={busy}
                                    data-test="site-code-script-refuse"
                                    onClick={() =>
                                        onDecide(
                                            SiteCodeController.refuseScript.url(
                                                { script: script.id },
                                            ),
                                        )
                                    }
                                >
                                    {__('Refuse')}
                                    <span className="sr-only"> {label}</span>
                                </Button>
                            </>
                        ) : (
                            <Button
                                type="button"
                                variant="neutral"
                                size="sm"
                                disabled={busy}
                                data-test="site-code-script-revoke"
                                onClick={() =>
                                    onDecide(
                                        SiteCodeController.revokeScript.url({
                                            script: script.id,
                                        }),
                                    )
                                }
                            >
                                {__('Revoke')}
                                <span className="sr-only"> {label}</span>
                            </Button>
                        )}
                    </div>
                )}
            </div>

            <CodeBox label={__('Script of :name', { name: label })}>
                {script.script}
            </CodeBox>

            <p className="text-small text-ink-3">
                {asked}
                {decided !== null && ` ${decided}`}
            </p>
        </Card>
    );
}

/**
 * One website for ads and plugins (issue 872): its host and kind, its
 * plugin, who allowed or asked for it and when, and Remove, or Allow and
 * Refuse while it waits; a refused one can still be allowed.
 */
function WebsiteLine({
    row,
    locked,
    siteTimezone,
    busy,
    onDecide,
}: {
    row: PluginWebsiteRow;
    locked: boolean;
    siteTimezone: string;
    busy: boolean;
    onDecide: (url: string, data?: Record<string, string>) => void;
}) {
    const label = __(':host, for :plugin', {
        host: row.host,
        plugin: row.pluginName,
    });
    const when = (at: string) => formatInZone(at, siteTimezone);
    const said =
        row.state === 'allowed'
            ? row.source === 'kept'
                ? __(
                      'Kept on the update, as :plugin already loaded from it, :when.',
                      {
                          plugin: row.pluginName,
                          when: when(row.decidedAt ?? row.requestedAt),
                      },
                  )
                : __('Allowed by :who, :when.', {
                      who: row.decidedBy ?? __('a removed account'),
                      when: when(row.decidedAt ?? row.requestedAt),
                  })
            : row.state === 'refused'
              ? __('Refused by :who, :when.', {
                    who: row.decidedBy ?? __('a removed account'),
                    when: when(row.decidedAt ?? row.requestedAt),
                })
              : row.source === 'plugin'
                ? __('Suggested by :plugin, :when.', {
                      plugin: row.pluginName,
                      when: when(row.requestedAt),
                  })
                : __('Found in what :plugin puts on pages, :when.', {
                      plugin: row.pluginName,
                      when: when(row.requestedAt),
                  });
    const allow = () =>
        onDecide(PluginWebsitesController.allow.url(), {
            plugin: row.plugin,
            kind: row.kind,
            host: row.host,
        });
    const button = (
        text: string,
        test: string,
        onClick: () => void,
    ): ReactNode => (
        <Button
            type="button"
            variant="neutral"
            size="sm"
            disabled={busy}
            data-test={test}
            onClick={onClick}
        >
            {text}
            <span className="sr-only"> {label}</span>
        </Button>
    );

    return (
        <li
            aria-label={label}
            className="bg-surface-2 grid gap-2 rounded-lg p-4"
            data-test="site-code-website"
        >
            <div className="flex flex-wrap items-center gap-3">
                <code className="text-body text-ink font-mono font-semibold break-all">
                    {row.host}
                </code>
                <StatusPill tone="neutral" flat>
                    {websiteKind(row.kind)}
                </StatusPill>
                {row.state === 'waiting' && (
                    <StatusPill tone="warn">{__('Waiting')}</StatusPill>
                )}
                {row.state === 'allowed' && (
                    <StatusPill tone="ok">{__('Allowed')}</StatusPill>
                )}
                {row.state === 'refused' && (
                    <StatusPill tone="danger">{__('Refused')}</StatusPill>
                )}
                <StatusPill tone="neutral" flat>
                    {__('For :plugin', { plugin: row.pluginName })}
                </StatusPill>
                {!locked && (
                    <div className="flex flex-wrap items-center gap-2 sm:ms-auto">
                        {row.state === 'allowed' &&
                            button(
                                __('Remove'),
                                'site-code-website-remove',
                                () =>
                                    onDecide(
                                        PluginWebsitesController.remove.url({
                                            website: row.id,
                                        }),
                                    ),
                            )}
                        {row.state !== 'allowed' &&
                            button(
                                __('Allow'),
                                'site-code-website-allow',
                                allow,
                            )}
                        {row.state === 'waiting' &&
                            button(
                                __('Refuse'),
                                'site-code-website-refuse',
                                () =>
                                    onDecide(
                                        PluginWebsitesController.refuse.url({
                                            website: row.id,
                                        }),
                                    ),
                            )}
                    </div>
                )}
            </div>
            <p className="text-small text-ink-3">
                {said}
                {row.place !== null &&
                    ` ${__('Entered under :place.', { place: row.place })}`}
                {row.note !== null && ` ${row.note}`}
            </p>
        </li>
    );
}

/** ads.txt (not drawn in v10): what /ads.txt answers, as text or a redirect. */
function AdsTxtPanel({
    adsTxt,
    adsTxtMode,
    adsTxtRedirect,
    adsTxtVersion,
}: Pick<Props, 'adsTxt' | 'adsTxtMode' | 'adsTxtRedirect' | 'adsTxtVersion'>) {
    const [mode, setMode] = useState<'text' | 'redirect'>(adsTxtMode);

    useEffect(() => {
        setMode(adsTxtMode);
    }, [adsTxtMode]);

    return (
        <SettingsPanel
            as="section"
            title={__('ads.txt')}
            description={__(
                'Shown at /ads.txt for advertising buyers. Leave empty for a 404, or send them to another host’s file.',
            )}
        >
            <Form
                {...SiteCodeController.updateAdsTxt.form()}
                options={{ preserveScroll: true }}
                className="grid gap-3"
            >
                {({ processing, errors }) => (
                    <>
                        <input
                            type="hidden"
                            name="expected_version"
                            value={adsTxtVersion}
                        />
                        <input type="hidden" name="ads_txt_mode" value={mode} />
                        <RadioGroup
                            value={mode}
                            onValueChange={(next) =>
                                setMode(
                                    next === 'redirect' ? 'redirect' : 'text',
                                )
                            }
                            className="grid gap-2"
                            aria-label={__('ads.txt')}
                            aria-describedby="site-code-ads-txt-mode-error"
                        >
                            <RadioGroupChoice
                                id="site-code-ads-txt-mode-text"
                                value="text"
                                label={__('Text')}
                                data-test="site-code-ads-txt-mode-text"
                            />
                            <RadioGroupChoice
                                id="site-code-ads-txt-mode-redirect"
                                value="redirect"
                                label={__('Send to another address')}
                                data-test="site-code-ads-txt-mode-redirect"
                            />
                        </RadioGroup>
                        <InputError
                            id="site-code-ads-txt-mode-error"
                            message={errors.ads_txt_mode}
                        />
                        {mode === 'text' ? (
                            <>
                                <input
                                    type="hidden"
                                    name="ads_txt_redirect"
                                    value={adsTxtRedirect}
                                />
                                <Label htmlFor="site-code-ads-txt">
                                    {__('ads.txt')}
                                </Label>
                                <Textarea
                                    id="site-code-ads-txt"
                                    name="ads_txt"
                                    rows={6}
                                    spellCheck={false}
                                    defaultValue={adsTxt}
                                    data-test="site-code-ads-txt"
                                    aria-describedby="site-code-ads-txt-hint site-code-ads-txt-error"
                                    className="font-mono"
                                />
                                <p
                                    id="site-code-ads-txt-hint"
                                    className="text-ink-2 text-small"
                                >
                                    {__(
                                        'One record a line, as the ads.txt specification asks.',
                                    )}
                                </p>
                                <InputError
                                    id="site-code-ads-txt-error"
                                    message={
                                        errors.ads_txt ??
                                        errors.expected_version
                                    }
                                />
                            </>
                        ) : (
                            <>
                                <input
                                    type="hidden"
                                    name="ads_txt"
                                    value={adsTxt}
                                />
                                <Label htmlFor="site-code-ads-txt-redirect">
                                    {__('Address')}
                                </Label>
                                <Input
                                    id="site-code-ads-txt-redirect"
                                    name="ads_txt_redirect"
                                    type="url"
                                    inputMode="url"
                                    spellCheck={false}
                                    defaultValue={adsTxtRedirect}
                                    data-test="site-code-ads-txt-redirect"
                                    aria-describedby="site-code-ads-txt-redirect-hint site-code-ads-txt-redirect-error"
                                    className="font-mono"
                                />
                                <p
                                    id="site-code-ads-txt-redirect-hint"
                                    className="text-ink-2 text-small"
                                >
                                    {__(
                                        'A full https address on another host. /ads.txt answers with a permanent redirect there.',
                                    )}
                                </p>
                                <InputError
                                    id="site-code-ads-txt-redirect-error"
                                    message={
                                        errors.ads_txt_redirect ??
                                        errors.expected_version
                                    }
                                />
                            </>
                        )}
                        <div>
                            <Button
                                type="submit"
                                variant="neutral"
                                disabled={processing}
                                data-test="site-code-ads-txt-save"
                            >
                                {__('Save ads.txt')}
                            </Button>
                        </div>
                    </>
                )}
            </Form>
        </SettingsPanel>
    );
}

/**
 * Settings › Site code (I-863 to I-866): the code on every page, each entry
 * a card with its place, switched on or off, edited in a sheet, deleted
 * after a confirmation; the scripts plugins asked to keep, approved,
 * refused or revoked here; and the changes, one line each. Read-only while
 * the host disallows site code.
 */
export default function SiteCodeSettings({
    locked,
    siteTimezone,
    places,
    changes,
    pluginScripts,
    pluginWebsites,
    adsTxt,
    adsTxtMode,
    adsTxtRedirect,
    adsTxtVersion,
}: Props) {
    const [editing, setEditing] = useState<Editing>(null);
    const opener = useRef<HTMLElement | null>(null);
    const decision = useScriptDecision();
    const websiteDecision = useWebsiteDecision();
    const entries = places.flatMap((place) =>
        place.entries.map((entry) => ({ entry, chip: place.chip })),
    );
    const open = (next: Editing, from: HTMLElement) => {
        opener.current = from;
        setEditing(next);
    };
    const addButton = (
        <Button
            type="button"
            variant="neutral"
            data-test="site-code-add"
            onClick={(event) => open('new', event.currentTarget)}
        >
            {__('Add code to every page')}
        </Button>
    );

    setLayoutProps({
        breadcrumbs: [
            { title: __('Settings'), href: settingsIndex() },
            { title: __('Site code'), href: SiteCodeController.show.url() },
        ],
    });

    return (
        <SettingsPage
            title={__('Site code')}
            description={__(
                'Code added to every public page, such as analytics. To show something from another site in one item, add an Embed card to that item instead.',
            )}
        >
            <Head title={__('Site code settings')} />

            <div className="grid gap-4">
                {locked ? (
                    <Notice
                        tone="danger"
                        role="status"
                        data-test="site-code-notice"
                    >
                        <p>
                            <strong className="font-semibold">
                                {__('The host has switched site code off.')}
                            </strong>{' '}
                            {__(
                                'None of the code below is added to any page, and none of it can be changed here. It’s kept as it was, for when the host allows site code again.',
                            )}
                        </p>
                    </Notice>
                ) : (
                    <Notice tone="warn" data-test="site-code-notice">
                        <p>
                            <strong className="font-semibold">
                                {__(
                                    'Code here runs in every reader’s browser.',
                                )}
                            </strong>{' '}
                            {__(
                                'It runs in yours too when you view the site, and in everyone’s who’s signed in. Add only code you trust. Saving asks for your password, and every change is logged, with what it was before.',
                            )}
                        </p>
                    </Notice>
                )}

                <SettingsPanel
                    as="section"
                    title={__('Code on every page')}
                    description={__(
                        'Each entry says where on the page it goes, and can be switched off without losing it.',
                    )}
                >
                    {entries.length === 0 ? (
                        <EmptyState
                            kind="nothing-yet"
                            title={__('No code added yet')}
                            description={__(
                                'Analytics, chat widgets and ad tags go here. Each entry says where on the page it goes.',
                            )}
                            action={locked ? undefined : addButton}
                        />
                    ) : (
                        <>
                            <div className="grid gap-4">
                                {entries.map(({ entry, chip }) => (
                                    <EntryCard
                                        key={entry.id}
                                        entry={entry}
                                        chip={chip}
                                        locked={locked}
                                        siteTimezone={siteTimezone}
                                        onEdit={(next) =>
                                            open(
                                                next,
                                                document.activeElement as HTMLElement,
                                            )
                                        }
                                    />
                                ))}
                            </div>
                            {!locked && <div>{addButton}</div>}
                        </>
                    )}
                </SettingsPanel>

                <SettingsPanel
                    as="section"
                    title={__('Scripts from plugins')}
                    description={__(
                        'Inline scripts a plugin asked to put on pages. None runs until someone who may change site code approves it.',
                    )}
                >
                    {pluginScripts.length === 0 ? (
                        <p className="text-body text-ink-2">
                            {__(
                                'No scripts from plugins. When a plugin asks to put an inline script on pages, it waits here for approval.',
                            )}
                        </p>
                    ) : (
                        <div className="grid gap-4">
                            {pluginScripts.map((script) => (
                                <ScriptCard
                                    key={script.id}
                                    script={script}
                                    locked={locked}
                                    siteTimezone={siteTimezone}
                                    busy={decision.busy}
                                    onDecide={decision.decide}
                                />
                            ))}
                        </div>
                    )}
                </SettingsPanel>

                <SettingsPanel
                    as="section"
                    title={__('Websites for ads and plugins')}
                    description={__(
                        'The outside websites a plugin’s ads and markup may load from. A plugin can only suggest one; nothing loads from it until someone who may change site code allows it, here or under the ad’s code.',
                    )}
                >
                    {pluginWebsites.length === 0 ? (
                        <p className="text-body text-ink-2">
                            {__(
                                'No websites for plugins yet. When a plugin’s markup or a plugin suggests one, it waits here.',
                            )}
                        </p>
                    ) : (
                        <ul
                            className="grid gap-3"
                            data-test="site-code-websites"
                        >
                            {pluginWebsites.map((row) => (
                                <WebsiteLine
                                    key={row.id}
                                    row={row}
                                    locked={locked}
                                    siteTimezone={siteTimezone}
                                    busy={websiteDecision.busy}
                                    onDecide={websiteDecision.decide}
                                />
                            ))}
                        </ul>
                    )}
                </SettingsPanel>

                <AdsTxtPanel
                    adsTxt={adsTxt}
                    adsTxtMode={adsTxtMode}
                    adsTxtRedirect={adsTxtRedirect}
                    adsTxtVersion={adsTxtVersion}
                />

                <SettingsPanel
                    as="section"
                    title={__('Changes')}
                    description={__(
                        'Newest first. The security log keeps each one for a year.',
                    )}
                >
                    {changes.length === 0 ? (
                        <p className="text-body text-ink-2">
                            {__('No changes yet.')}
                        </p>
                    ) : (
                        <ul className="grid gap-3">
                            {changes.map((change) => (
                                <ChangeLine
                                    key={change.id}
                                    change={change}
                                    siteTimezone={siteTimezone}
                                />
                            ))}
                        </ul>
                    )}
                </SettingsPanel>
            </div>

            <Sheet
                open={editing !== null}
                onOpenChange={(next) => !next && setEditing(null)}
            >
                <ResponsiveSheetContent
                    side="right"
                    style={{ '--sheet-w': '560px' } as CSSProperties}
                    onCloseAutoFocus={(event) => {
                        if (opener.current?.isConnected) {
                            event.preventDefault();
                            opener.current.focus();
                        }
                    }}
                >
                    <SheetHeader>
                        <SheetTitle>
                            {editing === null || editing === 'new'
                                ? __('Add code to every page')
                                : __('Edit “:name”', { name: editing.name })}
                        </SheetTitle>
                        <SheetDescription>
                            {__(
                                'Name it, choose where it goes, and paste the code.',
                            )}
                        </SheetDescription>
                    </SheetHeader>
                    <ScrollArea className="flex-1">
                        {editing !== null && (
                            <CodeForm
                                key={editing === 'new' ? 'new' : editing.id}
                                entry={editing === 'new' ? null : editing}
                                places={places}
                                onClose={() => setEditing(null)}
                            />
                        )}
                    </ScrollArea>
                </ResponsiveSheetContent>
            </Sheet>

            {decision.password}
            {websiteDecision.password}
        </SettingsPage>
    );
}
