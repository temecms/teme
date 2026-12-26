import type { RequestPayload } from '@inertiajs/core';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, ChevronDown, Github, Search, Upload } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { DragEvent, FormEvent, ReactNode } from 'react';
import { toast } from 'sonner';
import ExtensionsController from '@/actions/App/Http/Admin/ExtensionsController';
import { send } from '@/components/editor/editor-http';
import { flashed } from '@/components/extensions/add-sheet';
import { InstallDialog } from '@/components/extensions/install-dialog';
import { useInstaller } from '@/components/extensions/installer';
import { PackageSheet } from '@/components/extensions/package-sheet';
import type { Offer } from '@/components/extensions/package-sheet';
import { useAsk } from '@/components/extensions/use-ask';
import { EmptyState } from '@/components/list/empty-state';
import { SearchField } from '@/components/list/search-field';
import { ChoiceCard } from '@/components/patterns/choice-card';
import { ListPage } from '@/components/patterns/list-page';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { Field } from '@/components/ui/field';
import { FilterChip } from '@/components/ui/filter-chip';
import { Input } from '@/components/ui/input';
import { Notice } from '@/components/ui/notice';
import { Panel, PanelBody } from '@/components/ui/panel';
import { PluginIcon } from '@/components/ui/plugin-icon';
import { StatusPill } from '@/components/ui/status-pill';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { TextButton } from '@/components/ui/text-button';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { ExtensionKind, ExtensionsData, ExtensionUpload } from '@/types';

/** One plugin or theme the directory lists, as the search answers it. */
type Listed = {
    name: string;
    label: string;
    summary: string;
    author: string;
    picked: boolean;
    latest: string;
    topics: string[];
    icon: string | null;
};

/** One package's own page in the directory. */
type Detail = Listed & {
    screenshots: { url: string; caption: string }[];
    permissions: { key: string; words: string }[];
    links: Record<'source' | 'issues' | 'docs' | 'support', string | null>;
    changes: string | null;
};

/** How long typing rests before the directory is searched again, in milliseconds. */
const SEARCH_MS = 250;

/** How many the directory shows at first, and each time more are asked for. */
const PAGE = 12;

/** What the page says for each kind. */
function wordsFor(kind: ExtensionKind) {
    return kind === 'plugin'
        ? {
              checked: __('Every plugin here was checked by Teme’s directory.'),
              unlisted: __('Add a plugin from a file or from GitHub.'),
              back: __('Your plugins'),
              search: __('Search plugins'),
              ask: __('What do you need? SEO, sharing, figures…'),
              none: __('No plugins are listed yet'),
              zip: __(
                  'For a plugin you bought, or one that isn’t listed here.',
              ),
              address: 'https://github.com/name/plugin',
              updates: __('New versions show on Plugins as they are released.'),
              advanced: __(
                  'For developers, and for plugins sold with a licence key.',
              ),
          }
        : {
              checked: __('Every theme here was checked by Teme’s directory.'),
              unlisted: __('Add a theme from a file or from GitHub.'),
              back: __('Your themes'),
              search: __('Search themes'),
              ask: __('What kind of site? Blog, magazine, business…'),
              none: __('No themes are listed yet'),
              zip: __('For a theme you bought, or one that isn’t listed here.'),
              address: 'https://github.com/name/theme',
              updates: __('New versions show on Themes as they are released.'),
              advanced: __(
                  'For developers, and for themes sold with a licence key.',
              ),
          };
}

/** A directory topic in words; one Teme has no words for yet is read from its key. */
function topicLabel(topic: string): string {
    const known: Record<string, string> = {
        seo: __('SEO and sharing'),
        content: __('Content and editing'),
        media: __('Media'),
        forms: __('Forms'),
        analytics: __('Analytics and ads'),
        security: __('Security and speed'),
        languages: __('Languages'),
        integrations: __('Integrations and developer tools'),
        blog: __('Blog'),
        magazine: __('Magazine and news'),
        business: __('Business'),
        portfolio: __('Portfolio'),
        documentation: __('Documentation'),
    };
    const words = topic.replaceAll('-', ' ');

    return known[topic] ?? words.charAt(0).toUpperCase() + words.slice(1);
}

/** What a directory entry offers to install. */
function fromDirectory(kind: ExtensionKind, detail: Detail): Offer {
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
            kind,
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

/** "By Ada · 1.2.0", without what the directory doesn't say. */
function byLine(listed: Listed): string {
    return [
        listed.author === '' ? '' : __('By :author', { author: listed.author }),
        listed.latest,
    ]
        .filter((part) => part !== '')
        .join(' · ');
}

/** A plugin's card, which opens what it is and what it asks for. */
function PluginCard({
    listed,
    installed,
    onOpen,
}: {
    listed: Listed;
    installed: boolean;
    onOpen: () => void;
}) {
    return (
        <ChoiceCard data-test="directory-result" onClick={onOpen}>
            <span className="flex items-center gap-3">
                <PluginIcon name={listed.label} src={listed.icon} size={56} />
                <span className="grid min-w-0">
                    <span className="text-lead font-semibold break-words">
                        {listed.label}
                    </span>
                    <span className="text-small text-ink-2">
                        {byLine(listed)}
                    </span>
                </span>
            </span>
            <span className="line-clamp-3 break-words">{listed.summary}</span>
            {(installed || listed.picked) && (
                <span>
                    {installed ? (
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
    );
}

/** A theme's card: its picture, its name, which opens the rest, and Install. */
function ThemeCard({
    listed,
    installed,
    busy,
    onOpen,
    onInstall,
}: {
    listed: Listed;
    installed: boolean;
    busy: boolean;
    onOpen: () => void;
    onInstall: () => void;
}) {
    const [picture, setPicture] = useState<string | null>(null);

    // The directory's list names no picture; the theme's own page, which Teme keeps for a day, does.
    useEffect(() => {
        let stopped = false;

        void send(
            ExtensionsController.directoryPackage({
                query: { package: listed.name, kind: 'theme' },
            }),
        )
            .then((answer) => {
                const detail = answer.body.package as Detail | null | undefined;

                if (!stopped) {
                    setPicture(detail?.screenshots[0]?.url ?? null);
                }
            })
            .catch(() => undefined);

        return () => {
            stopped = true;
        };
    }, [listed.name]);

    return (
        <Panel
            className="flex h-full flex-col overflow-hidden p-0"
            data-test="directory-result"
        >
            {picture === null ? (
                <div
                    aria-hidden="true"
                    className="bg-surface-3 aspect-[3/2] w-full"
                />
            ) : (
                <img
                    src={picture}
                    alt=""
                    onError={() => setPicture(null)}
                    className="bg-surface-3 aspect-[3/2] w-full object-cover object-top"
                />
            )}
            <div className="grid flex-1 content-start gap-2 p-5">
                <h2 className="text-lead font-semibold break-words">
                    <TextButton
                        type="button"
                        className="text-ink text-lead text-start font-semibold"
                        data-test="directory-open"
                        onClick={onOpen}
                    >
                        {listed.label}
                    </TextButton>
                </h2>
                <p className="text-small text-ink-2">{byLine(listed)}</p>
                <p className="line-clamp-3 break-words">{listed.summary}</p>
                <div>
                    {installed ? (
                        <StatusPill tone="ok" flat>
                            {__('Installed')}
                        </StatusPill>
                    ) : (
                        <Button
                            type="button"
                            variant="neutral"
                            disabled={busy}
                            data-test="directory-install"
                            onClick={onInstall}
                        >
                            {__('Install')}
                            <span className="sr-only"> {listed.label}</span>
                        </Button>
                    )}
                </div>
            </div>
        </Panel>
    );
}

/** The directory: a search, its topics once there are many, then the cards, twelve at a time. */
function Directory({
    kind,
    installed,
    busy,
    onOpen,
    onInstall,
}: {
    kind: ExtensionKind;
    installed: string[];
    busy: boolean;
    onOpen: (listed: Listed) => void;
    onInstall: (listed: Listed) => void;
}) {
    const says = wordsFor(kind);
    const [q, setQ] = useState('');
    const [topic, setTopic] = useState<string | null>(null);
    const [shown, setShown] = useState(PAGE);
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
                    query: { q: words, kind },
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
    }, [words, kind]);

    const found = results ?? [];
    const topics = [...new Set(found.flatMap((listed) => listed.topics))];
    // A topic the last search no longer finds is let go.
    const chosen = topic !== null && topics.includes(topic) ? topic : null;
    const matching = found.filter(
        (listed) => chosen === null || listed.topics.includes(chosen),
    );

    return (
        <section aria-label={__('Teme’s directory')} className="grid gap-4">
            <div role="search">
                <SearchField
                    value={q}
                    autoComplete="off"
                    aria-label={says.search}
                    placeholder={says.ask}
                    className="w-full max-w-xl"
                    data-test="directory-search"
                    onChange={(event) => {
                        setQ(event.target.value);
                        setShown(PAGE);
                    }}
                />
            </div>
            {found.length > PAGE && topics.length > 1 && (
                <div
                    role="group"
                    aria-label={__('Topics')}
                    className="flex flex-wrap gap-2"
                    data-test="directory-topics"
                >
                    {[null, ...topics].map((one) => (
                        <FilterChip
                            key={one ?? 'all'}
                            pressed={chosen === one}
                            onClick={() => {
                                setTopic(one);
                                setShown(PAGE);
                            }}
                        >
                            {one === null ? __('All') : topicLabel(one)}
                        </FilterChip>
                    ))}
                </div>
            )}
            <p className="sr-only" role="status" aria-live="polite">
                {results === null
                    ? __('Searching…')
                    : __(':count found', { count: matching.length })}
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
                                ? says.none
                                : __('Nothing called “:words”', { words })
                        }
                        description={__(
                            'Try another word, or add it from a file or GitHub.',
                        )}
                    />
                </Panel>
            )}
            {matching.length > 0 && (
                <ul
                    className={cn(
                        'grid gap-4',
                        kind === 'theme'
                            ? 'lg:grid-cols-2'
                            : 'sm:grid-cols-2 xl:grid-cols-3',
                    )}
                    data-test="directory-results"
                >
                    {matching.slice(0, shown).map((listed) => (
                        <li key={listed.name} className="min-w-0">
                            {kind === 'theme' ? (
                                <ThemeCard
                                    listed={listed}
                                    installed={installed.includes(listed.name)}
                                    busy={busy}
                                    onOpen={() => onOpen(listed)}
                                    onInstall={() => onInstall(listed)}
                                />
                            ) : (
                                <PluginCard
                                    listed={listed}
                                    installed={installed.includes(listed.name)}
                                    onOpen={() => onOpen(listed)}
                                />
                            )}
                        </li>
                    ))}
                </ul>
            )}
            {matching.length > shown && (
                <Button
                    type="button"
                    variant="neutral"
                    className="justify-self-center"
                    data-test="directory-more"
                    onClick={() => setShown(shown + PAGE)}
                >
                    {__('Show more')}
                </Button>
            )}
        </section>
    );
}

/** One plugin or theme the site has, and whether it was installed from here. */
type Installed = { package: string; version: string; here: boolean };

/**
 * Add a plugin and Add a theme (issues 1374 and 1758): the directory, a ZIP
 * and an address on GitHub side by side at the top, so a long directory never
 * pushes the others down, and the rest under Advanced. The page that draws it
 * says what an install ends with.
 */
export function AddExtension({
    kind,
    title,
    installed,
    extensions,
    backHref,
    onInstalled,
    children,
}: {
    kind: ExtensionKind;
    title: string;
    installed: Installed[];
    extensions: ExtensionsData;
    /** The page of those the site has. */
    backHref: string;
    /** An install ended: the package's name, and what closes its dialog. */
    onInstalled: (name: string, close: () => void) => void;
    children?: ReactNode;
}) {
    const words = wordsFor(kind);
    const here = installed.filter((one) => one.here);
    const installer = useInstaller(extensions, kind, here);
    const { ask, busy, password } = useAsk();
    const [offer, setOffer] = useState<Offer | null>(null);
    const [offerError, setOfferError] = useState<string | null>(null);
    const [sheetOpen, setSheetOpen] = useState(false);
    const [installing, setInstalling] = useState<{
        id: string;
        name: string;
        label: string;
    } | null>(null);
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
                query: { package: listed.name, kind },
            }),
        )
            .then((answer) => {
                const detail = answer.body.package as Detail | null | undefined;

                if (detail) {
                    setOffer(fromDirectory(kind, detail));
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
                query: { address, kind },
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
                        kind,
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
                    (one) => one.package === kept.package,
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
                        kind,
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
                here.some((one) => one.package === chosen.name)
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

    /** Installs a listed theme from its card, at its newest version. */
    const installListed = (listed: Listed) =>
        install(
            fromDirectory(kind, {
                ...listed,
                screenshots: [],
                permissions: [],
                links: {
                    source: null,
                    issues: null,
                    docs: null,
                    support: null,
                },
                changes: null,
            }),
        );

    const drop = (event: DragEvent<HTMLElement>) => {
        event.preventDefault();
        setDragging(false);

        if (!busy) {
            upload(event.dataTransfer.files[0]);
        }
    };

    const advanced = (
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
                        {__('Advanced: Packagist, or a vendor’s own source')}
                    </CollapsibleTrigger>
                    <CollapsibleContent className="grid gap-3 pt-3">
                        <p>{words.advanced}</p>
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
                                onClick={() => installer.openAdd('composer')}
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
    );

    return (
        <>
            <Head title={title} />

            <ListPage
                title={title}
                description={
                    extensions.directory ? words.checked : words.unlisted
                }
                actions={
                    <Button variant="neutral" asChild>
                        <Link href={backHref} data-test="add-back">
                            <ArrowLeft aria-hidden="true" />
                            {words.back}
                        </Link>
                    </Button>
                }
            >
                {blocked !== null && installing === null && (
                    <Notice tone="info">{blocked}</Notice>
                )}

                <Tabs defaultValue={extensions.directory ? 'browse' : 'zip'}>
                    <TabsList aria-label={title} className="flex-wrap">
                        {extensions.directory && (
                            <TabsTrigger value="browse" data-test="add-browse">
                                {__('Browse')}
                            </TabsTrigger>
                        )}
                        <TabsTrigger value="zip" data-test="add-zip-tab">
                            {__('Upload a ZIP')}
                        </TabsTrigger>
                        <TabsTrigger value="github" data-test="add-github-tab">
                            {__('From GitHub')}
                        </TabsTrigger>
                    </TabsList>
                    {extensions.directory && (
                        <TabsContent value="browse">
                            <Directory
                                kind={kind}
                                installed={installed.map((one) => one.package)}
                                busy={busy || blocked !== null}
                                onOpen={openListed}
                                onInstall={installListed}
                            />
                        </TabsContent>
                    )}
                    <TabsContent value="zip" className="grid max-w-2xl gap-4">
                        <Panel
                            aria-labelledby="add-zip"
                            data-test="add-zip"
                            onDragOver={(event: DragEvent<HTMLElement>) => {
                                event.preventDefault();
                                setDragging(true);
                            }}
                            onDragLeave={() => setDragging(false)}
                            onDrop={drop}
                            className={cn(
                                'h-full',
                                dragging && 'bg-accent-soft',
                            )}
                        >
                            <PanelBody className="justify-items-start pt-5">
                                <h2
                                    id="add-zip"
                                    className="text-lead flex items-center gap-2 font-semibold"
                                >
                                    <Upload
                                        aria-hidden="true"
                                        className="size-4"
                                    />
                                    {__('Upload a ZIP')}
                                </h2>
                                <p>{words.zip}</p>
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
                                        'Up to :size MB. Teme can’t tell you about new versions of one added this way.',
                                        { size: megabytes },
                                    )}
                                </p>
                            </PanelBody>
                        </Panel>

                        {advanced}
                    </TabsContent>
                    <TabsContent
                        value="github"
                        className="grid max-w-2xl gap-4"
                    >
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
                                            placeholder={words.address}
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
                                        {words.updates}
                                    </p>
                                </form>
                            </PanelBody>
                        </Panel>
                        {advanced}
                    </TabsContent>
                </Tabs>

                <PackageSheet
                    offer={offer}
                    error={offerError}
                    open={sheetOpen}
                    installed={
                        installed.find((one) => one.package === offer?.name)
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
                    onDone={() => {
                        const name = installing?.name ?? '';

                        onInstalled(name, () => setInstalling(null));
                    }}
                    onDetails={(id) => {
                        setInstalling(null);
                        installer.openRequest(id);
                    }}
                />
                {children}
                {installer.sheets}
                {password}
            </ListPage>
        </>
    );
}
