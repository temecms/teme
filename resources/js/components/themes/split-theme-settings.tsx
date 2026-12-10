import { ThemeSettings } from '@/components/themes/theme-settings';
import type { useDesignDraft } from '@/components/themes/use-design-draft';
import type { useLivePreview } from '@/components/themes/use-live-preview';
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
import type { LiveSettingsPage } from '@/types';

/**
 * The split view's left column above the fields: how many settings there
 * are, the search, and a chip for each group that jumps to it.
 */
export function LiveSettingsSide({
    page,
    design,
    live,
    name,
}: {
    page: LiveSettingsPage;
    design: ReturnType<typeof useDesignDraft>;
    live: ReturnType<typeof useLivePreview>;
    name: string;
}) {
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
        <div className="grid gap-4 p-4 pl-6">
            <div className="grid gap-3">
                <p className="text-small text-ink-2">
                    {__(
                        ':count settings in :groups. Changes show on the right as you make them; nothing reaches visitors until you save.',
                        { count: total, groups: sections.length },
                    )}
                </p>
                <Input
                    type="search"
                    aria-label={__('Search settings')}
                    placeholder={__('Search settings')}
                    value={live.query}
                    data-test="live-preview-search"
                    onChange={(event) => live.setQuery(event.target.value)}
                />
                <nav aria-label={__('Groups')} className="flex flex-wrap gap-2">
                    {sections.map((section) => (
                        <Button
                            key={section.id}
                            type="button"
                            size="sm"
                            variant="neutral"
                            className="rounded-full"
                            onClick={() =>
                                document
                                    .getElementById(section.id)
                                    ?.scrollIntoView({ behavior: 'smooth' })
                            }
                        >
                            {section.label}
                        </Button>
                    ))}
                </nav>
            </div>
            <ThemeSettings
                page={page}
                design={design}
                name={name}
                live={{
                    query: live.query,
                    onReloadingChange: () => live.setCovered(true),
                }}
            />
        </div>
    );
}

/** Asks before the workspace is closed with changes that aren't saved. */
export function CloseWithChangesDialog({
    open,
    onOpenChange,
    onClose,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onClose: () => void;
}) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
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
                        onClick={() => onOpenChange(false)}
                    >
                        {__('Stay')}
                    </Button>
                    <Button
                        type="button"
                        data-test="live-preview-close-anyway"
                        onClick={onClose}
                    >
                        {__('Close anyway')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
