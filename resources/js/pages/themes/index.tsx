import { Head, Link, router, setLayoutProps, usePage } from '@inertiajs/react';
import ThemesController from '@/actions/App/Http/Admin/ThemesController';
import { Ellipsis, Plus } from 'lucide-react';
import { useEffect, useState } from 'react';
import { InstallNotices } from '@/components/extensions/install-notices';
import { useInstaller } from '@/components/extensions/installer';
import { useUndo } from '@/components/extensions/use-undo';
import { ConfirmAction } from '@/components/confirm-action';
import { ListPage } from '@/components/patterns/list-page';
import { ActivateQuestion } from '@/components/themes/activate-question';
import { DesignDraftBar } from '@/components/themes/design-draft-bar';
import { ThemeList } from '@/components/themes/theme-list';
import type { ThemeVersions } from '@/components/themes/theme-list';
import { useDesignDraft } from '@/components/themes/use-design-draft';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useSectionCrumb } from '@/lib/crumbs';
import { __ } from '@/lib/i18n';
import { show as showSettings } from '@/routes/settings';
import { add as addTheme, index as themesIndex } from '@/routes/themes';
import type { DesignPage, DesignTheme } from '@/types';

/** How often the page reads itself again while the installer works, in milliseconds. */
const POLL_MS = 4000;

/**
 * Structure › Themes: the active theme in a card of its own, the others in a
 * grid, a theme's preview, and a link into each theme's settings page
 * (issue 714). The draft they make waits here for Publish or Discard.
 */
export default function Design(page: DesignPage) {
    const { errors: pageErrors } = usePage().props;
    const design = useDesignDraft(page);
    const structureCrumb = useSectionCrumb('structure');
    const title = __('Themes');

    setLayoutProps({
        breadcrumbs: [structureCrumb, { title, href: themesIndex() }],
    });
    const active = page.themes.find((theme) => theme.state === 'active');
    const previewError = pageErrors['groups.design.theme'];
    // Every switch asks first, and says what comes along (issue 1750).
    const [switching, setSwitching] = useState<string | null>(null);
    const target = page.themes.find((theme) => theme.code === switching);
    // Leaving a preview drops what was changed in it, so that asks first too.
    const [stopping, setStopping] = useState<'stop' | 'customise' | null>(null);
    const customise = () => {
        if (active !== undefined) {
            router.visit(ThemesController.settings.url({ code: active.code }));
        }
    };
    const stop = (then: 'stop' | 'customise') => {
        setStopping(null);

        if (page.preview !== null) {
            design.stopPreview(
                page.preview.code,
                then === 'customise' ? customise : undefined,
            );
        }
    };
    const askToStop = (then: 'stop' | 'customise') =>
        page.preview?.changed === true ? setStopping(then) : stop(then);
    const installer = useInstaller(
        page.extensions,
        'theme',
        page.themes.flatMap((theme) =>
            theme.origin === 'extensions' && theme.package !== null
                ? [{ package: theme.package, version: theme.version }]
                : [],
        ),
    );

    const undo = useUndo(page.extensions, 'theme');
    const busy = page.extensions !== null && page.extensions.open !== null;

    // While the installer works, the notice and the cards follow it.
    useEffect(() => {
        if (!busy) {
            return;
        }

        const timer = window.setInterval(
            () => router.reload({ only: ['themes', 'extensions'] }),
            POLL_MS,
        );

        return () => window.clearInterval(timer);
    }, [busy]);

    /** A theme installed from here: what is known of its versions, as a plugin's row has it (issue 1754). */
    const versionsOf = (theme: DesignTheme): ThemeVersions | undefined => {
        const { extensions } = page;
        const pkg = theme.package;

        if (extensions === null || pkg === null) {
            return undefined;
        }

        const last = extensions.requests.find(
            (request) => request.package === pkg,
        );
        const change = () =>
            installer.openChange({
                action: 'update',
                kind: 'theme',
                package: pkg,
                label: theme.name,
                version: theme.version,
            });

        return {
            update: extensions.updates[pkg],
            active: extensions.active[pkg],
            earlier: extensions.earlier[pkg],
            failed: last?.status === 'failed' ? last : undefined,
            installerPresent: extensions.installerPresent,
            working: false,
            onUpdate: change,
            onRead: () => {
                const id = extensions.active[pkg]?.id ?? null;

                if (id !== null) {
                    installer.openRequest(id);
                }
            },
            onOpen: installer.openRequest,
        };
    };

    return (
        <ListPage
            title={title}
            description={__('How your site looks to visitors.')}
            actions={
                page.extensions !== null && (
                    <div className="flex flex-wrap gap-2">
                        {undo.item !== null && (
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        data-test="themes-more"
                                    >
                                        <Ellipsis aria-hidden="true" />
                                        {__('More')}
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    {undo.item}
                                </DropdownMenuContent>
                            </DropdownMenu>
                        )}
                        <Button asChild>
                            <Link href={addTheme()} data-test="themes-add">
                                <Plus aria-hidden="true" />
                                {__('Add theme')}
                            </Link>
                        </Button>
                    </div>
                )
            }
        >
            <Head title={title} />

            <p
                className="text-small text-ink-2"
                role="status"
                aria-live="polite"
            >
                {design.saveState === 'saving' && __('Saving the draft…')}
                {design.saveState === 'saved' && __('Saved as a draft.')}
                {design.saveState === 'failed' &&
                    __(
                        'Something didn’t go through. Fix any field marked below, then try again.',
                    )}
            </p>

            {page.extensions !== null && (
                <InstallNotices
                    data={page.extensions}
                    kind="theme"
                    rows={page.themes.flatMap((theme) =>
                        theme.package === null ? [] : [theme.package],
                    )}
                    onOpen={installer.openRequest}
                />
            )}

            <ThemeList
                themes={page.themes}
                onCustomise={
                    page.preview === null ? null : () => askToStop('customise')
                }
                regionCount={page.regions.regions.length}
                menuCount={page.preview === null ? page.slots.length : null}
                error={
                    previewError !== undefined && design.pressed !== null
                        ? { code: design.pressed, message: previewError }
                        : null
                }
                onPreview={(code) => void design.previewTheme(code)}
                onPreviewSite={() => void design.preview('site')}
                onStop={() => askToStop('stop')}
                onActivate={setSwitching}
                versionsOf={versionsOf}
                activating={design.activating}
                previewing={design.previewing}
                onChange={
                    page.extensions === null ? undefined : installer.openChange
                }
            />

            <div className="flex flex-wrap items-center gap-3">
                <p className="text-small text-ink-2">
                    {__(
                        'The site’s name, tagline and brand colour stay when you change theme.',
                    )}
                </p>
                <Button variant="neutral" size="sm" asChild>
                    <Link href={showSettings({ group: 'general' })}>
                        {__('Open Settings › General')}
                    </Link>
                </Button>
            </div>

            <ActivateQuestion
                target={
                    target === undefined || target.state === 'active'
                        ? null
                        : { code: target.code, name: target.name }
                }
                plan={switching === null ? undefined : page.switches[switching]}
                menus={page.menus}
                leaving={active?.name ?? null}
                hidden={page.hiddenCards}
                busy={design.activating !== null}
                error={previewError ?? pageErrors.theme}
                onConfirm={(code, choices) =>
                    void design.activateTheme(code, choices)
                }
                onPreview={(code) => {
                    setSwitching(null);
                    void design.previewTheme(code);
                }}
                onCancel={() => setSwitching(null)}
            />

            <ConfirmAction
                open={stopping !== null}
                onOpenChange={(open) => !open && setStopping(null)}
                title={__('Stop previewing :name?', {
                    name: page.preview?.name ?? '',
                })}
                description={__(
                    'What you changed in :name while previewing it is dropped. Visitors never saw it.',
                    { name: page.preview?.name ?? '' },
                )}
                confirmLabel={__('Stop previewing')}
                onConfirm={() => stopping !== null && stop(stopping)}
            />

            {design.draft !== null && page.preview === null && (
                <DesignDraftBar
                    draft={design.draft}
                    themeError={pageErrors.theme}
                    onPublish={() => void design.finish('publish')}
                    onDiscard={() => void design.finish('discard')}
                />
            )}
            {installer.sheets}
            {undo.dialog}
        </ListPage>
    );
}
