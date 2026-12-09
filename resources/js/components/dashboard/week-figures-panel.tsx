import { Link, router } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { PluginMark } from '@/components/ui/plugin-mark';
import { formatTime } from '@/lib/dates';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { WeekFigures } from '@/types';

/** The line naming where the numbers come from and how late they are. */
function asOfLine(figures: WeekFigures): string {
    if (figures.freshness === 'hours') {
        return __('Figures arrive about 12 hours late');
    }

    return figures.freshness === 'live'
        ? __('Updated as they happen')
        : __('Updated every few minutes');
}

/** The change on last week as a signed whole percentage, or null with nothing to compare. */
function change(views: number, previous: number): string | null {
    if (previous === 0) {
        return null;
    }

    const percent = Math.round(((views - previous) / previous) * 100);

    return `${percent > 0 ? '+' : ''}${percent}%`;
}

/**
 * Home's This week panel: views with the change on last week, visitors,
 * a bar for each of the last seven days, the five most read items, and an
 * as-of line naming the source. It says what is missing when no source is
 * chosen, when nothing is counted yet and when the source didn't answer.
 */
export function WeekFiguresPanel({ figures }: { figures: WeekFigures }) {
    const [retrying, setRetrying] = useState(false);

    if (figures.state === 'off') {
        return (
            <div className="grid gap-3" data-test="week-off">
                <p className="text-small text-ink-2">
                    {__(
                        'No figures source is chosen, so views and visitors aren’t counted.',
                    )}
                </p>
                {figures.actions !== null && (
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline" size="sm">
                            <Link href={figures.actions.plugins}>
                                {__('Plugins')}
                            </Link>
                        </Button>
                        <Button asChild variant="outline" size="sm">
                            <Link href={figures.actions.choices}>
                                {__('Provider choices')}
                            </Link>
                        </Button>
                    </div>
                )}
            </div>
        );
    }

    const source = figures.source;
    const failing = figures.state === 'failing';
    const peak = Math.max(1, ...figures.days.map((day) => day.views));
    const late = figures.freshness === 'hours';
    const delta = change(figures.views, figures.previousViews);

    if (figures.state === 'new') {
        return (
            <p className="text-small text-ink-2" data-test="week-new">
                {__('No figures yet; counting started.')}
            </p>
        );
    }

    return (
        <div className="grid gap-4" data-test="week-figures">
            {failing && (
                <div
                    role="status"
                    className="text-small bg-warn-soft flex flex-wrap items-center gap-2 rounded-md px-3 py-2"
                    data-test="week-failing"
                >
                    <TriangleAlert aria-hidden="true" className="size-4" />
                    <span>
                        {__(
                            ':source didn’t answer at :failed; figures shown are from :ok',
                            {
                                source: source?.label ?? '',
                                failed:
                                    figures.failedAt === null
                                        ? ''
                                        : formatTime(figures.failedAt),
                                ok:
                                    figures.lastOkAt === null
                                        ? ''
                                        : formatTime(figures.lastOkAt),
                            },
                        )}
                    </span>
                    {figures.actions?.retry != null && (
                        <Button
                            size="sm"
                            variant="outline"
                            disabled={retrying}
                            onClick={() => {
                                setRetrying(true);
                                router.post(
                                    figures.actions?.retry ?? '',
                                    {},
                                    { onFinish: () => setRetrying(false) },
                                );
                            }}
                        >
                            {__('Try again')}
                        </Button>
                    )}
                </div>
            )}
            <div className={cn('grid gap-4', failing && 'opacity-60')}>
                <dl className="flex flex-wrap gap-8">
                    <div>
                        <dt className="text-small text-ink-3">{__('Views')}</dt>
                        <dd className="text-lg font-semibold tabular-nums">
                            {figures.views.toLocaleString()}
                            {delta !== null && (
                                <span className="text-small text-ink-3 ms-2 font-normal">
                                    {__(':change on last week', {
                                        change: delta,
                                    })}
                                </span>
                            )}
                        </dd>
                    </div>
                    {figures.visitors !== null && (
                        <div>
                            <dt className="text-small text-ink-3">
                                {__('Visitors')}
                            </dt>
                            <dd className="text-lg font-semibold tabular-nums">
                                {figures.visitors.toLocaleString()}
                            </dd>
                        </div>
                    )}
                </dl>
                <ol
                    className="flex h-16 items-end gap-1"
                    aria-label={__('Views each day this week')}
                >
                    {figures.days.map((day) => (
                        <li
                            key={day.day}
                            className="flex h-full flex-1 items-end"
                            title={`${day.day}: ${day.views.toLocaleString()}`}
                        >
                            <span
                                className={cn(
                                    'block w-full rounded-sm',
                                    day.today && late
                                        ? 'border-accent border border-dashed bg-transparent'
                                        : day.today
                                          ? 'bg-accent'
                                          : 'bg-ink-4',
                                )}
                                style={{
                                    height: `${Math.max(4, (day.views / peak) * 100)}%`,
                                }}
                            />
                        </li>
                    ))}
                </ol>
                {figures.top.length > 0 && (
                    <div>
                        <h3 className="text-small text-ink-3 mb-1">
                            {__('Most read this week')}
                        </h3>
                        <ol className="grid gap-1">
                            {figures.top.map((item) => (
                                <li
                                    key={item.id}
                                    className="text-small flex items-baseline justify-between gap-3"
                                >
                                    <Link
                                        href={item.url}
                                        className="min-w-0 truncate"
                                    >
                                        {item.title}
                                    </Link>
                                    <span className="tabular-nums">
                                        {item.views.toLocaleString()}
                                    </span>
                                </li>
                            ))}
                        </ol>
                    </div>
                )}
            </div>
            <p className="text-small text-ink-3 flex flex-wrap items-center gap-2">
                {source !== null && <PluginMark name={source.label} />}
                <span>{asOfLine(figures)}</span>
                <Link href={figures.postsUrl} className="ms-auto underline">
                    {__('See views in Posts')}
                </Link>
            </p>
        </div>
    );
}
