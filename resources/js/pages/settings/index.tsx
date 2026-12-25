import { Head, setLayoutProps } from '@inertiajs/react';
import { HubCard, HubPage } from '@/components/patterns/hub-page';
import { __ } from '@/lib/i18n';
import { navIcon } from '@/lib/nav-icons';
import { index } from '@/routes/settings';

/** One Settings page's card, as the server lists it. */
type SettingsCard = {
    key: string;
    label: string;
    href: string;
    icon: string;
    line: string;
    heading: string;
};

/**
 * The Settings hub: a card for each Settings page the person may open,
 * under "The site", "Writing and discussion" and "People and services". A
 * plugin's settings are on the plugin's own page (issue 1758).
 */
export default function SettingsIndex({ cards }: { cards: SettingsCard[] }) {
    setLayoutProps({ breadcrumbs: [{ title: __('Settings'), href: index() }] });

    const headings = [...new Set(cards.map((card) => card.heading))];

    return (
        <>
            <Head title={__('Settings')} />

            <HubPage
                title={__('Settings')}
                description={__(
                    'How the site behaves. Each group of settings has its own page and its own permission.',
                )}
                sections={headings.map((heading) => ({
                    heading,
                    cards: cards
                        .filter((card) => card.heading === heading)
                        .map((card) => (
                            <HubCard
                                key={card.key}
                                href={card.href}
                                icon={navIcon(card.icon)}
                                title={card.label}
                                description={card.line}
                                testId={`settings-card-${card.key}`}
                            />
                        )),
                }))}
            />
        </>
    );
}
