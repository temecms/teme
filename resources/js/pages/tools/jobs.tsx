import { Head, Link, router, setLayoutProps, usePoll } from '@inertiajs/react';
import { Form } from '@/components/form';
import { RefreshCw } from 'lucide-react';
import { useEffect } from 'react';
import JobsController from '@/actions/App/Http/Admin/Tools/JobsController';
import { JobLabel } from '@/components/jobs/job-label';
import { JobProgress } from '@/components/jobs/job-progress';
import { ScheduledJobs } from '@/components/jobs/scheduled-jobs';
import { DataTable } from '@/components/list/data-table';
import type { Column } from '@/components/list/data-table';
import { EmptyState } from '@/components/list/empty-state';
import { LongText } from '@/components/list/long-text';
import { NumberedPager } from '@/components/list/numbered-pager';
import { InPageNav } from '@/components/patterns/in-page-nav';
import { ListPage } from '@/components/patterns/list-page';
import { Button } from '@/components/ui/button';
import { Panel } from '@/components/ui/panel';
import { SelectField } from '@/components/ui/select-field';
import { StatusPill } from '@/components/ui/status-pill';
import { __, __n } from '@/lib/i18n';
import { JOB_TONES } from '@/lib/job-tones';
import { formatInZone } from '@/lib/zoned-time';
import { index } from '@/routes/tools';
import { index as jobsIndex } from '@/routes/tools/jobs';
import type { JobStateKey, JobsPage, JobsScreenRow } from '@/types/jobs';

/** The state filter's choices, in v10's order. */
const STATES: { value: JobStateKey; label: () => string }[] = [
    { value: 'running', label: () => __('Running') },
    { value: 'waiting', label: () => __('Waiting') },
    { value: 'finished', label: () => __('Finished') },
    { value: 'failed', label: () => __('Failed') },
    { value: 'cancelled', label: () => __('Cancelled') },
];

/** Who started a job, in the words the Started column ends on. */
function startedBy(row: JobsScreenRow): string {
    const by = row.startedBy;

    if (by.kind === 'operator') {
        return __('by the server');
    }

    if (by.kind === 'removed') {
        return __('by a removed account');
    }

    // Whoever it runs as asked for neither of these (issue 2009).
    if (by.kind === 'schedule') {
        return __('on a schedule');
    }

    if (by.kind === 'plugin') {
        return __('by :name', { name: by.name ?? '' });
    }

    return row.mine ? __('by you') : __('by :name', { name: by.name ?? '' });
}

/** Tools › Jobs (I-104): background work, how far it has got and how it ended. */
export default function Jobs({
    rows,
    paging,
    whose,
    scheduled,
    state,
    counts,
    failed,
    background,
    siteTimezone,
    inboxHref,
}: JobsPage) {
    setLayoutProps({
        breadcrumbs: [
            { title: __('Tools'), href: index() },
            { title: __('Jobs'), href: jobsIndex() },
        ],
    });

    const { start, stop } = usePoll(
        3000,
        {
            only: [
                'rows',
                'scheduled',
                'failed',
                'paging',
                'counts',
                'background',
            ],
        },
        { autoStart: false },
    );
    const underWay =
        background.length > 0 ||
        [...rows, ...scheduled.flatMap((job) => job.runs.slice(0, 1))].some(
            (row) => row.state === 'waiting' || row.state === 'running',
        );

    useEffect(() => {
        if (underWay) {
            start();
        } else {
            stop();
        }
    }, [underWay, start, stop]);

    const address = (
        next: { whose?: string; state?: string | null },
        paged: Record<string, string> = {},
    ) => {
        const query: Record<string, string> = { ...paged };
        const nextWhose = next.whose ?? whose;
        const nextState = next.state === undefined ? state : next.state;

        if (nextWhose !== 'mine') {
            query.whose = nextWhose;
        }

        // The schedules have no such filter.
        if (nextState && nextWhose !== 'schedule') {
            query.state = nextState;
        }

        return jobsIndex({ query }).url;
    };

    const columns: Column<JobsScreenRow>[] = [
        {
            id: 'job',
            owner: 'core',
            header: __('Job'),
            minWidth: 180,
            cell: (row) => <JobLabel job={row} />,
        },
        {
            id: 'progress',
            owner: 'core',
            header: __('Progress'),
            holds: 'state',
            cell: (row) => <JobProgress job={row} />,
        },
        {
            id: 'state',
            owner: 'core',
            header: __('State'),
            minWidth: 220,
            cell: (row) => (
                <div className="grid grid-cols-1 justify-items-start gap-1">
                    <StatusPill tone={JOB_TONES[row.state]}>
                        {row.stateLabel}
                    </StatusPill>
                    {row.message !== null &&
                        // Why it failed is what a person came to read, so it is never cut.
                        (row.state === 'failed' ? (
                            <span className="text-small text-ink-3">
                                {row.message}
                            </span>
                        ) : (
                            <LongText className="text-small text-ink-3">
                                {row.message}
                            </LongText>
                        ))}
                </div>
            ),
        },
        {
            id: 'started',
            owner: 'core',
            header: __('Started'),
            holds: 'date',
            cell: (row) => (
                <div className="text-small grid whitespace-nowrap">
                    <span>{formatInZone(row.startedAt, siteTimezone)}</span>
                    <span className="text-ink-3">{startedBy(row)}</span>
                </div>
            ),
        },
        {
            id: 'actions',
            owner: 'core',
            header: <span className="sr-only">{__('Actions')}</span>,
            holds: 'actions',
            cell: (row) => (
                <div className="flex justify-end gap-2">
                    {row.canRetry && (
                        <Form
                            {...JobsController.retry.form({ job: row.id })}
                            options={{ preserveScroll: true }}
                        >
                            {({ processing }) => (
                                <Button
                                    type="submit"
                                    size="sm"
                                    variant="outline"
                                    aria-label={__('Retry :label', {
                                        label: row.label,
                                    })}
                                    disabled={processing}
                                >
                                    <RefreshCw aria-hidden="true" />
                                    {__('Retry')}
                                </Button>
                            )}
                        </Form>
                    )}
                    {row.canCancel && (
                        <Form
                            {...JobsController.cancel.form({ job: row.id })}
                            options={{ preserveScroll: true }}
                        >
                            {({ processing }) => (
                                <Button
                                    type="submit"
                                    size="sm"
                                    variant="outline"
                                    aria-label={__('Cancel :label', {
                                        label: row.label,
                                    })}
                                    disabled={processing}
                                >
                                    {__('Cancel')}
                                </Button>
                            )}
                        </Form>
                    )}
                </div>
            ),
        },
    ];

    return (
        <>
            <Head title={__('Jobs')} />

            <ListPage
                title={__('Jobs')}
                description={__(
                    'Imports, bulk changes and other long tasks. When one you started finishes, you’ll get a message in your inbox, so you can leave this page.',
                )}
                actions={
                    <>
                        {failed > 0 && (
                            <Form
                                {...JobsController.retryFailed.form()}
                                options={{ preserveScroll: true }}
                            >
                                {({ processing }) => (
                                    <Button
                                        type="submit"
                                        variant="outline"
                                        data-test="jobs-retry-failed"
                                        disabled={processing}
                                    >
                                        <RefreshCw aria-hidden="true" />
                                        {__('Retry all failed (:count)', {
                                            count: failed.toLocaleString(),
                                        })}
                                    </Button>
                                )}
                            </Form>
                        )}
                        <Button variant="outline" asChild>
                            <Link href={inboxHref}>{__('Open inbox')}</Link>
                        </Button>
                    </>
                }
            >
                {background.length > 0 && (
                    <section
                        aria-labelledby="jobs-background"
                        className="grid grid-cols-1 gap-3"
                        data-test="jobs-background"
                    >
                        <h2
                            id="jobs-background"
                            className="text-lead font-semibold"
                        >
                            {__('Running in the background')}
                        </h2>
                        <Panel className="overflow-hidden">
                            <ul className="divide-line divide-y">
                                {background.map((work) => (
                                    <li
                                        key={work.key}
                                        className="text-body flex min-h-13 flex-wrap items-center justify-between gap-x-4 gap-y-1 px-5 py-2"
                                    >
                                        <span className="font-medium">
                                            {work.label}
                                        </span>
                                        <span className="text-ink-2 tabular-nums">
                                            {__(':count left', {
                                                count: work.count.toLocaleString(),
                                            })}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </Panel>
                    </section>
                )}

                <div className="min-w-0">
                    <InPageNav
                        label={__('Whose jobs')}
                        items={[
                            {
                                label: __('Mine'),
                                count: counts.mine,
                                current: whose === 'mine',
                                href: address({ whose: 'mine' }),
                            },
                            {
                                label: __('Everyone’s'),
                                count: counts.everyone,
                                current: whose === 'everyone',
                                href: address({ whose: 'everyone' }),
                            },
                            {
                                label: __('On a schedule'),
                                count: counts.schedule,
                                current: whose === 'schedule',
                                href: address({ whose: 'schedule' }),
                            },
                        ]}
                    />
                </div>

                {whose === 'schedule' ? (
                    <ScheduledJobs jobs={scheduled} zone={siteTimezone} />
                ) : (
                    <>
                        <div
                            data-test="list-filters"
                            className="flex flex-wrap items-center gap-2"
                        >
                            <SelectField
                                aria-label={__('State')}
                                emptyLabel={__('All states')}
                                className="w-48"
                                value={state ?? ''}
                                options={STATES.map((choice) => ({
                                    value: choice.value,
                                    label: choice.label(),
                                }))}
                                onValueChange={(next) =>
                                    router.visit(
                                        address({ state: next || null }),
                                        { preserveScroll: true },
                                    )
                                }
                            />
                            {state !== null && (
                                <Button variant="ghost" asChild>
                                    <Link href={address({ state: null })}>
                                        {__('Clear filters')}
                                    </Link>
                                </Button>
                            )}
                        </div>

                        {rows.length > 0 && (
                            <p className="text-small text-ink-3">
                                {__(
                                    'Newest first. Finished jobs are kept for 90 days.',
                                )}
                                {whose === 'everyone' &&
                                    counts.schedule > 0 &&
                                    ` ${__('A scheduled job is here only when it failed.')}`}
                            </p>
                        )}

                        <DataTable
                            caption={__('Jobs')}
                            footer={
                                <NumberedPager
                                    pages={paging}
                                    href={(query) => address({}, query)}
                                />
                            }
                            columns={columns}
                            rows={rows}
                            rowKey={(row) => row.id}
                            empty={
                                state !== null ? (
                                    <EmptyState
                                        kind="nothing-matches"
                                        title={__('No jobs match')}
                                        description={__(
                                            'Try another state, or everyone’s jobs.',
                                        )}
                                        clearHref={address({ state: null })}
                                    />
                                ) : (
                                    <EmptyState
                                        kind="nothing-yet"
                                        icon={RefreshCw}
                                        title={__('No jobs yet')}
                                        description={__(
                                            'Imports and other long tasks show their progress here.',
                                        )}
                                    />
                                )
                            }
                        />
                    </>
                )}
            </ListPage>
        </>
    );
}
