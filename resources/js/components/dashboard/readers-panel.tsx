import { Link, router } from '@inertiajs/react';
import { useState, type CSSProperties } from 'react';
import { PanelAside } from '@/components/dashboard/panel-aside';
import { Button } from '@/components/ui/button';
import { Notice } from '@/components/ui/notice';
import { PluginMark } from '@/components/ui/plugin-mark';
import { Segmented, SegmentedItem } from '@/components/ui/segmented';
import { adminLocale, formatSince } from '@/lib/dates';
import { __ } from '@/lib/i18n';
import { shownTitle } from '@/lib/titles';
import { cn } from '@/lib/utils';
import type { ReaderFigures } from '@/types';

/** The line naming where the numbers come from and how late they are. */
function asOfLine(figures: ReaderFigures): string {
    if (figures.freshness === 'hours') {
        return __(':source’s figures arrive about 12 hours late', {
            source: figures.source?.label ?? '',
        });
    }

    return figures.freshness === 'live'
        ? __('Updated as they happen')
        : __('Updated every few minutes');
}

/** The change on the days before as a signed whole percentage, or null with nothing to compare. */
function change(now: number, before: number | null): string | null {
    if (before === null || before === 0) {
        return null;
    }

    const percent = Math.round(((now - before) / before) * 100);

    return `${percent > 0 ? '+' : ''}${percent}%`;
}

/** A bar's name: the day of the week, or the days of the week it adds up. */
function barName(bar: ReaderFigures['days'][number], span: 7 | 28): string {
    const at = (day: string) => new Date(`${day}T00:00:00Z`);

    return span === 7
        ? new Intl.DateTimeFormat(adminLocale(), {
              weekday: 'short',
              timeZone: 'UTC',
          }).format(at(bar.day))
        : new Intl.DateTimeFormat(adminLocale(), {
              day: 'numeric',
              month: 'short',
              timeZone: 'UTC',
          }).formatRange(at(bar.day), at(bar.until));
}

/** One figure with its change on as many days before. */
function Total({
    label,
    value,
    before,
}: {
    label: string;
    value: number;
    before: number | null;
}) {
    const delta = change(value, before);

    return (
        <div>
            <dt className="text-small text-ink-2">{label}</dt>
            <dd className="text-title font-semibold tabular-nums">
                {value.toLocaleString()}
                {delta !== null && (
                    <span className="text-small text-ink-2 ms-2 font-normal">
                        {delta}
                        <span className="sr-only">
                            {' '}
                            {__('on the days before')}
                        </span>
                    </span>
                )}
            </dd>
        </div>
    );
}

/** A bar for each day, or each week of 28 days, its number above it on hover. */
function Bars({ figures }: { figures: ReaderFigures }) {
    const top = Math.max(...figures.days.map((bar) => bar.views), 1);
    const bars = figures.days.map((bar) => ({
        ...bar,
        name: barName(bar, figures.span),
    }));

    return (
        <div
            role="img"
            aria-label={__('Views: :bars', {
                bars: bars
                    .map((bar) => `${bar.name} ${bar.views.toLocaleString()}`)
                    .join(', '),
            })}
            className="flex h-32 items-stretch gap-2"
        >
            {bars.map((bar) => (
                <div
                    key={bar.day}
                    className="group text-caption flex min-w-0 flex-1 flex-col text-center"
                >
                    <span className="text-ink-2 tabular-nums opacity-0 group-hover:opacity-100">
                        {bar.views.toLocaleString()}
                    </span>
                    <span className="flex min-h-0 flex-1 items-end">
                        <span
                            className={cn(
                                'h-(--bar) min-h-0.5 w-full rounded-t-sm',
                                // The day the numbers still arrive for is only drawn round.
                                bar.today && figures.freshness === 'hours'
                                    ? 'border-accent border border-dashed'
                                    : 'bg-accent',
                            )}
                            style={
                                {
                                    '--bar': `${(bar.views / top) * 100}%`,
                                } as CSSProperties
                            }
                        />
                    </span>
                    <span className="text-ink-3 mt-1 whitespace-nowrap">
                        {bar.name}
                    </span>
                </div>
            ))}
        </div>
    );
}

/** The source didn't answer: since when, and Try again for whoever manages plugins. */
function Failing({ figures }: { figures: ReaderFigures }) {
    const [retrying, setRetrying] = useState(false);
    const retry = figures.actions?.retry ?? null;

    return (
        <Notice
            tone="warn"
            role="status"
            data-test="readers-failing"
            action={
                retry !== null ? (
                    <Button
                        size="sm"
                        variant="outline"
                        disabled={retrying}
                        onClick={() => {
                            setRetrying(true);
                            router.post(
                                retry,
                                {},
                                { onFinish: () => setRetrying(false) },
                            );
                        }}
                    >
                        {__('Try again')}
                    </Button>
                ) : undefined
            }
        >
            {__(
                ':source didn’t answer at :failed; figures shown are from :ok',
                {
                    source: figures.source?.label ?? '',
                    failed:
                        figures.failedAt === null
                            ? ''
                            : formatSince(figures.failedAt),
                    ok:
                        figures.lastOkAt === null
                            ? ''
                            : formatSince(figures.lastOkAt),
                },
            )}
        </Notice>
    );
}

/** What is read most, with its views. */
function MostRead({ figures }: { figures: ReaderFigures }) {
    if (figures.top.length === 0) {
        return null;
    }

    return (
        <div className="min-w-0">
            <h4 className="text-small text-ink-2 mb-1 font-medium">
                {__('Most read')}
            </h4>
            <ol>
                {figures.top.map((item) => (
                    <li
                        key={item.id}
                        className="border-line text-small flex items-baseline justify-between gap-3 border-t py-2 first:border-t-0"
                    >
                        <Link
                            href={item.url}
                            className="text-ink min-w-0 font-medium break-words hover:underline"
                        >
                            {shownTitle(item.title)}
                        </Link>
                        <span className="text-ink-2 tabular-nums">
                            {item.views.toLocaleString()}
                        </span>
                    </li>
                ))}
            </ol>
        </div>
    );
}

/**
 * Nothing counts readers: one line, which HomePanel draws without a heading,
 * and the button for whoever may choose what counts them.
 */
export function ReadersOff({
    figures,
    labelId,
}: {
    figures: ReaderFigures;
    labelId: string;
}) {
    return (
        <div
            className="flex flex-wrap items-center justify-between gap-x-4 gap-y-3"
            data-test="readers-off"
        >
            <div className="min-w-0 flex-1 basis-70">
                <h3 id={labelId} className="text-body font-semibold">
                    {__('Readers')}
                </h3>
                <p className="text-small text-ink-2">
                    {__(
                        'See how many people read the site, and what they read most. Nothing counts them yet.',
                    )}
                </p>
            </div>
            {figures.actions !== null && (
                <Button asChild variant="neutral" size="sm">
                    <Link href={figures.actions.choices}>
                        {__('Choose what counts them')}
                    </Link>
                </Button>
            )}
        </div>
    );
}

/**
 * Home's Readers panel (issues 609 and 1900): views and visitors with their
 * change, a bar for each day and what is read most, over 7 or 28 days, and a
 * line naming the source. The 28 days are read when first asked for.
 */
export function ReadersPanel({
    week,
    month,
}: {
    week: ReaderFigures;
    month: ReaderFigures | undefined;
}) {
    const [span, setSpan] = useState<7 | 28>(7);
    const [asking, setAsking] = useState(false);

    if (week.state === 'new') {
        return (
            <p className="text-small text-ink-2" data-test="readers-new">
                {__('No figures yet; counting started.')}
            </p>
        );
    }

    const choose = (next: 7 | 28) => {
        setSpan(next);

        if (next === 28 && month === undefined) {
            setAsking(true);
            router.reload({
                only: ['month'],
                onFinish: () => setAsking(false),
            });
        }
    };
    // The week stays until the 28 days arrive, dimmed, so nothing jumps.
    const figures = span === 28 && month !== undefined ? month : week;

    return (
        <div className="grid gap-4" data-test="readers" aria-busy={asking}>
            <PanelAside>
                <Segmented
                    aria-label={__('Period')}
                    value={String(asking ? span : figures.span)}
                    onValueChange={(next) => choose(next === '28' ? 28 : 7)}
                >
                    <SegmentedItem value="7">{__('7 days')}</SegmentedItem>
                    <SegmentedItem value="28">{__('28 days')}</SegmentedItem>
                </Segmented>
            </PanelAside>
            {figures.state === 'failing' && <Failing figures={figures} />}
            <div
                className={cn(
                    'grid gap-x-8 gap-y-5 md:grid-cols-2',
                    (figures.state === 'failing' || asking) && 'opacity-60',
                )}
            >
                <div className="grid min-w-0 content-between gap-3">
                    <dl className="flex flex-wrap gap-x-8 gap-y-2">
                        <Total
                            label={__('Views')}
                            value={figures.views}
                            before={figures.previousViews}
                        />
                        {figures.visitors !== null && (
                            <Total
                                label={__('Visitors')}
                                value={figures.visitors}
                                before={figures.previousVisitors}
                            />
                        )}
                    </dl>
                    <Bars figures={figures} />
                </div>
                <MostRead figures={figures} />
            </div>
            <p className="text-small text-ink-3 flex flex-wrap items-center gap-2">
                {figures.source !== null && (
                    <PluginMark name={figures.source.label} />
                )}
                <span>{asOfLine(figures)}</span>
                <Link href={figures.postsUrl} className="ms-auto underline">
                    {__('See views in Posts')}
                </Link>
            </p>
        </div>
    );
}
