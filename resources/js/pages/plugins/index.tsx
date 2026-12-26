import { Head, Link, router, setLayoutProps } from '@inertiajs/react';
import { Ellipsis, Plug, Plus } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import PluginsController from '@/actions/App/Http/Admin/PluginsController';
import { useAsk } from '@/components/extensions/use-ask';
import { useInstaller } from '@/components/extensions/installer';
import { RequestsList } from '@/components/extensions/requests-list';
import { BulkBar } from '@/components/list/bulk-bar';
import { EmptyState } from '@/components/list/empty-state';
import { ListPage } from '@/components/patterns/list-page';
import { ResponsiveDialogContent } from '@/components/patterns/responsive-dialog';
import { AccessDialog, accessOf } from '@/components/plugins/access-dialog';
import { ConsentDialog } from '@/components/plugins/consent-dialog';
import { DetailsDialog } from '@/components/plugins/details-dialog';
import { ImportedBlockConversions } from '@/components/plugins/imported-block-conversions';
import { UninstallDialog } from '@/components/plugins/uninstall-dialog';
import { PluginRow } from '@/components/plugins/plugin-row';
import type { PluginVersions } from '@/components/plugins/update-line';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Notice } from '@/components/ui/notice';
import { Panel } from '@/components/ui/panel';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useSectionCrumb } from '@/lib/crumbs';
import { formatDateTime } from '@/lib/dates';
import { __ } from '@/lib/i18n';
import {
    add as addPlugin,
    index as pluginsIndex,
    slots as providerChoices,
} from '@/routes/plugins';
import type { PluginEnablePost, PluginRowPage, PluginsPage } from '@/types';

type PluginTab = 'all' | 'updates' | 'off' | 'attention';

/** The plugin views, then Install requests for someone who may install. */
type Tab = PluginTab | 'requests';

const OFF = ['not_enabled', 'disabled', 'disabled_on_server'];

/** A tab's label, looked up while the page draws, never where the module loads. */
function tabLabel(key: PluginTab): string {
    switch (key) {
        case 'all':
            return __('All');
        case 'updates':
            return __('Updates');
        case 'off':
            return __('Off');
        case 'attention':
            return __('Needs a look');
    }
}

/** The tab the address names: ?tab=requests opens Install requests, as Themes links to it. */
function firstTab(canInstall: boolean): Tab {
    if (!canInstall || typeof window === 'undefined') {
        return 'all';
    }

    const asked = new URLSearchParams(window.location.search).get('tab');

    return asked === 'requests' || asked === 'updates' ? asked : 'all';
}

/** How often the page reads itself again while the installer works, in milliseconds. */
const POLL_MS = 4000;

/**
 * Manage › Plugins (issue 1373): every plugin with what is wrong, a newer
 * version and what changed in it, on its own row; turned on through the
 * consent dialog when it asks for anything new, and off with one click;
 * several at once, or every one off to find a fault. Someone who may install
 * also adds, updates and uninstalls here (I-211).
 */
export default function Plugins({
    plugins,
    homes,
    settingHosts,
    aiSite,
    extensions,
    importedBlocks = [],
    tryParts = null,
}: PluginsPage) {
    const [tab, setTab] = useState<Tab>(() => firstTab(extensions !== null));
    const installer = useInstaller(
        extensions,
        'plugin',
        plugins
            .filter((plugin) => plugin.origin === 'extensions')
            .map((plugin) => ({
                package: plugin.name,
                version: plugin.version,
            })),
    );
    const {
        ask,
        busy: sending,
        password,
    } = useAsk(__('Changing what a plugin may do asks for your password.'));
    const [asking, setAsking] = useState<PluginRowPage | null>(null);
    const [details, setDetails] = useState<PluginRowPage | null>(null);
    const [reading, setReading] = useState(false);
    const [uninstalling, setUninstalling] = useState<PluginRowPage | null>(
        null,
    );
    const [uninstalled, setUninstalled] = useState<string[]>([]);
    const [selected, setSelected] = useState<string[]>([]);
    const [turningAllOff, setTurningAllOff] = useState(false);
    /** Turning it off was refused because another enabled plugin needs it. */
    const [blocked, setBlocked] = useState<{
        plugin: PluginRowPage;
        dependents: PluginRowPage[];
    } | null>(null);
    /** The name of the plugin a change is being sent for. */
    const [working, setWorking] = useState<string | null>(null);
    /** The names in the last change that may ask for the password. */
    const [asked, setAsked] = useState<string[]>([]);
    // What opened a dialog, so closing it puts focus back there.
    const [opener, setOpener] = useState<HTMLElement | null>(null);

    const manageCrumb = useSectionCrumb('manage');
    const title = __('Plugins');

    setLayoutProps({
        breadcrumbs: [manageCrumb, { title, href: pluginsIndex() }],
    });

    // Closing a dialog gives focus back to the button that opened it.
    useEffect(() => {
        if (
            asking === null &&
            details === null &&
            uninstalling === null &&
            opener !== null
        ) {
            opener.focus();
        }
    }, [asking, details, uninstalling, opener]);

    // While the installer works or looks, the rows follow it.
    const busy =
        extensions !== null &&
        (Object.keys(extensions.active).length > 0 ||
            (extensions.checked.asked && extensions.installerPresent));

    useEffect(() => {
        if (!busy) {
            return;
        }

        const timer = window.setInterval(
            () => router.reload({ only: ['plugins', 'extensions'] }),
            POLL_MS,
        );

        return () => window.clearInterval(timer);
    }, [busy]);

    // An update asked for here that turns out to need a yes says so at once.
    const askedHere = useRef(new Set<string>());
    const waiting =
        extensions?.open?.status === 'waiting' ? extensions.open : null;
    const waitingPlugin =
        plugins.find((plugin) => plugin.name === waiting?.package) ?? null;

    useEffect(() => {
        if (
            waiting?.package &&
            accessOf(waiting) !== null &&
            askedHere.current.delete(waiting.package)
        ) {
            setReading(true);
        }
    }, [waiting]);

    const versionsOf = (plugin: PluginRowPage): PluginVersions => {
        const last = extensions?.requests.find(
            (request) => request.package === plugin.name,
        );

        return {
            update: extensions?.updates[plugin.name],
            active: extensions?.active[plugin.name],
            earlier: extensions?.earlier[plugin.name],
            failed: last?.status === 'failed' ? last : undefined,
            installerPresent: extensions?.installerPresent ?? false,
        };
    };

    const ready = plugins.filter((plugin) => {
        const { update, active } = versionsOf(plugin);

        return (
            update !== undefined &&
            update.blocked === null &&
            active === undefined
        );
    });
    const holds: Record<PluginTab, (plugin: PluginRowPage) => boolean> = {
        all: () => true,
        updates: (plugin) => {
            const { update, active } = versionsOf(plugin);

            return update?.blocked === null || active !== undefined;
        },
        off: (plugin) => OFF.includes(plugin.state),
        attention: (plugin) => plugin.needsAttention,
    };
    const tabs = (['all', 'updates', 'off', 'attention'] as const).filter(
        (key) => key !== 'updates' || extensions !== null,
    );

    /** Turns one on; what its dialog showed goes with it. */
    const enable = (plugin: PluginRowPage, inMenu?: boolean) => {
        setAsking(null);
        setAsked([plugin.name]);
        // The hosts its settings name now, as the dialog showed them (docs/plans/plugin-sockets-1.md, A2).
        const post: PluginEnablePost = {
            ...plugin.shown,
            settingHosts: settingHosts[plugin.name]?.hosts ?? [],
            ...(inMenu === undefined ? {} : { inMenu }),
        };
        ask({
            url: PluginsController.enable.url({ code: plugin.code }),
            data: post,
        });
    };

    const migrate = (plugin: PluginRowPage) => {
        setAsked([plugin.name]);
        ask({ url: PluginsController.migrate.url({ code: plugin.code }) });
    };

    const disable = (plugin: PluginRowPage) => {
        const dependents = plugins.filter(
            (row) => row.enabled && plugin.requiredBy.includes(row.label),
        );

        if (dependents.length > 0) {
            setBlocked({ plugin, dependents });

            return;
        }

        router.post(
            PluginsController.disable.url({ code: plugin.code }),
            {},
            {
                preserveScroll: true,
                onStart: () => setWorking(plugin.name),
                onFinish: () => setWorking(null),
            },
        );
    };

    /** Asks for versions of plugins, one after another. */
    const update = (versions: Record<string, string>) => {
        Object.keys(versions).forEach((name) => askedHere.current.add(name));
        setAsked(Object.keys(versions));
        ask({ url: PluginsController.update.url(), data: { versions } });
    };

    const updateAll = (rows: PluginRowPage[]) =>
        update(
            Object.fromEntries(
                rows.map((plugin) => [
                    plugin.name,
                    `^${extensions?.updates[plugin.name]?.latest}`,
                ]),
            ),
        );

    const showPlugin = (label: string) => {
        // Dependents may sit on another tab; All always holds them.
        if (tab !== 'all') {
            setTab('all');
        }

        requestAnimationFrame(() => {
            const row = plugins.find((plugin) => plugin.label === label);
            const code =
                row?.code === '' || row === undefined ? row?.name : row.code;
            const target =
                code === undefined
                    ? null
                    : document.querySelector<HTMLElement>(
                          `[data-test="plugin-${code}"]`,
                      );

            target?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            target?.querySelector<HTMLElement>('button, a')?.focus();
        });
    };

    const chosen = plugins.filter((plugin) => selected.includes(plugin.name));
    const chosenReady = chosen.filter((plugin) => ready.includes(plugin));
    const names = (rows: PluginRowPage[]) => rows.map((row) => row.name);
    const allOff =
        plugins.some((plugin) => plugin.offWithAll) &&
        !plugins.some((plugin) => plugin.enabled);

    return (
        <>
            <Head title={title} />

            <ListPage
                title={title}
                description={__('What your site can do beyond Teme itself.')}
                actions={
                    <>
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    data-test="plugins-more"
                                >
                                    <Ellipsis aria-hidden="true" />
                                    {__('More')}
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end">
                                {extensions !== null && extensions.folder && (
                                    <DropdownMenuItem
                                        data-test="plugins-check"
                                        disabled={extensions.checked.asked}
                                        onSelect={() =>
                                            router.post(
                                                PluginsController.check.url(),
                                                {},
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        {__('Check for updates now')}
                                    </DropdownMenuItem>
                                )}
                                <DropdownMenuItem asChild>
                                    <Link
                                        href={providerChoices.url()}
                                        data-test="plugins-slots"
                                    >
                                        {__('Provider choices')}
                                    </Link>
                                </DropdownMenuItem>
                                {tryParts != null && (
                                    <DropdownMenuItem asChild>
                                        <Link
                                            href={tryParts}
                                            data-test="plugins-try-parts"
                                        >
                                            {__('Try the parts')}
                                        </Link>
                                    </DropdownMenuItem>
                                )}
                                {plugins.some((plugin) => plugin.enabled) && (
                                    <>
                                        <DropdownMenuSeparator />
                                        <DropdownMenuItem
                                            data-test="plugins-all-off"
                                            onSelect={() =>
                                                setTurningAllOff(true)
                                            }
                                        >
                                            {__('Turn every plugin off')}
                                        </DropdownMenuItem>
                                    </>
                                )}
                            </DropdownMenuContent>
                        </DropdownMenu>
                        {extensions !== null && (
                            <Button asChild data-test="plugins-add">
                                <Link href={addPlugin.url()}>
                                    <Plus aria-hidden="true" />
                                    {__('Add plugin')}
                                </Link>
                            </Button>
                        )}
                    </>
                }
            >
                {allOff && (
                    <Notice
                        tone="warn"
                        role="status"
                        data-test="plugins-are-off"
                        title={__('Every plugin is off.')}
                        action={
                            <Button
                                type="button"
                                size="sm"
                                variant="neutral"
                                data-test="plugins-all-back"
                                onClick={() =>
                                    ask({
                                        url: PluginsController.switchAll.url(),
                                        data: { on: true },
                                    })
                                }
                            >
                                {__('Turn back on what was on')}
                            </Button>
                        }
                    >
                        {__(
                            'If the fault has gone, turn them on one at a time to find which one causes it.',
                        )}
                    </Notice>
                )}

                {extensions?.checked.error && (
                    <p role="status" className="text-small text-ink-2">
                        {extensions.checked.error}
                    </p>
                )}

                {plugins.length === 0 &&
                (extensions === null || extensions.requests.length === 0) ? (
                    <Panel data-test="plugins-empty">
                        <EmptyState
                            kind="nothing-yet"
                            icon={Plug}
                            title={__('No plugins yet')}
                            description={
                                extensions === null
                                    ? __(
                                          'Whoever runs the server adds a plugin to the site’s build. It then shows here, off.',
                                      )
                                    : __(
                                          'Add one with Add plugin. It shows here, off, until you turn it on.',
                                      )
                            }
                        />
                    </Panel>
                ) : (
                    <>
                        <ImportedBlockConversions rows={importedBlocks} />
                        <Tabs
                            value={tab}
                            onValueChange={(value) => {
                                setTab(value as Tab);
                                setSelected([]);
                            }}
                        >
                            <TabsList
                                aria-label={__('Plugins')}
                                className="flex-wrap"
                            >
                                {tabs.map((key) => (
                                    <TabsTrigger
                                        key={key}
                                        value={key}
                                        count={
                                            plugins.filter(holds[key]).length
                                        }
                                        data-test={`plugins-tab-${key}`}
                                    >
                                        {tabLabel(key)}
                                    </TabsTrigger>
                                ))}
                                {extensions !== null && (
                                    <TabsTrigger
                                        value="requests"
                                        count={extensions.requests.length}
                                        data-test="plugins-tab-requests"
                                    >
                                        {__('Install requests')}
                                    </TabsTrigger>
                                )}
                            </TabsList>

                            {chosen.length > 0 ? (
                                <BulkBar
                                    count={chosen.length}
                                    noun={{
                                        one: __('plugin'),
                                        many: __('plugins'),
                                    }}
                                    onClear={() => setSelected([])}
                                >
                                    {chosenReady.length > 0 && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="neutral"
                                            data-test="plugins-bulk-update"
                                            onClick={() => {
                                                updateAll(chosenReady);
                                                setSelected([]);
                                            }}
                                        >
                                            {__('Update')}
                                        </Button>
                                    )}
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="neutral"
                                        data-test="plugins-bulk-on"
                                        onClick={() => {
                                            ask({
                                                url: PluginsController.switchMethod.url(),
                                                data: {
                                                    names: names(chosen),
                                                    on: true,
                                                },
                                            });
                                            setSelected([]);
                                        }}
                                    >
                                        {__('Turn on')}
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="neutral"
                                        data-test="plugins-bulk-off"
                                        onClick={() => {
                                            ask({
                                                url: PluginsController.switchMethod.url(),
                                                data: {
                                                    names: names(chosen),
                                                    on: false,
                                                },
                                            });
                                            setSelected([]);
                                        }}
                                    >
                                        {__('Turn off')}
                                    </Button>
                                </BulkBar>
                            ) : (
                                ready.length > 1 &&
                                (tab === 'all' || tab === 'updates') && (
                                    <Notice
                                        tone="info"
                                        action={
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="neutral"
                                                data-test="plugins-update-all"
                                                onClick={() => updateAll(ready)}
                                            >
                                                {__('Update all')}
                                            </Button>
                                        }
                                    >
                                        {__(':count plugins have updates.', {
                                            count: ready.length,
                                        })}
                                    </Notice>
                                )
                            )}

                            {tabs.map((key) => {
                                const shown = plugins.filter(holds[key]);

                                return (
                                    <TabsContent key={key} value={key}>
                                        <Panel className="overflow-hidden p-0">
                                            {shown.length === 0 ? (
                                                <EmptyState
                                                    kind="nothing-yet"
                                                    title={
                                                        key === 'updates'
                                                            ? __(
                                                                  'Everything is up to date',
                                                              )
                                                            : __('Nothing here')
                                                    }
                                                    description={
                                                        key !== 'updates'
                                                            ? undefined
                                                            : extensions
                                                                    ?.checked.at
                                                              ? __(
                                                                    'Teme looks for new versions every day. Last looked :when.',
                                                                    {
                                                                        when: formatDateTime(
                                                                            extensions
                                                                                .checked
                                                                                .at,
                                                                        ),
                                                                    },
                                                                )
                                                              : __(
                                                                    'Teme looks for new versions of the plugins added here every day.',
                                                                )
                                                    }
                                                />
                                            ) : (
                                                <ul data-test="plugins-list">
                                                    {shown.map((plugin) => (
                                                        <PluginRow
                                                            home={
                                                                homes[
                                                                    plugin.code
                                                                ]
                                                            }
                                                            key={plugin.name}
                                                            plugin={plugin}
                                                            versions={versionsOf(
                                                                plugin,
                                                            )}
                                                            selected={selected.includes(
                                                                plugin.name,
                                                            )}
                                                            onSelect={(on) =>
                                                                setSelected(
                                                                    (now) =>
                                                                        on
                                                                            ? [
                                                                                  ...now,
                                                                                  plugin.name,
                                                                              ]
                                                                            : now.filter(
                                                                                  (
                                                                                      name,
                                                                                  ) =>
                                                                                      name !==
                                                                                      plugin.name,
                                                                              ),
                                                                )
                                                            }
                                                            onAsk={(
                                                                row,
                                                                button,
                                                            ) => {
                                                                // Agreed to before and nothing new: on at once.
                                                                if (
                                                                    row.agreedBefore &&
                                                                    !row.asksMore
                                                                ) {
                                                                    enable(row);

                                                                    return;
                                                                }

                                                                setOpener(
                                                                    button,
                                                                );
                                                                setAsking(row);
                                                            }}
                                                            onDisable={disable}
                                                            onDetails={(
                                                                row,
                                                                button,
                                                            ) => {
                                                                setOpener(
                                                                    button,
                                                                );
                                                                setDetails(row);
                                                            }}
                                                            onMigrate={migrate}
                                                            onChange={
                                                                extensions ===
                                                                null
                                                                    ? undefined
                                                                    : installer.openChange
                                                            }
                                                            onUninstall={(
                                                                row,
                                                                button,
                                                            ) => {
                                                                setOpener(
                                                                    button,
                                                                );
                                                                setUninstalling(
                                                                    row,
                                                                );
                                                            }}
                                                            onUpdate={(
                                                                constraint,
                                                            ) =>
                                                                update({
                                                                    [plugin.name]:
                                                                        constraint,
                                                                })
                                                            }
                                                            onRead={() =>
                                                                accessOf(
                                                                    waiting,
                                                                ) !== null
                                                                    ? setReading(
                                                                          true,
                                                                      )
                                                                    : waiting !==
                                                                          null &&
                                                                      installer.openRequest(
                                                                          waiting.id,
                                                                      )
                                                            }
                                                            onOpen={
                                                                installer.openRequest
                                                            }
                                                            working={
                                                                working ===
                                                                    plugin.name ||
                                                                (sending &&
                                                                    asked.includes(
                                                                        plugin.name,
                                                                    ))
                                                            }
                                                            uninstalled={uninstalled.includes(
                                                                plugin.name,
                                                            )}
                                                            onShowPlugin={
                                                                showPlugin
                                                            }
                                                        />
                                                    ))}
                                                </ul>
                                            )}
                                        </Panel>
                                    </TabsContent>
                                );
                            })}
                            {extensions !== null && (
                                <TabsContent value="requests">
                                    <RequestsList
                                        data={extensions}
                                        onOpen={installer.openRequest}
                                    />
                                </TabsContent>
                            )}
                        </Tabs>
                    </>
                )}

                <ConsentDialog
                    plugin={asking}
                    settingHosts={
                        asking === null
                            ? null
                            : (settingHosts[asking.name] ?? null)
                    }
                    aiSite={aiSite}
                    onClose={() => setAsking(null)}
                    onConfirm={enable}
                />
                <DetailsDialog
                    // The row as it is now: agreeing to a host changes it while the dialog is open.
                    plugin={
                        plugins.find((row) => row.name === details?.name) ??
                        details
                    }
                    onClose={() => setDetails(null)}
                />
                <AccessDialog
                    plugin={reading ? waitingPlugin : null}
                    request={waiting}
                    onClose={() => setReading(false)}
                />
                {installer.sheets}
                {password}
                <UninstallDialog
                    plugin={uninstalling}
                    onClose={() => setUninstalling(null)}
                    onUninstalled={(row, files) => {
                        if (!files) {
                            setUninstalled((now) => [...now, row.name]);
                        }

                        router.reload({ only: ['plugins', 'extensions'] });
                    }}
                />
                <Dialog open={turningAllOff} onOpenChange={setTurningAllOff}>
                    <ResponsiveDialogContent phone="foot">
                        <DialogHeader>
                            <DialogTitle>
                                {__('Turn every plugin off?')}
                            </DialogTitle>
                            <DialogDescription>
                                {__(
                                    'Do this to find out whether a plugin causes a fault. Their data is kept, and one button turns them back on.',
                                )}
                            </DialogDescription>
                        </DialogHeader>
                        <DialogFooter>
                            <DialogClose asChild>
                                <Button type="button" variant="neutral">
                                    {__('Leave them on')}
                                </Button>
                            </DialogClose>
                            <Button
                                type="button"
                                variant="primary"
                                data-test="plugins-all-off-confirm"
                                onClick={() => {
                                    setTurningAllOff(false);
                                    ask({
                                        url: PluginsController.switchAll.url(),
                                        data: { on: false },
                                    });
                                }}
                            >
                                {__('Turn all off')}
                            </Button>
                        </DialogFooter>
                    </ResponsiveDialogContent>
                </Dialog>
                <Dialog
                    open={blocked !== null}
                    onOpenChange={(next) => !next && setBlocked(null)}
                >
                    {blocked !== null && (
                        <DialogContent
                            data-test="plugin-disable-blocked"
                            size="sm"
                        >
                            <DialogHeader>
                                <DialogTitle>
                                    {__('Can’t turn :name off yet', {
                                        name: blocked.plugin.label,
                                    })}
                                </DialogTitle>
                                <DialogDescription>
                                    {blocked.dependents.length === 1
                                        ? __(
                                              ':name needs it. Turn :name off first.',
                                              {
                                                  name: blocked.dependents[0]
                                                      .label,
                                              },
                                          )
                                        : __(
                                              ':names need it. Turn them off first.',
                                              {
                                                  names: blocked.dependents
                                                      .map((row) => row.label)
                                                      .join(', '),
                                              },
                                          )}
                                </DialogDescription>
                            </DialogHeader>
                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button type="button" variant="neutral">
                                        {__('Close')}
                                    </Button>
                                </DialogClose>
                                {blocked.dependents.map((row) => (
                                    <Button
                                        key={row.name}
                                        type="button"
                                        variant="neutral"
                                        data-test="plugin-show-dependent"
                                        onClick={() => {
                                            setBlocked(null);
                                            showPlugin(row.label);
                                        }}
                                    >
                                        {__('Show :name', { name: row.label })}
                                    </Button>
                                ))}
                            </DialogFooter>
                        </DialogContent>
                    )}
                </Dialog>
            </ListPage>
        </>
    );
}
