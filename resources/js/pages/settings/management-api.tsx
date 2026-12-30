import { Head, Link, router, setLayoutProps } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import ManagementApiController from '@/actions/App/Http/Admin/Settings/ManagementApiController';
import SearchAndSocialController from '@/actions/App/Http/Admin/Settings/SearchAndSocialController';
import { setOf } from '@/components/apps/access-chooser';
import type { AccessGroup, AccessSet } from '@/components/apps/access-chooser';
import { ConnectionSheet, recently } from '@/components/apps/connection-sheet';
import type { Connection } from '@/components/apps/connection-sheet';
import { CopyField } from '@/components/apps/copy-field';
import { CreateTokenDialog } from '@/components/apps/create-token-dialog';
import { SettingsField } from '@/components/fields/settings-field';
import { SettingsForm } from '@/components/fields/settings-form';
import { SettingsPanel } from '@/components/fields/settings-panel';
import InputError from '@/components/input-error';
import { SettingsPage } from '@/components/patterns/settings-page';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { Label } from '@/components/ui/label';
import { Notice } from '@/components/ui/notice';
import { StatusPill } from '@/components/ui/status-pill';
import { Switch } from '@/components/ui/switch';
import { __, __n } from '@/lib/i18n';
import { index as settingsIndex } from '@/routes/settings';
import type { FieldDefinition } from '@/types';

type AppsPageProps = {
    description: string;
    switch: FieldDefinition;
    limits: FieldDefinition[];
    values: Record<string, unknown>;
    version: number;
    address: string;
    endpoint: string;
    connections: Connection[];
    people: { value: string; label: string }[];
    sets: AccessSet[];
    groups: AccessGroup[];
};

/** One way of connecting: its heading, when to use it, and its steps. */
function Way({
    title,
    when,
    steps,
    children,
}: {
    title: string;
    when: string;
    steps: string[];
    children?: ReactNode;
}) {
    return (
        <section className="grid gap-2">
            <h3 className="text-body text-ink font-semibold">{title}</h3>
            <p className="text-body text-ink-2">{when}</p>
            <ol className="text-body text-ink grid list-decimal gap-1 ps-5">
                {steps.map((step) => (
                    <li key={step}>{step}</li>
                ))}
            </ol>
            {children}
        </section>
    );
}

/** What it may do in a few words: a ready set's name, or how many of the ticks. */
function inWords(
    connection: Connection,
    sets: AccessSet[],
    groups: AccessGroup[],
): string {
    if (connection.only !== null) {
        return connection.only.join('; ');
    }

    return (
        setOf(sets, connection.may)?.label ??
        __('Your own choice: :count of :all', {
            count: String(connection.may.length),
            all: String(
                groups.reduce((sum, group) => sum + group.ticks.length, 0),
            ),
        })
    );
}

/** One token or connected app in the list, with Open. */
function Row({
    connection,
    on,
    words,
    onOpen,
}: {
    connection: Connection;
    on: boolean;
    words: string;
    onOpen: () => void;
}) {
    return (
        <li
            data-test="connection"
            className="border-line flex items-center justify-between gap-3 border-b py-3 first:pt-0 last:border-b-0 last:pb-0 max-sm:items-start"
        >
            <div className="grid min-w-0 gap-0.5">
                <p className="text-body flex flex-wrap items-center gap-2">
                    <strong className="font-medium">{connection.name}</strong>
                    {!connection.live ? (
                        <StatusPill tone="warn">{__('Ended')}</StatusPill>
                    ) : on ? (
                        <StatusPill tone="ok">{__('Connected')}</StatusPill>
                    ) : (
                        <StatusPill tone="neutral">{__('Stopped')}</StatusPill>
                    )}
                </p>
                <p className="text-small text-ink-2">
                    {__(':what · as :person', {
                        what: words,
                        person: connection.person,
                    })}
                </p>
                <p className="text-small text-ink-2">
                    {connection.lastUsedAt === null
                        ? __('Not used yet')
                        : __('Last used: :when', {
                              when: recently(connection.lastUsedAt),
                          })}
                    {' · '}
                    {connection.changes === 0
                        ? __('no changes yet')
                        : __n(
                              ':count change|:count changes',
                              connection.changes,
                          )}
                </p>
            </div>
            <Button
                type="button"
                variant="outline"
                data-test="connection-open"
                onClick={onOpen}
            >
                {__('Open')}
                <span className="sr-only"> {connection.name}</span>
            </Button>
        </li>
    );
}

/**
 * Settings › Apps and AI assistants (issue 1880): the switch at the top,
 * acting at once (I-485); how to connect an app; what is connected, each
 * opened in a sheet; and the limits, saved by the save bar.
 */
export default function AppsAndAssistants(props: AppsPageProps) {
    const [switching, setSwitching] = useState(false);
    const [switchError, setSwitchError] = useState<string | undefined>();
    const [creating, setCreating] = useState(false);
    const [opened, setOpened] = useState<string | null>(null);
    const on = props.values[props.switch.key] === true;

    setLayoutProps({
        breadcrumbs: [
            { title: __('Settings'), href: settingsIndex() },
            {
                title: __('Apps and AI assistants'),
                href: ManagementApiController.show.url(),
            },
        ],
    });

    const flip = (next: boolean) => {
        router.put(
            ManagementApiController.update.url(),
            {
                values: { [props.switch.key]: next },
                expected_version: props.version,
            },
            {
                preserveScroll: true,
                onStart: () => setSwitching(true),
                onFinish: () => setSwitching(false),
                onError: (errors) => setSwitchError(Object.values(errors)[0]),
                onSuccess: () => setSwitchError(undefined),
            },
        );
    };

    return (
        <>
            <Head title={__('Apps and AI assistants')} />

            <SettingsPage
                title={__('Apps and AI assistants')}
                description={props.description}
            >
                <div className="grid gap-4">
                    <SettingsPanel
                        as="section"
                        id="management-api-switch"
                        title={__('Apps and AI assistants on this site')}
                    >
                        <div className="grid gap-1">
                            <div className="flex items-center gap-2">
                                <Switch
                                    id="field-management-api"
                                    checked={on}
                                    disabled={switching}
                                    onCheckedChange={flip}
                                    aria-describedby="field-management-api-hint field-management-api-error"
                                    data-test="management-api-switch"
                                />
                                <Label
                                    htmlFor="field-management-api"
                                    className="text-body text-ink"
                                >
                                    {props.switch.label}
                                </Label>
                            </div>
                            <p
                                id="field-management-api-hint"
                                className="text-caption text-ink-3"
                            >
                                {props.switch.description}
                            </p>
                            <InputError
                                id="field-management-api-error"
                                className="text-small"
                                message={switchError}
                            />
                        </div>
                    </SettingsPanel>

                    {!on && (
                        <Notice tone="info">
                            {__(
                                'Apps and AI assistants are off, so every one is refused. They work again, as before, when you switch this on.',
                            )}
                        </Notice>
                    )}

                    <SettingsPanel
                        as="section"
                        id="apps-connect"
                        title={__('Connect an app')}
                        description={__(
                            'Works with any app that supports MCP, the open standard for connecting AI apps.',
                        )}
                    >
                        <CopyField
                            id="mcp-address"
                            label={__('MCP server address')}
                            value={props.address}
                            test="mcp-address"
                        />
                        <Way
                            title={__('By signing in')}
                            when={__('No token needed.')}
                            steps={[
                                __(
                                    'In your app, add an MCP server and paste the address.',
                                ),
                                __(
                                    'This site opens. Choose what the app may do and press Allow.',
                                ),
                            ]}
                        />
                        <Way
                            title={__('With a token')}
                            when={__(
                                'For apps that ask for a token, and for scripts.',
                            )}
                            steps={[
                                __(
                                    'Press Create a token, name it and choose what it may do.',
                                ),
                                __('Copy the token. It’s shown only once.'),
                                __(
                                    'In your app, add an MCP server, paste the address, and paste the token where it asks for one.',
                                ),
                            ]}
                        >
                            <Button
                                type="button"
                                variant="secondary"
                                className="justify-self-start"
                                data-test="api-key-add"
                                onClick={() => setCreating(true)}
                            >
                                {__('Create a token')}
                            </Button>
                        </Way>
                    </SettingsPanel>

                    <SettingsPanel
                        as="section"
                        id="management-api-keys"
                        title={__('Connected')}
                        description={__(
                            'Open one to change what it may do, see what it did, or stop it.',
                        )}
                    >
                        {props.connections.length === 0 ? (
                            <p className="text-body text-ink-2">
                                {__('Nothing is connected yet.')}
                            </p>
                        ) : (
                            <ul data-test="connections">
                                {props.connections.map((connection) => (
                                    <Row
                                        key={connection.id}
                                        connection={connection}
                                        on={on}
                                        words={inWords(
                                            connection,
                                            props.sets,
                                            props.groups,
                                        )}
                                        onOpen={() => setOpened(connection.id)}
                                    />
                                ))}
                            </ul>
                        )}
                        <Collapsible>
                            <CollapsibleTrigger className="text-body text-accent-ink focus-visible:outline-ring group flex min-h-9 items-center gap-2 rounded-md font-medium focus-visible:outline-2">
                                <ChevronRight
                                    aria-hidden="true"
                                    className="size-4 shrink-0 transition-transform group-data-[state=open]:rotate-90"
                                />
                                {__('Using a token in a script')}
                            </CollapsibleTrigger>
                            <CollapsibleContent className="grid gap-3 pt-2">
                                <p className="text-body text-ink-2 wrap-anywhere">
                                    {__(
                                        'Programs send it with every request, to :address',
                                        { address: props.endpoint },
                                    )}
                                </p>
                                <pre
                                    tabIndex={0}
                                    aria-label={__('Example header')}
                                    className="bg-surface-3 text-small text-ink rounded-md p-3 font-mono break-words whitespace-pre-wrap"
                                >
                                    {__(
                                        'Authorization: Bearer teme_…your token…',
                                    )}
                                </pre>
                                <p className="text-small text-ink-2">
                                    {__(
                                        'The public read API, which needs no token, is switched on in',
                                    )}{' '}
                                    <Link
                                        href={SearchAndSocialController.show.url()}
                                        className="text-accent-ink underline"
                                    >
                                        {__('Search and social')}
                                    </Link>
                                    .
                                </p>
                            </CollapsibleContent>
                        </Collapsible>
                    </SettingsPanel>

                    <SettingsForm
                        action={ManagementApiController.update.form()}
                        saveTestId="management-api-save"
                        what={__(':page settings', {
                            page: __('Apps and AI assistants'),
                        })}
                    >
                        {({ errors }) => (
                            <>
                                <input
                                    type="hidden"
                                    name="expected_version"
                                    value={props.version}
                                />
                                <InputError
                                    id="expected-version-error"
                                    message={errors.expected_version}
                                />
                                <SettingsPanel
                                    title={__('Limits')}
                                    description={__(
                                        'An address that fails to sign in 30 times in a minute waits until the minute ends.',
                                    )}
                                >
                                    {props.limits.map((limit) => (
                                        <SettingsField
                                            key={limit.key}
                                            field={limit}
                                            value={props.values[limit.key]}
                                            error={
                                                errors[`values.${limit.key}`]
                                            }
                                        />
                                    ))}
                                </SettingsPanel>
                            </>
                        )}
                    </SettingsForm>
                </div>

                <CreateTokenDialog
                    open={creating}
                    onOpenChange={setCreating}
                    address={props.address}
                    people={props.people}
                    sets={props.sets}
                    groups={props.groups}
                />
                <ConnectionSheet
                    connection={
                        props.connections.find((one) => one.id === opened) ??
                        null
                    }
                    sets={props.sets}
                    groups={props.groups}
                    onClose={() => setOpened(null)}
                />
            </SettingsPage>
        </>
    );
}
