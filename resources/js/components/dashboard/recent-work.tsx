import { Link } from '@inertiajs/react';
import { useState } from 'react';
import { PanelAside } from '@/components/dashboard/panel-aside';
import { Segmented, SegmentedItem } from '@/components/ui/segmented';
import { formatAgo } from '@/lib/dates';
import { __ } from '@/lib/i18n';
import { shownTitle } from '@/lib/titles';
import type { WorkData } from '@/types';

/** Where one of the person's own items stands, and since when. */
function standing(item: WorkData['mine'][number]): string {
    const ago = formatAgo(item.at);

    switch (item.state) {
        case 'returned':
            return __('Came back to you :ago', { ago });
        case 'review':
            return __('Sent for review :ago', { ago });
        case 'scheduled':
            return __('Scheduled · you edited it :ago', { ago });
        case 'published':
            return __('Published :ago', { ago });
        case 'changed':
            return __('Published · you changed it :ago', { ago });
        case 'draft':
            return __('Draft · you edited it :ago', { ago });
    }
}

/** What someone did, as one sentence. */
function deed(event: NonNullable<WorkData['everyones']>[number]): string {
    const words = {
        name: event.by ?? __('Someone'),
        title: shownTitle(event.title),
    };

    switch (event.did) {
        case 'published':
            return event.by === null
                ? __('“:title” was published', words)
                : __('“:title” by :name was published', words);
        case 'submitted':
            return __(':name sent “:title” for review', words);
        case 'changed':
            return __(':name changed “:title”', words);
    }
}

/**
 * What the person worked on last, each item once and with where it stands;
 * and, for whoever works on everyone's posts, what happened last across the
 * site (issue 1900).
 */
export function RecentWork({ data }: { data: WorkData }) {
    const [whose, setWhose] = useState<'mine' | 'everyones'>('mine');
    const rows =
        whose === 'everyones' && data.everyones !== null
            ? data.everyones.map((event) => ({
                  id: event.id,
                  url: event.url,
                  title: deed(event),
                  line: formatAgo(event.at),
              }))
            : data.mine.map((item) => ({
                  id: item.id,
                  url: item.url,
                  title: shownTitle(item.title),
                  line: standing(item),
              }));

    return (
        <>
            {data.everyones !== null && (
                <PanelAside>
                    <Segmented
                        aria-label={__('Whose work')}
                        value={whose}
                        onValueChange={(next) =>
                            setWhose(next as 'mine' | 'everyones')
                        }
                    >
                        <SegmentedItem value="mine">
                            {__('Yours')}
                        </SegmentedItem>
                        <SegmentedItem value="everyones">
                            {__('Everyone’s')}
                        </SegmentedItem>
                    </Segmented>
                </PanelAside>
            )}
            {rows.length === 0 ? (
                <p className="text-small text-ink-2">
                    {__('Nothing yet. What you write shows here.')}
                </p>
            ) : (
                <ul data-test={`work-${whose}`}>
                    {rows.map((row) => (
                        <li
                            key={row.id}
                            className="border-line flex flex-wrap items-baseline justify-between gap-x-4 border-t py-2 first:border-t-0 first:pt-0 last:pb-0"
                        >
                            <Link
                                href={row.url}
                                className="text-body text-ink min-w-0 font-medium break-words hover:underline"
                            >
                                {row.title}
                            </Link>
                            <span className="text-small text-ink-2">
                                {row.line}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
        </>
    );
}
