// IBM Plex, bundled by Vite into the build (I-196). No font service is
// contacted. Each import carries a unicode-range per alphabet, so a browser
// fetches Latin Extended only when a page has a character that needs it.
import '@fontsource-variable/ibm-plex-sans/wght.css';
import '@fontsource/ibm-plex-serif/400.css';
import '@fontsource/ibm-plex-serif/400-italic.css';
import '@fontsource/ibm-plex-serif/600.css';
import '@fontsource/ibm-plex-mono/400.css';
import '@fontsource/ibm-plex-mono/500.css';
import { createInertiaApp, router } from '@inertiajs/react';
import { ConnectionNotice } from '@/components/connection-notice';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AccountLayout from '@/layouts/account/layout';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { installConnectionRecovery } from '@/lib/connection-recovery';
import { installHistoryGuard } from '@/lib/history-guard';
import { setDateContext } from '@/lib/dates';
import { setWords } from '@/lib/i18n';
import { shareKit } from '@/kit/share';

// The site's own title, from the shared props: every tab names it (issue 167).
let siteName = '';

/** The site's title, kept for the tab's title callback. */
function setSiteName(name: unknown): void {
    siteName = typeof name === 'string' ? name.trim() : '';
}

// The page's own part of the tab's title, and the site title it was last written with.
let pageTitle = '';
let titledWith = '';

/** `{page} - {site}`, or the site alone; Teme only while the site has no title. */
function tabTitle(title: string): string {
    const site = siteName !== '' ? siteName : 'Teme';
    pageTitle = title;
    titledWith = siteName;

    return title === '' || title === site ? site : `${title} - ${site}`;
}

// The admin's React and kit, for a plugin's own pages (issue 821), before any page is drawn.
shareKit();
// Before Inertia's own popstate listener, so the editor can hold Back.
installHistoryGuard();
// Before the first visit, so a reply that is not Teme's page never reaches the overlay.
installConnectionRecovery();

void createInertiaApp({
    title: (title) => tabTitle(title),
    layout: (name) => {
        switch (true) {
            case name.startsWith('auth/'):
                // AuthPage is each sign-in page's own frame.
                return null;
            case name.startsWith('account/'):
                return [AppLayout, AccountLayout];
            case name === 'settings/index':
                // The Settings hub is a hub, outside the Settings frame.
                return AppLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app, { page }) {
        // The first page's words, zone, language and site title, before anything is drawn.
        setWords(page.props.i18n);
        setSiteName(page.props.name);
        setDateContext(page.props.siteTimezone, page.props.i18n?.locale);

        return (
            <TooltipProvider delayDuration={0}>
                {app}
                <Toaster />
                <ConnectionNotice />
            </TooltipProvider>
        );
    },
    progress: {
        // Inertia writes this into the progress bar's CSS, so a token works.
        color: 'var(--accent)',
    },
});

// Every later page's words, zone, language and site title, before it is drawn: the same while the catalogue is unchanged.
router.on('beforeUpdate', (event) => {
    setWords(event.detail.page.props.i18n);
    setSiteName(event.detail.page.props.name);
    setDateContext(
        event.detail.page.props.siteTimezone,
        event.detail.page.props.i18n?.locale,
    );
});

// A save that answers with the same page draws no new head: a renamed site still reaches the tab.
router.on('success', () => {
    if (siteName !== titledWith) {
        document.title = tabTitle(pageTitle);
    }
});

initializeTheme();
