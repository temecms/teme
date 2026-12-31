import { Head, Link, router, setLayoutProps } from '@inertiajs/react';
import { CircleAlert } from 'lucide-react';
import type { LucideProps } from 'lucide-react';
import { useState } from 'react';
import type { ComponentType, ReactNode } from 'react';
import BackUpNowController from '@/actions/App/Http/Admin/Tools/Backups/BackUpNowController';
import PageCacheController from '@/actions/App/Http/Admin/Tools/PageCacheController';
import { ListPage } from '@/components/patterns/list-page';
import { SiteCopyDialog } from '@/components/tools/site-copy-dialog';
import { ResponsiveDialogContent } from '@/components/patterns/responsive-dialog';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Panel } from '@/components/ui/panel';
import { PluginMark } from '@/components/ui/plugin-mark';
import { StatusPill } from '@/components/ui/status-pill';
import { __, __n } from '@/lib/i18n';
import { navIcon } from '@/lib/nav-icons';
import { index } from '@/routes/tools';
import type { ToolAction, ToolPage, ToolsIndexPage } from '@/types';

/** The heading each of Teme's own tools sits under, in the hub's order. */
const SECTIONS: { title: () => string; keys: string[] }[] = [
    {
        title: () => __('Look after the site'),
        keys: ['updates', 'backups', 'jobs'],
    },
    {
        title: () => __('Bring in and send on'),
        keys: ['import', 'export', 'redirects'],
    },
    {
        title: () => __('Speed and cost'),
        keys: ['page-cache', 'ai-activity'],
    },
];

const NAME =
    'text-ink focus-visible:outline-ring rounded-sm font-semibold hover:underline focus-visible:outline-2 focus-visible:outline-offset-2';

/** One row: what it is, how it is doing, and what can be done from here. */
function Row({
    icon: Icon,
    name,
    plugin,
    words,
    pill,
    action,
    onDo,
    busy = false,
    testId,
}: {
    icon: ComponentType<LucideProps>;
    name: ReactNode;
    plugin?: string | null;
    words: string;
    pill: ReactNode;
    action: ToolAction | null;
    onDo: (action: ToolAction) => void;
    busy?: boolean;
    testId: string;
}) {
    return (
        <li
            data-test={testId}
            className="border-line flex flex-wrap items-center gap-x-4 gap-y-3 border-b px-5 py-4 last:border-b-0"
        >
            <Icon aria-hidden="true" className="text-ink-2 size-5 shrink-0" />
            <div className="grid min-w-0 flex-1 basis-56 gap-0.5">
                <span className="flex flex-wrap items-center gap-x-3">
                    {name}
                    {plugin && <PluginMark name={plugin} />}
                </span>
                <span className="text-small text-ink-2 break-words">
                    {words}
                </span>
            </div>
            {pill}
            {action !== null &&
                (action.href !== null ? (
                    <Button variant="neutral" size="sm" asChild>
                        <Link href={action.href}>{action.label}</Link>
                    </Button>
                ) : (
                    <Button
                        type="button"
                        variant="neutral"
                        size="sm"
                        loading={busy}
                        data-test={`tool-do-${action.does}`}
                        onClick={() => onDo(action)}
                    >
                        {action.label}
                    </Button>
                ))}
        </li>
    );
}

/** A heading and the rows under it; nothing when it has none. */
function Section({ title, rows }: { title: string; rows: ReactNode[] }) {
    return rows.length === 0 ? null : (
        <section
            aria-label={title}
            className="grid gap-3"
            data-test="hub-section"
        >
            <h2 className="text-lead font-semibold">{title}</h2>
            <Panel className="overflow-hidden p-0">
                <ul>{rows}</ul>
            </Panel>
        </section>
    );
}

/**
 * The Tools hub (I-467, issue 1379): what needs the person first, each with
 * the button that deals with it, then Teme's tools under the heading a
 * person would look for them by, each saying how it is doing. A plugin's own
 * pages are on the plugin's page, under Plugins (issue 1758).
 */
export default function ToolsIndex({ tools, states, checks }: ToolsIndexPage) {
    const [clearing, setClearing] = useState(false);
    const [busy, setBusy] = useState<ToolAction['does']>(null);
    // Export's own address opens the question.
    const [copying, setCopying] = useState(
        () =>
            typeof window !== 'undefined' &&
            new URLSearchParams(window.location.search).has('copy') &&
            tools.some((tool) => tool.key === 'export'),
    );

    setLayoutProps({ breadcrumbs: [{ title: __('Tools'), href: index() }] });

    const post = (does: 'backup' | 'clear-cache') =>
        router.post(
            does === 'backup'
                ? BackUpNowController.url()
                : PageCacheController.clear.url(),
            { stay: true },
            {
                preserveScroll: true,
                onStart: () => setBusy(does),
                onFinish: () => setBusy(null),
            },
        );

    const act = (action: ToolAction) => {
        if (action.does === 'clear-cache') {
            setClearing(true);
        } else if (action.does === 'copy') {
            setCopying(true);
        } else if (action.does) {
            post(action.does);
        }
    };

    const row = (tool: ToolPage) => {
        const state = states[tool.key];

        return (
            <Row
                key={tool.key}
                testId={`tool-row-${tool.key}`}
                icon={navIcon(tool.icon)}
                name={
                    <Link
                        href={tool.href}
                        data-test={`tool-${tool.key}`}
                        className={NAME}
                    >
                        {tool.label}
                    </Link>
                }
                words={state?.words ?? tool.description}
                pill={
                    state?.pill && (
                        <StatusPill tone={state.tone}>{state.pill}</StatusPill>
                    )
                }
                action={state?.action ?? null}
                busy={state?.action?.does != null && busy === state.action.does}
                onDo={act}
            />
        );
    };

    const needs = (tool: ToolPage) => states[tool.key]?.needs === true;
    const sectioned = SECTIONS.flatMap((section) => section.keys);
    const waiting = [
        ...tools.filter(needs).map(row),
        ...checks.map((check, at) => (
            <Row
                // Two checks may share a key, as the page cache's do.
                key={`check-${check.key}-${at}`}
                testId={`tool-check-${check.key}`}
                icon={CircleAlert}
                name={<span className="font-semibold">{check.label}</span>}
                plugin={check.plugin}
                words={check.words}
                pill={<StatusPill tone={check.tone}>{__('Look')}</StatusPill>}
                action={check.action}
                onDo={act}
            />
        )),
    ];

    return (
        <>
            <Head title={__('Tools')} />

            <ListPage
                title={__('Tools')}
                description={
                    waiting.length === 0
                        ? __('Nothing needs you.')
                        : __n(
                              'One thing needs you. The rest is looking after itself.|:count things need you. The rest is looking after itself.',
                              waiting.length,
                              { count: waiting.length },
                          )
                }
            >
                <Section title={__('Needs you')} rows={waiting} />
                {SECTIONS.map((section) => (
                    <Section
                        key={section.keys[0]}
                        title={section.title()}
                        rows={section.keys.flatMap((key) =>
                            tools
                                .filter(
                                    (tool) => tool.key === key && !needs(tool),
                                )
                                .map(row),
                        )}
                    />
                ))}
                {/* A tool of Teme's own that no heading names yet. */}
                <Section
                    title={__('More')}
                    rows={tools
                        .filter(
                            (tool) =>
                                !sectioned.includes(tool.key) && !needs(tool),
                        )
                        .map(row)}
                />
                <SiteCopyDialog open={copying} onOpenChange={setCopying} />
                <Dialog open={clearing} onOpenChange={setClearing}>
                    <ResponsiveDialogContent phone="foot">
                        <DialogHeader>
                            <DialogTitle>
                                {__('Clear the saved pages?')}
                            </DialogTitle>
                            <DialogDescription>
                                {__(
                                    'Do this when a page looks out of date. Pages open a little slower until each has been visited once.',
                                )}
                            </DialogDescription>
                        </DialogHeader>
                        <DialogFooter>
                            <DialogClose asChild>
                                <Button type="button" variant="neutral">
                                    {__('Cancel')}
                                </Button>
                            </DialogClose>
                            <Button
                                type="button"
                                variant="primary"
                                data-test="tool-clear-confirm"
                                onClick={() => {
                                    setClearing(false);
                                    post('clear-cache');
                                }}
                            >
                                {__('Clear them')}
                            </Button>
                        </DialogFooter>
                    </ResponsiveDialogContent>
                </Dialog>
            </ListPage>
        </>
    );
}
