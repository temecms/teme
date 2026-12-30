import { Head, Link, setLayoutProps } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { ListPage } from '@/components/patterns/list-page';
import { Panel } from '@/components/ui/panel';
import { StatusPill } from '@/components/ui/status-pill';
import { FindSetting } from '@/layouts/settings/find-setting';
import { __ } from '@/lib/i18n';
import { navIcon } from '@/lib/nav-icons';
import { index } from '@/routes/settings';

/** One Settings page's line, as the server lists it. */
type SettingsCard = {
    key: string;
    label: string;
    href: string;
    icon: string;
    line: string;
    heading: string;
    /** How it stands, for a page that must be set up. */
    state: { tone: 'ok' | 'danger'; words: string } | null;
};

/** Find a setting, and under it each subject with its pages. */
function Subjects({ cards }: { cards: SettingsCard[] }) {
    const headings = [...new Set(cards.map((card) => card.heading))];

    return (
        <div className="grid max-w-(--form-max) gap-8">
            <FindSetting />
            {headings.map((heading, place) => (
                <section
                    key={heading}
                    aria-labelledby={`settings-subject-${place}`}
                    className="grid gap-3"
                    data-test="settings-subject"
                >
                    <h2
                        id={`settings-subject-${place}`}
                        className="text-lead text-ink font-semibold"
                    >
                        {heading}
                    </h2>
                    <Panel className="overflow-hidden">
                        <ul>
                            {cards
                                .filter((card) => card.heading === heading)
                                .map((card) => {
                                    const Icon = navIcon(card.icon);

                                    return (
                                        <li
                                            key={card.key}
                                            className="border-line border-b last:border-b-0"
                                        >
                                            <Link
                                                href={card.href}
                                                data-test={`settings-card-${card.key}`}
                                                className="hover:bg-surface-2 focus-visible:outline-ring flex items-center gap-4 px-5 py-4 focus-visible:outline-2 focus-visible:-outline-offset-2"
                                            >
                                                <Icon
                                                    aria-hidden="true"
                                                    className="text-ink-3 size-5 shrink-0"
                                                />
                                                <span className="grid min-w-0 flex-1">
                                                    <span className="text-body text-ink font-semibold">
                                                        {card.label}
                                                    </span>
                                                    <span className="text-small text-ink-2">
                                                        {card.line}
                                                    </span>
                                                </span>
                                                {card.state !== null && (
                                                    <StatusPill
                                                        tone={card.state.tone}
                                                        className="shrink-0"
                                                    >
                                                        {card.state.words}
                                                    </StatusPill>
                                                )}
                                                <ChevronRight
                                                    aria-hidden="true"
                                                    className="text-ink-3 size-4 shrink-0 rtl:rotate-180"
                                                />
                                            </Link>
                                        </li>
                                    );
                                })}
                        </ul>
                    </Panel>
                </section>
            ))}
        </div>
    );
}

/**
 * Settings (issue 1336): Find a setting, then every Settings page the person
 * may open, listed under its subject. A line opens that page alone. A
 * plugin's settings are on the plugin's own page (issue 1758).
 */
export default function SettingsIndex({ cards }: { cards: SettingsCard[] }) {
    setLayoutProps({ breadcrumbs: [{ title: __('Settings'), href: index() }] });

    return (
        <>
            <Head title={__('Settings')} />

            <ListPage
                title={__('Settings')}
                description={__(
                    'How Teme itself behaves. A plugin’s settings are on its own page, under Plugins.',
                )}
            >
                <Subjects cards={cards} />
            </ListPage>
        </>
    );
}
