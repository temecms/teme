import { Link } from '@inertiajs/react';
import type { CSSProperties } from 'react';
import { FIGURE_DOTS } from '@/components/dashboard/site-figures';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { PublishingData, SiteFigure } from '@/types';

/** The site's figures this panel lists; reviews and comments that wait are Needs you's. */
const COUNTED = ['published', 'drafts', 'scheduled'];

/**
 * How much is published this week against last, a bar for each of eight
 * weeks, and how many are published, drafts and scheduled (issue 1900).
 */
export function PublishingPanel({
    data,
    figures,
}: {
    data: PublishingData;
    figures: SiteFigure[];
}) {
    const top = Math.max(...data.weeks, 1);
    const last = data.weeks.length - 1;

    return (
        <>
            <p className="text-small text-ink-2">
                <span className="text-title text-ink font-semibold tabular-nums">
                    {data.weeks[last].toLocaleString()}
                </span>{' '}
                {__('published this week')}{' '}
                <span className="text-ink-3 ms-1 whitespace-nowrap">
                    {__(':count last week', {
                        count: data.weeks[last - 1].toLocaleString(),
                    })}
                </span>
            </p>
            <div
                role="img"
                aria-label={__('Published a week for eight weeks: :weeks', {
                    weeks: data.weeks.join(', '),
                })}
                className="flex h-11 items-end gap-1"
            >
                {data.weeks.map((count, week) => (
                    <span
                        key={week}
                        className={cn(
                            'h-(--bar) min-h-0.5 flex-1 rounded-t-sm',
                            week === last ? 'bg-accent' : 'bg-surface-4',
                        )}
                        style={
                            {
                                '--bar': `${(count / top) * 100}%`,
                            } as CSSProperties
                        }
                    />
                ))}
            </div>
            <ul>
                {figures
                    .filter((figure) => COUNTED.includes(figure.key))
                    .map((figure) => {
                        const line = (
                            <>
                                <span
                                    aria-hidden="true"
                                    className={cn(
                                        'size-2 shrink-0 rounded-full',
                                        FIGURE_DOTS[figure.dot],
                                    )}
                                />
                                <span className="flex-1">
                                    {__(figure.label)}
                                </span>
                                <span className="text-ink font-medium tabular-nums">
                                    {figure.value.toLocaleString()}
                                </span>
                            </>
                        );
                        const row =
                            'text-small text-ink-2 flex min-h-9 items-center gap-2 max-md:min-h-11';

                        return (
                            <li
                                key={figure.key}
                                className="border-line border-t"
                            >
                                {figure.url === null ? (
                                    <span className={row}>{line}</span>
                                ) : (
                                    <Link
                                        href={figure.url}
                                        className={cn(row, 'hover:text-ink')}
                                    >
                                        {line}
                                    </Link>
                                )}
                            </li>
                        );
                    })}
            </ul>
        </>
    );
}
