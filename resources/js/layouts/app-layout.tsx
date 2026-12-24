import { usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import { CommandPalette } from '@/components/palette/command-palette';
import { ScreenParts } from '@/components/plugins/screen-parts';
import { ScreenVersion } from '@/components/plugins/screen-version';
import { SiteCopyBanner } from '@/components/site-copy-banner';
import { setAppearanceSaving, syncAppearance } from '@/hooks/use-appearance';
import AppLayoutTemplate from '@/layouts/app/app-sidebar-layout';
import { __ } from '@/lib/i18n';
import type { BreadcrumbItem } from '@/types';

export default function AppLayout({
    breadcrumbs = [],
    children,
}: {
    breadcrumbs?: BreadcrumbItem[];
    children: React.ReactNode;
}) {
    const { preferences, siteCopy, canPromoteSite } = usePage().props;
    const mode = preferences['appearance.mode'];

    // Signed in: the light or dark switch saves the person's preference.
    useEffect(() => {
        setAppearanceSaving(true);

        return () => setAppearanceSaving(false);
    }, []);

    // The person's saved appearance wins over this browser's hint, and a
    // change saved on the preferences screen shows without a reload.
    useEffect(() => {
        if (mode !== undefined) {
            syncAppearance(mode);
        }
    }, [mode]);

    return (
        <AppLayoutTemplate breadcrumbs={breadcrumbs}>
            {siteCopy && <SiteCopyBanner canPromote={canPromoteSite} />}
            <ScreenParts>
                <ScreenVersion>{children}</ScreenVersion>
            </ScreenParts>
            {/* Once, for every admin screen: ⌘K or Ctrl K, or the header's search. */}
            <CommandPalette />
        </AppLayoutTemplate>
    );
}
