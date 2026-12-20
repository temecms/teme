import { Link, usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import { CommandPalette } from '@/components/palette/command-palette';
import { Notice } from '@/components/ui/notice';
import { TextButton } from '@/components/ui/text-button';
import { setAppearanceSaving, syncAppearance } from '@/hooks/use-appearance';
import AppLayoutTemplate from '@/layouts/app/app-sidebar-layout';
import { __ } from '@/lib/i18n';
import { show as makeReal } from '@/routes/site-promotion';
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
            {siteCopy && (
                <Notice
                    tone="warn"
                    action={
                        canPromoteSite ? (
                            <TextButton asChild>
                                <Link href={makeReal()}>
                                    {__('Make this the real site')}
                                </Link>
                            </TextButton>
                        ) : undefined
                    }
                >
                    {__(
                        'This site is a copy. It sends no email, publishes nothing on a schedule and stays out of search engines.',
                    )}
                </Notice>
            )}
            {children}
            {/* Once, for every admin screen: ⌘K or Ctrl K, or the header's search. */}
            <CommandPalette />
        </AppLayoutTemplate>
    );
}
