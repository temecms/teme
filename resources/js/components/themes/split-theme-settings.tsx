import { Head, router, setLayoutProps } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { toast } from 'sonner';
import { useCallback, useEffect, useRef, useState } from 'react';
import ThemesController from '@/actions/App/Http/Admin/ThemesController';
import { send } from '@/components/editor/editor-http';
import { showToast } from '@/components/flash-toast';
import { ThemeSettings } from '@/components/themes/theme-settings';
import {
    PreviewFootBar,
    PreviewFrame,
    PreviewTopBar,
} from '@/components/themes/theme-live-preview';
import type { PreviewWidth } from '@/components/themes/theme-live-preview';
import { useDesignDraft } from '@/components/themes/use-design-draft';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { __ } from '@/lib/i18n';
import { index as themesIndex } from '@/routes/themes';
import type { LiveSettingsPage } from '@/types';

/**
 * The active theme's settings page as a split view: grouped, searchable
 * settings on the left, the live site on the right in a frame from a signed
 * preview link, and a foot bar for what waits to go live. Every change is
 * drafted as it is made and the frame reloads; nothing reaches visitors
 * until Save.
 */
export function SplitThemeSettings(page: LiveSettingsPage) {
    const design = useDesignDraft(page);
    const theme = page.themes.find((row) => row.code === page.theme);
    const name = theme?.name ?? page.theme;
    const active = theme?.state === 'active';
    const [query, setQuery] = useState('');
    const [pageKey, setPageKey] = useState(page.previewPages[0]?.key ?? 'site');
    const [width, setWidth] = useState<PreviewWidth>('desktop');
    const [frame, setFrame] = useState<{ url: string; n: number } | null>(null);
    const frameUrl = frame?.url ?? null;
    const [covered, setCovered] = useState(false);
    const [asking, setAsking] = useState(false);
    const [publishing, setPublishing] = useState(false);
    const latest = useRef(0);

    // The screen draws over the admin's own frame, as the editor does.
    setLayoutProps({ breadcrumbs: [] });

    // What it covers is taken out of reach, and the landmark it sits in is
    // named, so the site in the frame doesn't repeat a nameless header and main.
    useEffect(() => {
        const header = document.querySelector('[data-slot="app-header"]');
        const main = document.getElementById('main-content');

        header?.setAttribute('inert', '');
        header?.setAttribute('aria-hidden', 'true');
        main?.setAttribute('aria-label', __('Theme settings'));

        return () => {
            header?.removeAttribute('inert');
            header?.removeAttribute('aria-hidden');
            main?.removeAttribute('aria-label');
        };
    }, []);

    const path =
        page.previewPages.find((row) => row.key === pageKey)?.path ?? '/';
    const count = design.draft?.count ?? 0;

    /** A signed link to the chosen page with the drafts shown; the frame reloads on it. */
    const refresh = useCallback(async () => {
        const mine = ++latest.current;

        await design.save();

        const answer = await send(ThemesController.previewLink(), {
            path,
            embed: true,
        });

        if (mine !== latest.current) {
            return;
        }

        if (answer.status < 400 && typeof answer.body.url === 'string') {
            const url = answer.body.url;

            // A new key every time: two links made in one second are the same address.
            setFrame((current) => ({ url, n: (current?.n ?? 0) + 1 }));
        } else {
            setCovered(false);
        }
        // design.save is stable; the draft and the page decide when to refresh.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [path]);

    // Each saved change, a publish and a discard land here as a new draft.
    useEffect(() => {
        void refresh();
    }, [refresh, design.draft]);

    const sameOrigin =
        frameUrl === null ||
        new URL(frameUrl).origin === window.location.origin;

    const openTab = () => void design.preview('site');

    const close = () => {
        if (count > 0) {
            setAsking(true);

            return;
        }

        router.visit(themesIndex());
    };

    const publish = () => {
        setPublishing(true);
        setCovered(true);
        design.finish('publish', () => setPublishing(false));
    };

    const discard = () => {
        const held = design.draft?.values ?? {};

        setCovered(true);
        design.finish('discard', () => {
            // The same words, with an Undo, in place of the server's own toast.
            toast.dismiss();
            showToast({
                type: 'success',
                message: __('Unpublished design changes discarded.'),
                action: {
                    label: __('Undo'),
                    onClick: () => {
                        void send(ThemesController.saveDraft(), {
                            groups: held,
                        }).then(() => router.reload());
                    },
                },
            });
        });
    };

    const status =
        design.saveState === 'saving'
            ? __('Saving the draft…')
            : design.saveState === 'failed'
              ? __(
                    'Something didn’t go through. Fix any field marked, then try again.',
                )
              : count > 0 || Object.keys(design.edits).length > 0
                ? __('Unsaved changes')
                : '';

    const sections = [
        { id: 'theme-settings-logo-and-icon', label: __('Logo and icon') },
        ...(
            [
                ['site', __('Site')],
                ['latest', __('Latest posts')],
                ['content', __('Content')],
                ['archive', __('Archive')],
            ] as const
        )
            .filter(([key]) => page.fieldsets[key].length > 0)
            .map(([key, label]) => ({ id: `theme-settings-${key}`, label })),
        ...(page.slots.length > 0
            ? [{ id: 'theme-settings-menus', label: __('Menus') }]
            : []),
        { id: 'theme-settings-regions', label: __('Regions') },
    ];
    const total = Object.values(page.fieldsets).reduce(
        (sum, fields) => sum + fields.length,
        0,
    );

    return (
        <div
            data-test="split-theme-settings"
            className="bg-page fixed inset-0 z-(--z-workspace) flex flex-col"
        >
            <Head title={__(':name settings', { name })} />
            <PreviewTopBar
                name={name}
                active={active}
                status={status}
                pages={page.previewPages}
                pageKey={pageKey}
                onPage={(key) => {
                    setCovered(true);
                    setPageKey(key);
                }}
                width={width}
                onWidth={setWidth}
                onClose={close}
            />
            <div className="grid min-h-0 flex-1 lg:grid-cols-[minmax(340px,440px)_1fr]">
                <div className="border-edge flex min-h-0 flex-col border-r">
                    <div className="grid gap-3 p-4">
                        <p className="text-small text-ink-2">
                            {__(
                                ':count settings in :groups. Changes show on the right as you make them; nothing reaches visitors until you save.',
                                { count: total, groups: sections.length },
                            )}
                        </p>
                        <div className="relative">
                            <Search
                                aria-hidden="true"
                                className="text-ink-3 absolute top-1/2 left-3 size-4 -translate-y-1/2"
                            />
                            <Input
                                type="search"
                                aria-label={__('Search settings')}
                                placeholder={__('Search settings')}
                                value={query}
                                className="pl-9"
                                data-test="live-preview-search"
                                onChange={(event) =>
                                    setQuery(event.target.value)
                                }
                            />
                        </div>
                        <nav
                            aria-label={__('Groups')}
                            className="flex flex-wrap gap-1.5"
                        >
                            {sections.map((section) => (
                                <button
                                    key={section.id}
                                    type="button"
                                    className="bg-surface-3 text-small text-ink-2 hover:text-ink focus-visible:outline-ring rounded-full px-2.5 py-1 font-medium focus-visible:outline-2"
                                    onClick={() =>
                                        document
                                            .getElementById(section.id)
                                            ?.scrollIntoView({
                                                behavior: 'smooth',
                                            })
                                    }
                                >
                                    {section.label}
                                </button>
                            ))}
                        </nav>
                    </div>
                    <div className="min-h-0 flex-1 overflow-y-auto px-4 pb-4 pl-6">
                        <ThemeSettings
                            page={page}
                            design={design}
                            name={name}
                            live={{
                                query,
                                onReloadingChange: () => setCovered(true),
                            }}
                        />
                    </div>
                    <PreviewFootBar
                        count={count}
                        saving={publishing || design.saveState === 'saving'}
                        themeError={undefined}
                        onDiscard={discard}
                        onSave={publish}
                    />
                </div>
                <PreviewFrame
                    url={frameUrl}
                    reloads={frame?.n ?? 0}
                    width={width}
                    covered={covered}
                    onLoaded={() => setCovered(false)}
                    sameOrigin={sameOrigin}
                    onOpenTab={openTab}
                />
            </div>
            <Dialog open={asking} onOpenChange={setAsking}>
                <DialogContent size="sm" data-test="live-preview-close-dialog">
                    <DialogHeader>
                        <DialogTitle>
                            {__('Close with changes that aren’t saved?')}
                        </DialogTitle>
                    </DialogHeader>
                    <p className="text-body text-ink-2">
                        {__(
                            'They stay as a draft you can come back to, but visitors don’t see them until you save.',
                        )}
                    </p>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="neutral"
                            onClick={() => setAsking(false)}
                        >
                            {__('Stay')}
                        </Button>
                        <Button
                            type="button"
                            data-test="live-preview-close-anyway"
                            onClick={() => router.visit(themesIndex())}
                        >
                            {__('Close anyway')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}
