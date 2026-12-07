import { __, __n } from '@/lib/i18n';
import type { SiteAnalysisView } from '@/types/import';

/**
 * The plan's line for posts and pages in a status Teme has no word for: they
 * come across as drafts, and the import never publishes them (issue 967).
 */
export function OtherStatusesLine({
    statuses,
    hidden = false,
}: {
    statuses: SiteAnalysisView['otherStatuses'];
    /** Drafts, or posts and pages, are left behind on Choose: nothing comes across, so nothing is promised. */
    hidden?: boolean;
}) {
    if (statuses === null || statuses === undefined || hidden) {
        return null;
    }

    const names = statuses.more
        ? __(':names and others', { names: statuses.names.join(', ') })
        : statuses.names.join(', ');

    if (!statuses.comes) {
        return (
            <p data-test="import-other-statuses">
                <strong>
                    {__n(
                        ':count post in another status (:names) stays on the old site.|:count posts in other statuses (:names) stay on the old site.',
                        statuses.count,
                        { count: statuses.count.toLocaleString(), names },
                    )}
                </strong>{' '}
                {__(
                    'Update Teme Companion to 0.4.0 or later to bring them across as drafts.',
                )}
            </p>
        );
    }

    return (
        <p data-test="import-other-statuses">
            <strong>
                {__n(
                    ':count post in another status (:names) comes across as a draft.|:count posts in other statuses (:names) come across as drafts.',
                    statuses.count,
                    { count: statuses.count.toLocaleString(), names },
                )}
            </strong>{' '}
            {__(
                'Their words, author and dates are kept. Teme never publishes them for you.',
            )}
        </p>
    );
}
