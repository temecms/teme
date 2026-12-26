import type { RequestPayload } from '@inertiajs/core';
import { Head, Link, router, setLayoutProps } from '@inertiajs/react';
import { ArrowLeft, ChevronDown, Github, Search, Upload } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { DragEvent, FormEvent } from 'react';
import { toast } from 'sonner';
import ExtensionsController from '@/actions/App/Http/Admin/ExtensionsController';
import PluginsController from '@/actions/App/Http/Admin/PluginsController';
import { send } from '@/components/editor/editor-http';
import { flashed } from '@/components/extensions/add-sheet';
import { InstallDialog } from '@/components/extensions/install-dialog';
import { useInstaller } from '@/components/extensions/installer';
import { PackageSheet } from '@/components/extensions/package-sheet';
import type { Offer } from '@/components/extensions/package-sheet';
import { useAsk } from '@/components/extensions/use-ask';
import { EmptyState } from '@/components/list/empty-state';
import { ChoiceCard } from '@/components/patterns/choice-card';
import { ListPage } from '@/components/patterns/list-page';
import { ConsentDialog } from '@/components/plugins/consent-dialog';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { Field } from '@/components/ui/field';
import { SearchField } from '@/components/list/search-field';
import { Input } from '@/components/ui/input';
import { Notice } from '@/components/ui/notice';
import { Panel, PanelBody } from '@/components/ui/panel';
import { PluginIcon } from '@/components/ui/plugin-icon';
import { StatusPill } from '@/components/ui/status-pill';
import { useSectionCrumb } from '@/lib/crumbs';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { add as addPlugin, index as pluginsIndex } from '@/routes/plugins';
import type {
    ExtensionsData,
    ExtensionUpload,
    PluginRowPage,
    PluginsPage,
} from '@/types';

/** One plugin the directory lists, as the search answers it. */
type Listed = {
    name: string;
    label: string;
    summary: string;
    author: string;
    picked: boolean;
    latest: string;
    icon: string | null;
};

/** One plugin's own page in the directory. */
type Detail = Listed & {
    screenshots: { url: string; caption: string }[];
    permissions: { key: string; words: string }[];
    links: Record<'source' | 'issues' | 'docs' | 'support', string | null>;
    changes: string | null;
};

/** How long typing rests before the directory is searched again, in milliseconds. */
const SEARCH_MS = 250;

/** What a directory entry offers to install. */
function fromDirectory(detail: Detail): Offer {
    const links: [string, string | null][] = [
        [__('Documentation'), detail.links.docs],
        [__('Support'), detail.links.support],
        [__('Source code'), detail.links.source],
    ];

    return {
        ...detail,
        version: detail.latest,
        permissions: detail.permissions.map((permission) => permission.words),
        links: links.flatMap(([words, href]) =>
            href === null ? [] : [{ words, href }],
        ),
        note: null,
        url: ExtensionsController.store.url(),
        data: {
            action: 'install',
            kind: 'plugin',
            package: detail.name,
            constraint: detail.latest === '' ? null : `^${detail.latest}`,
            sourceKind: 'directory',
        },
    };
}

const NOT_CHECKED = () =>
    __(
        'Teme’s directory hasn’t checked it. Only install it if you trust who made it.',
    );

/** The directory: a search, then its plugins as cards. */
function Directory({
    installed,
    onOpen,
}: {
    installed: string[];
    onOpen: (listed: Listed) => void;
}) {
    const [q, setQ] = useState('');
    const [results, setResults] = useState<Listed[] | null>(null);
    const [error, setError] = useState<string | null>(null);
    const words = q.trim();

    useEffect(() => {
        let stopped = false;
        const failed = () =>
            __('The directory couldn’t be read. Try again in a moment.');
        const timer = window.setTimeout(() => {
            void send(
                ExtensionsController.directory({
                    query: { q: words, kind: 'plugin' },
                }),
            )
                .then((answer) => {
                    if (stopped) {
                        return;
                    }

                    setResults(
                        (answer.body.results as Listed[] | undefined) ?? [],
                    );
                    setError(
                        (answer.body.error as string | null | undefined) ??
                            (answer.status === 200 ? null : failed()),
                    );
                })
                .catch(() => {
                    if (!stopped) {
                        setResults([]);
                        setError(failed());
                    }
                });
        }, SEARCH_MS);

        return () => {
            stopped = true;
            window.clearTimeout(timer);
        };
    }, [words]);

    return (
        <section aria-label={__('Teme’s directory')} className="grid gap-4">
            <div role="search">
                <SearchField
                    value={q}
                    autoComplete="off"
                    aria-label={__('Search plugins')}
                    placeholder={__('What do you need? SEO, sharing, figures…')}
                    className="w-full max-w-xl"
                    data-test="directory-search"
                    onChange={(event) => setQ(event.target.value)}
                />
            </div>
            <p className="sr-only" role="status" aria-live="polite">
                {results === null
                    ? __('Searching…')
                    : __(':count found', { count: results.length })}
            </p>
            {error !== null && (
                <Notice tone="danger" data-test="directory-error">
                    {error}
                </Notice>
            )}
            {results?.length === 0 && error === null && (
                <Panel>
                    <EmptyState
                        kind="nothing-yet"
                        icon={Search}
                        title={
                            words === ''
                                ? __('No plugins are listed yet')
                                : __('Nothing called “:words”', { words })
                        }
                        description={__(
                            'Try another word, or add it from a file or GitHub below.',
                        )}
                    />
                </Panel>
            )}
            {results !== null && results.length > 0 && (
                <ul
                    className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3"
                    data-test="directory-results"
                >
                    {results.map((listed) => (
                        <li key={listed.name} className="min-w-0">
                            <ChoiceCard
                                data-test="directory-result"
                                onClick={() => onOpen(listed)}
                            >
                                <span className="flex items-center gap-3">
                                    <PluginIcon
                                        name={listed.label}
                                        src={listed.icon}
                                        size={56}
                                    />
                                    <span className="grid min-w-0">
                                        <span className="text-lead font-semibold break-words">
                                            {listed.label}
                                        </span>
                                        <span className="text-small text-ink-2">
                                            {[
                                                listed.author === ''
                                                    ? ''
                                                    : __('By :author', {
                                                          author: listed.author,
                                                      }),
                                                listed.latest,
                                            ]
                                                .filter((part) => part !== '')
                                                .join(' · ')}
                                        </span>
                                    </span>
                                </span>
                                <span className="break-words">
                                    {listed.summary}
                                </span>
                                {(installed.includes(listed.name) ||
                                    listed.picked) && (
                                    <span>
                                        {installed.includes(listed.name) ? (
                                            <StatusPill tone="ok" flat>
                                                {__('Installed')}
                                            </StatusPill>
                                        ) : (
                                            <StatusPill tone="info" flat>
                                                {__('Teme’s pick')}
                                            </StatusPill>
                                        )}
                                    </span>
                                )}
                            </ChoiceCard>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

/**
 * Manage › Plugins › Add a plugin (issue 1374): the directory first, a ZIP and
 * an address on GitHub right beside each other, the rest under Advanced. An
 * install ends with turning the plugin on.
 */
export default function AddPlugin({
    plugins,
    settingHosts,
    aiSite,
    extensions,
}: PluginsPage & { extensions: ExtensionsData }) {
    const manageCrumb = useSectionCrumb('manage');
    const title = __('Add a plugin');

    setLayoutProps({
        breadcrumbs: [
            manageCrumb,
            { title: __('Plugins'), href: pluginsIndex() },
            { title, href: addPlugin() },
        ],
    });

    const here = plugins.filter((plugin) => plugin.origin === 'extensions');
    const installer = useInstaller(
        extensions,
        'plugin',
        here.map((plugin) => ({
            package: plugin.name,
            version: plugin.version,
        })),
    );
    const { ask, busy, password } = useAsk();
    const [offer, setOffer] = useState<Offer | null>(null);
    const [offerError, setOfferError] = useState<string | null>(null);
    const [sheetOpen, setSheetOpen] = useState(false);
    const [installing, setInstalling] = useState<{
        id: string;
        name: string;
        label: string;
    } | null>(null);
    const [ready, setReady] = useState<PluginRowPage | null>(null);
    const [address, setAddress] = useState('');
    const [addressError, setAddressError] = useState<string | null>(null);
    const [looking, setLooking] = useState(false);
    const [dragging, setDragging] = useState(false);
    const picker = useRef<HTMLInputElement>(null);
    const megabytes = Math.max(1, Math.round(extensions.uploadMax / 1048576));
    const blocked =
        extensions.open === null
            ? null
            : __(
                  'Another plugin or theme is being changed. You can look around, and install once it is done.',
              );

    const openListed = (listed: Listed) => {
        setOffer(null);
        setOfferError(null);
        setSheetOpen(true);
        const failed = __('The directory couldn’t be read. Try again.');

        void send(
            ExtensionsController.directoryPackage({
                query: { package: listed.name, kind: 'plugin' },
            }),
        )
            .then((answer) => {
                const detail = answer.body.package as Detail | null | undefined;

                if (detail) {
                    setOffer(fromDirectory(detail));
                } else {
                    setOfferError(
                        (answer.body.error as string | null | undefined) ??
                            failed,
                    );
                }
            })
            .catch(() => setOfferError(failed));
    };

    const lookUp = (event: FormEvent) => {
        event.preventDefault();
        setLooking(true);
        setAddressError(null);

        void send(
            ExtensionsController.lookUp({
                query: { address, kind: 'plugin' },
            }),
        )
            .then((answer) => {
                const found = answer.body.package as
                    | (Pick<
                          Offer,
                          | 'name'
                          | 'label'
                          | 'summary'
                          | 'author'
                          | 'version'
                          | 'permissions'
                      > & { address: string })
                    | null
                    | undefined;

                if (!found) {
                    setAddressError(
                        (answer.body.error as string | null | undefined) ??
                            __('GitHub didn’t answer. Try again.'),
                    );

                    return;
                }

                setOfferError(null);
                setOffer({
                    ...found,
                    icon: null,
                    screenshots: [],
                    changes: null,
                    links: [
                        { words: __('See it on GitHub'), href: found.address },
                    ],
                    note: NOT_CHECKED(),
                    url: ExtensionsController.installFromGitHub.url(),
                    data: {
                        kind: 'plugin',
                        address: found.address,
                        package: found.name,
                        constraint: `^${found.version}`,
                    },
                });
                setSheetOpen(true);
            })
            .catch(() =>
                setAddressError(__('GitHub didn’t answer. Try again.')),
            )
            .finally(() => setLooking(false));
    };

    const upload = (file: File | undefined) => {
        if (file === undefined) {
            return;
        }

        if (file.size > extensions.uploadMax) {
            toast.error(
                __('The archive is larger than :size MB.', { size: megabytes }),
            );

            return;
        }

        ask({
            url: ExtensionsController.upload.url(),
            data: { archive: file },
            onFlash: (flash) => {
                const kept = flashed(flash, 'extensionUpload') as
                    | ExtensionUpload
                    | undefined;

                if (kept === undefined || kept === null) {
                    return;
                }

                const replaces = here.some(
                    (plugin) => plugin.name === kept.package,
                );

                setOfferError(null);
                setOffer({
                    name: kept.package,
                    label: kept.label,
                    summary: kept.summary,
                    author: kept.author,
                    version: kept.version,
                    icon: null,
                    permissions: kept.permissions,
                    screenshots: [],
                    changes: null,
                    links: [],
                    note: NOT_CHECKED(),
                    url: ExtensionsController.store.url(),
                    data: {
                        action: replaces ? 'update' : 'install',
                        kind: 'plugin',
                        package: kept.package,
                        sourceKind: 'upload',
                        uploadId: kept.id,
                    },
                });
                setSheetOpen(true);
            },
        });
    };

    const install = (chosen: Offer) =>
        ask({
            url: chosen.url,
            // One installed here already is brought to this version instead.
            data:
                chosen.url === ExtensionsController.store.url() &&
                here.some((plugin) => plugin.name === chosen.name)
                    ? ({
                          ...(chosen.data as Record<string, string | null>),
                          action: 'update',
                      } as RequestPayload)
                    : chosen.data,
            onFlash: (flash) => {
                const id = flashed(flash, 'extensionRequest');

                if (typeof id === 'string') {
                    setSheetOpen(false);
                    setInstalling({
                        id,
                        name: chosen.name,
                        label: chosen.label,
                    });
                }
            },
        });

    /** Installed: offer to turn it on, or show it where it now is. */
    const finished = () => {
        const name = installing?.name;

        router.reload({
            only: ['plugins', 'extensions', 'settingHosts'],
            onSuccess: (page) => {
                const row = (page.props.plugins as PluginRowPage[]).find(
                    (plugin) => plugin.name === name,
                );
                setInstalling(null);

                if (row?.action === 'enable') {
                    setReady(row);
                } else {
                    router.visit(pluginsIndex.url());
                }
            },
        });
    };

    const drop = (event: DragEvent<HTMLElement>) => {
        event.preventDefault();
        setDragging(false);

        if (!busy) {
            upload(event.dataTransfer.files[0]);
        }
    };

    return (
        <>
            <Head title={title} />

            <ListPage
                title={title}
                description={
                    extensions.directory
                        ? __(
                              'Every plugin here was checked by Teme’s directory.',
                          )
                        : __('Add a plugin from a file or from GitHub.')
                }
                actions={
                    <Button variant="neutral" asChild>
                        <Link href={pluginsIndex.url()} data-test="add-back">
                            <ArrowLeft aria-hidden="true" />
                            {__('Your plugins')}
                        </Link>
                    </Button>
                }
            >
                {blocked !== null && installing === null && (
                    <Notice tone="info">{blocked}</Notice>
                )}

                {extensions.directory && (
                    <Directory
                        installed={plugins.map((plugin) => plugin.name)}
                        onOpen={openListed}
                    />
                )}

                <div className="grid items-start gap-4 lg:grid-cols-2">
                    <Panel
                        aria-labelledby="add-zip"
                        data-test="add-zip"
                        onDragOver={(event: DragEvent<HTMLElement>) => {
                            event.preventDefault();
                            setDragging(true);
                        }}
                        onDragLeave={() => setDragging(false)}
                        onDrop={drop}
                        className={cn('h-full', dragging && 'bg-accent-soft')}
                    >
                        <PanelBody className="justify-items-start pt-5">
                            <h2
                                id="add-zip"
                                className="text-lead flex items-center gap-2 font-semibold"
                            >
                                <Upload aria-hidden="true" className="size-4" />
                                {__('Upload a ZIP')}
                            </h2>
                            <p>
                                {__(
                                    'For a plugin you bought, or one that isn’t listed here.',
                                )}
                            </p>
                            <input
                                ref={picker}
                                type="file"
                                accept=".zip,application/zip"
                                className="sr-only"
                                tabIndex={-1}
                                aria-label={__('ZIP archive')}
                                disabled={busy}
                                data-test="add-upload"
                                onChange={(event) => {
                                    upload(event.target.files?.[0]);
                                    event.target.value = '';
                                }}
                            />
                            <Button
                                type="button"
                                variant="neutral"
                                loading={busy && !sheetOpen}
                                data-test="add-choose-zip"
                                onClick={() => picker.current?.click()}
                            >
                                {__('Choose the file')}
                            </Button>
                            <p className="text-small text-ink-2">
                                {__(
                                    'Up to :size MB. Teme can’t tell you about new versions of a plugin added this way.',
                                    { size: megabytes },
                                )}
                            </p>
                        </PanelBody>
                    </Panel>

                    <Panel aria-labelledby="add-github" className="h-full">
                        <PanelBody className="pt-5">
                            <form
                                noValidate
                                onSubmit={lookUp}
                                className="grid justify-items-start gap-3"
                            >
                                <h2
                                    id="add-github"
                                    className="text-lead flex items-center gap-2 font-semibold"
                                >
                                    <Github
                                        aria-hidden="true"
                                        className="size-4"
                                    />
                                    {__('From GitHub')}
                                </h2>
                                <p>
                                    {__(
                                        'Paste the address. Teme reads the name and the newest version.',
                                    )}
                                </p>
                                <Field
                                    htmlFor="add-github-address"
                                    label={__('GitHub address')}
                                    error={addressError ?? undefined}
                                    className="w-full"
                                >
                                    <Input
                                        id="add-github-address"
                                        value={address}
                                        spellCheck={false}
                                        autoComplete="off"
                                        placeholder={__(
                                            'https://github.com/name/plugin',
                                        )}
                                        data-test="add-github-address"
                                        onChange={(event) =>
                                            setAddress(event.target.value)
                                        }
                                    />
                                </Field>
                                <Button
                                    type="submit"
                                    variant="neutral"
                                    loading={looking}
                                    disabled={address.trim() === ''}
                                    data-test="add-github-look"
                                >
                                    {__('Look it up')}
                                </Button>
                                <p className="text-small text-ink-2">
                                    {__(
                                        'New versions show on Plugins as they are released.',
                                    )}
                                </p>
                            </form>
                        </PanelBody>
                    </Panel>
                </div>

                <Panel>
                    <PanelBody className="pt-5">
                        <Collapsible>
                            <CollapsibleTrigger
                                data-test="add-advanced"
                                className="group focus-visible:outline-ring flex w-full cursor-pointer items-center gap-2 rounded-md text-start font-semibold focus-visible:outline-2 focus-visible:outline-offset-2"
                            >
                                <ChevronDown
                                    aria-hidden="true"
                                    className="size-4 transition-transform group-data-[state=open]:rotate-180"
                                />
                                {__(
                                    'Advanced: Packagist, or a vendor’s own source',
                                )}
                            </CollapsibleTrigger>
                            <CollapsibleContent className="grid gap-3 pt-3">
                                <p>
                                    {__(
                                        'For developers, and for plugins sold with a licence key.',
                                    )}
                                </p>
                                <div className="flex flex-wrap gap-2">
                                    {extensions.packagist && (
                                        <Button
                                            type="button"
                                            variant="neutral"
                                            data-test="add-packagist"
                                            onClick={() =>
                                                installer.openAdd('packagist')
                                            }
                                        >
                                            {__('Search Packagist')}
                                        </Button>
                                    )}
                                    <Button
                                        type="button"
                                        variant="neutral"
                                        data-test="add-vendor"
                                        onClick={() =>
                                            installer.openAdd('composer')
                                        }
                                    >
                                        {__('Add a vendor source')}
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="neutral"
                                        data-test="add-git"
                                        onClick={() => installer.openAdd('git')}
                                    >
                                        {__('Use another Git address')}
                                    </Button>
                                </div>
                            </CollapsibleContent>
                        </Collapsible>
                    </PanelBody>
                </Panel>

                <PackageSheet
                    offer={offer}
                    error={offerError}
                    open={sheetOpen}
                    installed={
                        plugins.find((plugin) => plugin.name === offer?.name)
                            ?.version ?? null
                    }
                    busy={busy}
                    onClose={() => setSheetOpen(false)}
                    onInstall={install}
                />
                <InstallDialog
                    requestId={installing?.id ?? null}
                    label={installing?.label ?? ''}
                    onClose={() => setInstalling(null)}
                    onDone={finished}
                    onDetails={(id) => {
                        setInstalling(null);
                        installer.openRequest(id);
                    }}
                />
                <ConsentDialog
                    justInstalled
                    plugin={ready}
                    settingHosts={
                        ready === null
                            ? null
                            : (settingHosts[ready.name] ?? null)
                    }
                    aiSite={aiSite}
                    onClose={() => router.visit(pluginsIndex.url())}
                    onConfirm={(plugin, inMenu) =>
                        ask({
                            url: PluginsController.enable.url({
                                code: plugin.code,
                            }),
                            data: {
                                ...plugin.shown,
                                settingHosts:
                                    settingHosts[plugin.name]?.hosts ?? [],
                                ...(inMenu === undefined ? {} : { inMenu }),
                            },
                        })
                    }
                />
                {installer.sheets}
                {password}
            </ListPage>
        </>
    );
}
