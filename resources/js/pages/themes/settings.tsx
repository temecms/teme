import { Head, setLayoutProps, usePage } from '@inertiajs/react';
import { useState } from 'react';
import ThemesController from '@/actions/App/Http/Admin/ThemesController';
import { Workspace } from '@/components/patterns/workspace';
import { ActivateQuestion } from '@/components/themes/activate-question';
import {
    CloseWithChangesDialog,
    LiveSettingsSide,
} from '@/components/themes/split-theme-settings';
import {
    PreviewFootBar,
    PreviewFrame,
    PreviewTopBar,
} from '@/components/themes/theme-live-preview';
import { useDesignDraft } from '@/components/themes/use-design-draft';
import { useLivePreview } from '@/components/themes/use-live-preview';
import { useSectionCrumb } from '@/lib/crumbs';
import { __ } from '@/lib/i18n';
import { index as themesIndex } from '@/routes/themes';
import type { LiveSettingsPage } from '@/types';

/**
 * One theme's own settings beside the live site, drafted as they change
 * (issue 757): the theme in use's, saved for visitors with Save, and in the
 * same screen a theme only being previewed, whose changes are kept as they
 * are made and reach visitors when it is activated (issue 1750).
 */
export default function ThemeSettingsPage(page: LiveSettingsPage) {
    const { errors: pageErrors } = usePage().props;
    const design = useDesignDraft(page);
    const live = useLivePreview(page, design);
    const theme = page.themes.find((row) => row.code === page.theme);
    const name = theme?.name ?? page.theme;
    const active = page.themes.find((row) => row.state === 'active');
    const previewing = page.preview !== null;
    const [asking, setAsking] = useState(false);

    setLayoutProps({
        breadcrumbs: [
            useSectionCrumb('structure'),
            { title: __('Themes'), href: themesIndex() },
            {
                title: name,
                href: ThemesController.settings.url({ code: page.theme }),
            },
        ],
    });

    return (
        <Workspace
            label={__('Preview')}
            top={
                <PreviewTopBar
                    name={name}
                    active={theme?.state === 'active'}
                    preview={
                        previewing
                            ? {
                                  visitorsSee: active?.name ?? null,
                                  onActivate: () => setAsking(true),
                              }
                            : null
                    }
                    status={live.status}
                    pages={live.pages}
                    pageKey={live.pageKey}
                    onPage={live.changePage}
                    width={live.width}
                    onWidth={live.setWidth}
                    onClose={live.close}
                />
            }
            side={
                <LiveSettingsSide
                    page={page}
                    design={design}
                    live={live}
                    name={name}
                />
            }
            foot={
                previewing ? (
                    <p
                        data-test="live-preview-kept"
                        className="bg-surface border-edge text-small text-ink-2 border-t px-4 py-3"
                    >
                        {__(
                            'Kept as you go. Visitors see nothing until you activate :name.',
                            { name },
                        )}
                    </p>
                ) : (
                    <PreviewFootBar
                        count={live.count}
                        saving={
                            live.publishing || design.saveState === 'saving'
                        }
                        onDiscard={live.discard}
                        onSave={live.publish}
                    />
                )
            }
        >
            <Head title={__(':name settings', { name })} />
            <PreviewFrame
                url={live.frame?.url ?? null}
                reloads={live.frame?.n ?? 0}
                width={live.width}
                covered={live.covered}
                onLoaded={() => live.setCovered(false)}
                sameOrigin={live.sameOrigin}
                onOpenTab={() => void design.preview('site')}
            />
            <CloseWithChangesDialog
                open={live.asking}
                onOpenChange={live.setAsking}
                onClose={live.leave}
            />
            <ActivateQuestion
                target={asking ? { code: page.theme, name } : null}
                plan={page.switches[page.theme]}
                menus={page.menus}
                leaving={active?.name ?? null}
                hidden={page.hiddenCards}
                busy={design.activating !== null}
                error={pageErrors['groups.design.theme'] ?? pageErrors.theme}
                onConfirm={(code, choices) =>
                    void design.activateTheme(code, choices)
                }
                onCancel={() => setAsking(false)}
            />
        </Workspace>
    );
}
