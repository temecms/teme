import { Head, Link, router, setLayoutProps } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { toast } from 'sonner';
import { AddExtension } from '@/components/extensions/add-extension';
import { ListPage } from '@/components/patterns/list-page';
import { Button } from '@/components/ui/button';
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
        <ListPage
            title={title}
            description={
                extensions.directory
                    ? __('Add a theme from Teme’s directory, a file or GitHub.')
                    : __('Add a theme from a file or from GitHub.')
            }
            actions={
                <Button variant="neutral" asChild>
                    <Link href={themesIndex.url()} data-test="add-back">
                        <ArrowLeft aria-hidden="true" />
                        {__('Your themes')}
                    </Link>
                </Button>
            }
        >
            <Head title={title} />
            <AddExtension
                kind="theme"
                title={title}
                installed={themes}
                extensions={extensions}
                onInstalled={({ label }) => {
                    // A copy of Themes loaded ahead, from before the install, lacks the new theme (issue 1931).
                    router.flushAll();
                    router.visit(themesIndex.url(), {
                        onSuccess: () => {
                            toast.success(
                                __(':name is installed.', { name: label }),
                            );
                        },
                    });
                }}
            />
        </ListPage>
    );
}
