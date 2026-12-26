import { router, setLayoutProps } from '@inertiajs/react';
import { AddExtension } from '@/components/extensions/add-extension';
import { useSectionCrumb } from '@/lib/crumbs';
import { __ } from '@/lib/i18n';
import { add as addTheme, index as themesIndex } from '@/routes/themes';
import type { ExtensionsData } from '@/types';

/**
 * Structure › Themes › Add a theme (issue 1758). An install ends on Themes,
 * where the new theme's card offers Activate and Preview.
 */
export default function AddTheme({
    themes,
    extensions,
}: {
    themes: { package: string; version: string; here: boolean }[];
    extensions: ExtensionsData;
}) {
    const title = __('Add a theme');

    setLayoutProps({
        breadcrumbs: [
            useSectionCrumb('structure'),
            { title: __('Themes'), href: themesIndex() },
            { title, href: addTheme() },
        ],
    });

    return (
        <AddExtension
            kind="theme"
            title={title}
            installed={themes}
            extensions={extensions}
            backHref={themesIndex.url()}
            onInstalled={() => router.visit(themesIndex.url())}
        />
    );
}
