import { DashboardPanelRows } from '@/components/dashboard/dashboard-panel';
import { LatestPosts } from '@/components/dashboard/latest-posts';
import { NeedsYou } from '@/components/dashboard/needs-you';
import { NewComments } from '@/components/dashboard/new-comments';
import { PluginPanelBlocks } from '@/components/dashboard/plugin-panel-blocks';
import { PublishingPanel } from '@/components/dashboard/publishing-panel';
import { QuickDraft } from '@/components/dashboard/quick-draft';
import { ReadersPanel } from '@/components/dashboard/readers-panel';
import { RecentWork } from '@/components/dashboard/recent-work';
import { SiteHealth } from '@/components/dashboard/site-health';
import { PluginSpot } from '@/components/plugins/plugin-spot';
import { spotFailure } from '@/components/plugins/plugin-spots';
import { Skeleton } from '@/components/ui/skeleton';
import { __ } from '@/lib/i18n';
import type {
    DashboardCatalogueEntry,
    DashboardPanelData,
    LatestData,
    NeedsData,
    NewCommentsData,
    PublishingData,
    ReaderFigures,
    SiteFigure,
    SiteHealthData,
    WorkData,
} from '@/types';

/** What some panels draw beside their own data: what the page has for all of them. */
export type HomeShared = {
    figures: SiteFigure[];
    month: ReaderFigures | undefined;
    /** Whether this Home shows Needs you, where the site's problems then stand. */
    needsShown: boolean;
};

/** A panel's body by its kind; a panel just added shows its frame until its data arrives. */
export function HomePanelBody({
    entry,
    panel,
    shared,
}: {
    entry: DashboardCatalogueEntry;
    panel: DashboardPanelData | null;
    shared: HomeShared;
}) {
    const name = __(entry.label);
    const waiting = <Skeleton className="h-24 w-full" />;
    const data = panel?.data ?? null;

    switch (entry.kind) {
        case 'quick-draft':
            return <QuickDraft />;
        case 'figures':
            if (panel?.figures === undefined) {
                return waiting;
            }

            return panel.figures.state === 'off' ? (
                <p className="text-small text-ink-2">
                    {__('Nothing counts readers yet.')}
                </p>
            ) : (
                <ReadersPanel week={panel.figures} month={shared.month} />
            );
        case 'part':
            return panel?.part === undefined ? null : (
                <PluginSpot<object>
                    spot={panel.part}
                    given={{}}
                    failure={spotFailure(panel.part)}
                />
            );
        case 'plugin':
            return (
                <PluginPanelBlocks blocks={panel?.blocks ?? []} label={name} />
            );
        case 'rows':
            return (
                <DashboardPanelRows
                    rows={panel?.rows ?? []}
                    seeAll={panel?.seeAll ?? null}
                    label={name}
                    whenEmpty={
                        entry.key === 'scheduled'
                            ? __(
                                  'Nothing is scheduled. A post with a date in the future shows here.',
                              )
                            : undefined
                    }
                />
            );
    }

    if (data === null) {
        return waiting;
    }

    switch (entry.kind) {
        case 'needs':
            return <NeedsYou data={data as NeedsData} />;
        case 'latest':
            return <LatestPosts data={data as LatestData} />;
        case 'work':
            return <RecentWork data={data as WorkData} />;
        case 'publishing':
            return (
                <PublishingPanel
                    data={data as PublishingData}
                    figures={shared.figures}
                />
            );
        case 'comments':
            return <NewComments data={data as NewCommentsData} />;
        case 'site-status':
            return (
                <SiteHealth
                    data={data as SiteHealthData}
                    needsShown={shared.needsShown}
                />
            );
    }
}
