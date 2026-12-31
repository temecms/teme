import { Head, router, setLayoutProps } from '@inertiajs/react';
import { Ellipsis } from 'lucide-react';
import { useState } from 'react';
import ConnectedAccountsController from '@/actions/App/Http/Admin/Settings/ConnectedAccountsController';
import { ConfirmAction } from '@/components/confirm-action';
import { refusalLine, send } from '@/components/editor/editor-http';
import { SettingsPanel } from '@/components/fields/settings-panel';
import { showToast } from '@/components/flash-toast';
import { DataTable } from '@/components/list/data-table';
import type { Column } from '@/components/list/data-table';
import { EmptyState } from '@/components/list/empty-state';
import { LongText } from '@/components/list/long-text';
import { FreshPasswordInline } from '@/components/patterns/fresh-password';
import { ResponsiveSheetContent } from '@/components/patterns/responsive-sheet';
import { SettingsPage } from '@/components/patterns/settings-page';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Field } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Notice } from '@/components/ui/notice';
import { SelectField } from '@/components/ui/select-field';
import {
    Sheet,
    SheetDescription,
    SheetFooter,
    SheetBody,
    SheetClose,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { StatusPill } from '@/components/ui/status-pill';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { formatDate, formatDateTime } from '@/lib/dates';
import { __ } from '@/lib/i18n';
import { index as settingsIndex } from '@/routes/settings';

type Use = { label: string; why: string };

/** One connected account as the table draws it: never a key. */
type Account = {
    id: string;
    provider: string;
    network: string;
    label: string;
    handle: string;
    initial: string;
    state: 'connected' | 'reconnect' | 'revoked';
    usedBy: Use[];
    connectedAt: string;
    connectedBy: string;
    lastUsedAt: string | null;
};

type Provider = {
    key: string;
    name: string;
    serverField: boolean;
    registersItself: boolean;
    keysSet: boolean;
    uses: { code: string; label: string; why: string }[];
};

type AppServer = {
    provider: string;
    server: string;
    registeredAt: string;
    inUse: boolean;
};

type Props = {
    accounts: Account[];
    counts: { all: number; working: number; attention: number };
    providers: Provider[];
    appServers: AppServer[];
    callback: string;
};

type Tab = 'all' | 'working' | 'attention';

/** An account's state in a word and a colour. */
function State({ account }: { account: Account }) {
    if (account.state === 'connected') {
        return <StatusPill tone="ok">{__('Working')}</StatusPill>;
    }

    if (account.state === 'reconnect') {
        return <StatusPill tone="warn">{__('Sign in again')}</StatusPill>;
    }

    return <StatusPill tone="neutral">{__('Revoked')}</StatusPill>;
}

/** The plugins that use an account: the first two as pills, then how many more. */
function UsedBy({ uses }: { uses: Use[] }) {
    if (uses.length === 0) {
        return <span className="text-small text-ink-3">{__('No plugin')}</span>;
    }

    return (
        <span className="flex flex-wrap items-center gap-1">
            {uses.slice(0, 2).map((use) => (
                <StatusPill key={use.label} tone="neutral">
                    {use.label}
                </StatusPill>
            ))}
            {uses.length > 2 && (
                <span className="text-small text-ink-3">
                    {__('+:count', { count: String(uses.length - 2) })}
                </span>
            )}
        </span>
    );
}

/** Pick a network, name the server when it needs one, then go to the service. */
function ConnectSheet({
    open,
    onOpenChange,
    providers,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    providers: Provider[];
}) {
    const [key, setKey] = useState(providers[0]?.key ?? '');
    const [server, setServer] = useState('');
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const provider = providers.find((item) => item.key === key);

    const go = () => {
        if (provider === undefined) {
            return;
        }

        setBusy(true);
        setErrors({});
        router.post(
            ConnectedAccountsController.connect.url(),
            {
                provider: provider.key,
                server: provider.serverField ? server : null,
            },
            {
                onError: (found) => setErrors(found),
                onFinish: () => setBusy(false),
            },
        );
    };

    return (
        <Sheet guard open={open} onOpenChange={onOpenChange}>
            <ResponsiveSheetContent data-test="accounts-connect-sheet">
                <SheetHeader>
                    <SheetTitle>{__('Connect an account')}</SheetTitle>
                    <SheetDescription>
                        {__(
                            'You sign in on the other service. Teme keeps the access key and never shows it.',
                        )}
                    </SheetDescription>
                </SheetHeader>
                <SheetBody>
                    <Field
                        htmlFor="accounts-network"
                        label={__('Network')}
                        error={errors.provider}
                    >
                        <SelectField
                            id="accounts-network"
                            value={key}
                            onValueChange={setKey}
                            options={providers.map((item) => ({
                                value: item.key,
                                label: item.name,
                            }))}
                        />
                    </Field>
                    {provider?.serverField && (
                        <Field
                            htmlFor="accounts-server"
                            label={__('Server')}
                            help={__(
                                'The server your account is on, such as mastodon.social.',
                            )}
                            error={errors.server}
                        >
                            <Input
                                id="accounts-server"
                                value={server}
                                placeholder={__('mastodon.social')}
                                autoComplete="off"
                                spellCheck={false}
                                onChange={(event) =>
                                    setServer(event.target.value)
                                }
                            />
                        </Field>
                    )}
                    {provider !== undefined && !provider.keysSet && (
                        <Notice tone="warn">
                            <p>
                                {__(
                                    'Set the app keys for :network under App keys first.',
                                    { network: provider.name },
                                )}
                            </p>
                        </Notice>
                    )}
                    {provider !== undefined && (
                        <section className="grid gap-2">
                            <h3 className="text-body text-ink font-medium">
                                {__('What plugins using :network may do', {
                                    network: provider.name,
                                })}
                            </h3>
                            {provider.uses.length === 0 ? (
                                <p className="text-small text-ink-3">
                                    {__(
                                        'No plugin uses :network accounts yet.',
                                        {
                                            network: provider.name,
                                        },
                                    )}
                                </p>
                            ) : (
                                <ul className="grid gap-1">
                                    {provider.uses.map((use) => (
                                        <li
                                            key={use.code}
                                            className="text-small text-ink-2"
                                        >
                                            <strong className="text-ink font-medium">
                                                {use.label}
                                            </strong>
                                            {': '}
                                            {use.why}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>
                    )}
                </SheetBody>
                <SheetFooter>
                    <SheetClose asChild>
                        <Button type="button" variant="ghost">
                            {__('Cancel')}
                        </Button>
                    </SheetClose>
                    <Button
                        type="button"
                        loading={busy}
                        disabled={provider === undefined || !provider.keysSet}
                        onClick={go}
                        data-test="accounts-go"
                    >
                        {__('Go to :network', {
                            network: provider?.name ?? '',
                        })}
                    </Button>
                </SheetFooter>
            </ResponsiveSheetContent>
        </Sheet>
    );
}

/** Who connected it, when, when it was last used and which plugins may use it. */
function DetailsSheet({
    account,
    onClose,
}: {
    account: Account | null;
    onClose: () => void;
}) {
    return (
        <Sheet
            open={account !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <ResponsiveSheetContent data-test="accounts-details-sheet">
                {account !== null && (
                    <>
                        <SheetHeader>
                            <SheetTitle>{account.label}</SheetTitle>
                            <SheetDescription>
                                {account.handle} · {account.network}
                            </SheetDescription>
                        </SheetHeader>
                        <SheetBody label={__('Account details')}>
                            <dl className="text-small grid gap-3">
                                <div>
                                    <dt className="text-ink-3">
                                        {__('Status')}
                                    </dt>
                                    <dd>
                                        <State account={account} />
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-ink-3">
                                        {__('Connected')}
                                    </dt>
                                    <dd className="text-ink">
                                        {formatDateTime(account.connectedAt)}
                                        {account.connectedBy !== '' &&
                                            ` ${__('by :person', { person: account.connectedBy })}`}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-ink-3">
                                        {__('Last used')}
                                    </dt>
                                    <dd className="text-ink">
                                        {account.lastUsedAt === null
                                            ? __('Not used yet')
                                            : formatDateTime(
                                                  account.lastUsedAt,
                                              )}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-ink-3">
                                        {__('Plugins that may use it')}
                                    </dt>
                                    <dd>
                                        {account.usedBy.length === 0 ? (
                                            <span className="text-ink-3">
                                                {__('No plugin')}
                                            </span>
                                        ) : (
                                            <ul className="grid gap-1">
                                                {account.usedBy.map((use) => (
                                                    <li key={use.label}>
                                                        <strong className="font-medium">
                                                            {use.label}
                                                        </strong>
                                                        {': '}
                                                        {use.why}
                                                    </li>
                                                ))}
                                            </ul>
                                        )}
                                    </dd>
                                </div>
                            </dl>
                        </SheetBody>
                    </>
                )}
            </ResponsiveSheetContent>
        </Sheet>
    );
}

/** A provider Teme registers its own app on: the servers it has, each forgettable while no account uses it. */
function RegisteredApps({
    provider,
    appServers,
}: {
    provider: Provider;
    appServers: AppServer[];
}) {
    const mine = appServers.filter((row) => row.provider === provider.key);

    return (
        <SettingsPanel
            as="section"
            id={`accounts-keys-${provider.key}`}
            title={provider.name}
            description={__(
                'Registered automatically on each server. Teme makes its app on a server the first time an account connects there, so there is nothing to enter.',
            )}
        >
            {mine.length === 0 ? (
                <p className="text-small text-ink-3">{__('No server yet.')}</p>
            ) : (
                <ul className="grid gap-2">
                    {mine.map((row) => (
                        <li
                            key={row.server}
                            className="flex flex-wrap items-center justify-between gap-2"
                        >
                            <span className="text-body text-ink">
                                {row.server}
                                <span className="text-small text-ink-3 ps-2">
                                    {formatDate(row.registeredAt)}
                                </span>
                            </span>
                            {row.inUse ? (
                                <span className="text-small text-ink-3">
                                    {__('An account uses it')}
                                </span>
                            ) : (
                                <Button
                                    type="button"
                                    variant="secondary"
                                    size="sm"
                                    data-test={`accounts-forget-${row.server}`}
                                    onClick={() =>
                                        router.delete(
                                            ConnectedAccountsController.forget.url(
                                                {
                                                    provider: row.provider,
                                                    server: row.server,
                                                },
                                            ),
                                        )
                                    }
                                >
                                    {__('Forget')}
                                </Button>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </SettingsPanel>
    );
}

/** One provider's app keys: write-only, shown as Set or Replace. */
function AppKeys({
    provider,
    callback,
}: {
    provider: Provider;
    callback: string;
}) {
    const [editing, setEditing] = useState(false);
    const [clientId, setClientId] = useState('');
    const [secret, setSecret] = useState('');
    const [busy, setBusy] = useState(false);
    const [asking, setAsking] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    const save = async () => {
        setBusy(true);
        setErrors({});

        try {
            const reply = await send(
                ConnectedAccountsController.keys({ provider: provider.key }),
                { client_id: clientId, client_secret: secret },
            );

            if (reply.status === 423) {
                setAsking(true);

                return;
            }

            if (reply.status === 422) {
                const found = (reply.body.errors ?? {}) as Record<
                    string,
                    string[]
                >;
                setErrors(
                    Object.fromEntries(
                        Object.entries(found).map(([name, lines]) => [
                            name,
                            lines[0],
                        ]),
                    ),
                );

                return;
            }

            if (reply.status === 200) {
                setAsking(false);
                setEditing(false);
                setClientId('');
                setSecret('');
                router.reload({ only: ['providers'] });

                return;
            }

            // A server that failed says nothing by itself (issue 1642).
            showToast({
                type: 'error',
                message: refusalLine(
                    reply,
                    __('The keys could not be saved. Try again.'),
                ),
            });
        } catch {
            showToast({
                type: 'error',
                message: __(
                    'Teme couldn’t reach the server. Check your connection, then try again.',
                ),
            });
        } finally {
            setBusy(false);
        }
    };

    return (
        <SettingsPanel
            as="section"
            id={`accounts-keys-${provider.key}`}
            title={provider.name}
            description={__(
                'Make an app on :network, give it this redirect address, then enter its client id and secret here. They are kept encrypted and never shown again.',
                { network: provider.name },
            )}
        >
            <div className="grid gap-3">
                <p className="text-small text-ink-2">
                    {__('Redirect address')}
                    {': '}
                    <code className="text-ink break-all">{callback}</code>
                </p>
                <div className="flex flex-wrap items-center gap-2">
                    {provider.keysSet ? (
                        <StatusPill tone="ok">{__('Set')}</StatusPill>
                    ) : (
                        <StatusPill tone="warn">{__('Not set')}</StatusPill>
                    )}
                    {!editing && (
                        <Button
                            type="button"
                            variant="secondary"
                            size="sm"
                            onClick={() => setEditing(true)}
                            data-test={`accounts-keys-open-${provider.key}`}
                        >
                            {provider.keysSet ? __('Replace') : __('Set')}
                        </Button>
                    )}
                </div>
                {editing && (
                    <div className="grid gap-3">
                        <Field
                            htmlFor={`accounts-client-id-${provider.key}`}
                            label={__('Client id')}
                            error={errors.client_id}
                        >
                            <Input
                                id={`accounts-client-id-${provider.key}`}
                                value={clientId}
                                autoComplete="off"
                                spellCheck={false}
                                onChange={(event) =>
                                    setClientId(event.target.value)
                                }
                            />
                        </Field>
                        <Field
                            htmlFor={`accounts-client-secret-${provider.key}`}
                            label={__('Client secret')}
                            error={errors.client_secret}
                        >
                            <Input
                                id={`accounts-client-secret-${provider.key}`}
                                type="password"
                                value={secret}
                                autoComplete="off"
                                spellCheck={false}
                                className="font-mono"
                                onChange={(event) =>
                                    setSecret(event.target.value)
                                }
                            />
                        </Field>
                        {asking && (
                            <FreshPasswordInline
                                open={asking}
                                onOpenChange={setAsking}
                                title={__('Confirm your password')}
                                text={__(
                                    'Type your password to carry on. What you typed stays here.',
                                )}
                                onConfirmed={() => void save()}
                            />
                        )}
                        <div className="flex gap-2">
                            <Button
                                type="button"
                                loading={busy}
                                onClick={() => void save()}
                                data-test={`accounts-keys-save-${provider.key}`}
                            >
                                {__('Save keys')}
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={() => {
                                    setEditing(false);
                                    setSecret('');
                                    setClientId('');
                                    setErrors({});
                                }}
                            >
                                {__('Cancel')}
                            </Button>
                        </div>
                    </div>
                )}
            </div>
        </SettingsPanel>
    );
}

/** What stops working when an account is disconnected, and what stays. */
function disconnectWords(account: Account): string {
    const stops =
        account.usedBy.length === 0
            ? __('No plugin uses it, so nothing stops working.')
            : __('These stop working with it: :uses.', {
                  uses: account.usedBy
                      .map((use) => `${use.label} (${use.why})`)
                      .join('; '),
              });

    return `${stops} ${__('What they already posted stays where it is, and you can connect the account again later.')}`;
}

export default function ConnectedAccounts(props: Props) {
    setLayoutProps({
        breadcrumbs: [
            { title: __('Settings'), href: settingsIndex() },
            {
                title: __('Connected accounts'),
                href: ConnectedAccountsController.show(),
            },
        ],
    });

    const [tab, setTab] = useState<Tab>('all');
    const [connecting, setConnecting] = useState(false);
    const [details, setDetails] = useState<Account | null>(null);
    const [leaving, setLeaving] = useState<Account | null>(null);

    const shown = props.accounts.filter((account) =>
        tab === 'all'
            ? true
            : tab === 'working'
              ? account.state === 'connected'
              : account.state === 'reconnect',
    );

    const columns: Column<Account>[] = [
        {
            id: 'account',
            owner: 'core',
            header: __('Account'),
            minWidth: 240,
            cell: (row) => (
                <span className="flex items-center gap-3">
                    <Avatar>
                        <AvatarFallback>{row.initial}</AvatarFallback>
                    </Avatar>
                    <span className="grid min-w-0 grid-cols-1">
                        <LongText className="text-ink font-medium">
                            {row.label}
                        </LongText>
                        <LongText className="text-small text-ink-3">
                            {row.handle}
                        </LongText>
                    </span>
                </span>
            ),
        },
        {
            id: 'network',
            owner: 'core',
            header: __('Network'),
            cell: (row) => row.network,
        },
        {
            id: 'used-by',
            owner: 'core',
            header: __('Used by'),
            cell: (row) => <UsedBy uses={row.usedBy} />,
        },
        {
            id: 'connected',
            owner: 'core',
            header: __('Connected'),
            cell: (row) => (
                <span className="grid">
                    <span>{formatDate(row.connectedAt)}</span>
                    {row.connectedBy !== '' && (
                        <span className="text-small text-ink-3">
                            {__('by :person', { person: row.connectedBy })}
                        </span>
                    )}
                </span>
            ),
        },
        {
            id: 'status',
            owner: 'core',
            header: __('Status'),
            holds: 'state',
            cell: (row) => <State account={row} />,
        },
        {
            id: 'more',
            owner: 'core',
            header: <span className="sr-only">{__('Actions')}</span>,
            holds: 'actions',
            cell: (row) => (
                <span className="flex items-center justify-end gap-1">
                    <Button
                        type="button"
                        variant="secondary"
                        size="sm"
                        data-test="account-reconnect"
                        onClick={() =>
                            router.post(
                                ConnectedAccountsController.reconnect.url({
                                    account: row.id,
                                }),
                            )
                        }
                    >
                        {__('Reconnect')}
                        <span className="sr-only"> {row.label}</span>
                    </Button>
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button
                                variant="ghost"
                                size="icon-sm"
                                aria-label={__('More actions for :account', {
                                    account: row.label,
                                })}
                                data-test="account-more"
                            >
                                <Ellipsis aria-hidden="true" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                            <DropdownMenuItem onSelect={() => setDetails(row)}>
                                {__('Details')}
                            </DropdownMenuItem>
                            {row.state !== 'revoked' && (
                                <DropdownMenuItem
                                    variant="destructive"
                                    onSelect={() => setLeaving(row)}
                                >
                                    {__('Disconnect…')}
                                </DropdownMenuItem>
                            )}
                        </DropdownMenuContent>
                    </DropdownMenu>
                </span>
            ),
        },
    ];

    return (
        <>
            <Head title={__('Connected accounts')} />

            <SettingsPage
                title={__('Connected accounts')}
                description={__(
                    'Accounts on other services that plugins post to or send through. Each plugin lists the ones it uses.',
                )}
                actions={
                    <Button
                        type="button"
                        onClick={() => setConnecting(true)}
                        data-test="accounts-connect"
                    >
                        {__('Connect an account')}
                    </Button>
                }
            >
                <div className="grid gap-6">
                    <Tabs
                        value={tab}
                        onValueChange={(value) => setTab(value as Tab)}
                    >
                        <TabsList aria-label={__('Connected accounts')}>
                            <TabsTrigger value="all" count={props.counts.all}>
                                {__('All')}
                            </TabsTrigger>
                            <TabsTrigger
                                value="working"
                                count={props.counts.working}
                            >
                                {__('Working')}
                            </TabsTrigger>
                            <TabsTrigger
                                value="attention"
                                count={props.counts.attention}
                            >
                                {__('Needs attention')}
                            </TabsTrigger>
                        </TabsList>
                        <DataTable
                            columns={columns}
                            rows={shown}
                            rowKey={(row) => row.id}
                            caption={__('Connected accounts')}
                            empty={
                                <EmptyState
                                    kind="nothing-yet"
                                    title={__('No accounts here')}
                                    description={__(
                                        'Connect an account so the plugins that post to other services have somewhere to post.',
                                    )}
                                />
                            }
                            footer={
                                <p className="text-small text-ink-3 px-4 py-3">
                                    {__(
                                        'Teme keeps each access key and never shows it. Connecting and disconnecting happen straight away.',
                                    )}
                                </p>
                            }
                        />
                    </Tabs>

                    <section
                        className="grid gap-3"
                        aria-labelledby="accounts-keys-heading"
                    >
                        <h2
                            id="accounts-keys-heading"
                            className="text-body text-ink font-semibold"
                        >
                            {__('App keys')}
                        </h2>
                        {props.providers.map((provider) =>
                            provider.registersItself ? (
                                <RegisteredApps
                                    key={provider.key}
                                    provider={provider}
                                    appServers={props.appServers}
                                />
                            ) : (
                                <AppKeys
                                    key={provider.key}
                                    provider={provider}
                                    callback={props.callback}
                                />
                            ),
                        )}
                    </section>
                </div>

                <ConnectSheet
                    open={connecting}
                    onOpenChange={setConnecting}
                    providers={props.providers}
                />
                <DetailsSheet
                    account={details}
                    onClose={() => setDetails(null)}
                />
                {leaving !== null && (
                    <ConfirmAction
                        open
                        onOpenChange={(open) => !open && setLeaving(null)}
                        title={__('Disconnect :account?', {
                            account: leaving.label,
                        })}
                        description={disconnectWords(leaving)}
                        confirmLabel={__('Disconnect')}
                        onConfirm={() => {
                            router.delete(
                                ConnectedAccountsController.destroy.url({
                                    account: leaving.id,
                                }),
                                { onFinish: () => setLeaving(null) },
                            );
                        }}
                    />
                )}
            </SettingsPage>
        </>
    );
}
