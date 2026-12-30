import { ChevronDown, Clock, RefreshCw } from 'lucide-react';
import JobsController from '@/actions/App/Http/Admin/Tools/JobsController';
import { Form } from '@/components/form';
import { EmptyState } from '@/components/list/empty-state';
import { LongText } from '@/components/list/long-text';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { PluginMark } from '@/components/ui/plugin-mark';
import { StatusPill } from '@/components/ui/status-pill';
import { JOB_TONES } from '@/lib/job-tones';
import { __ } from '@/lib/i18n';
import { formatInZone } from '@/lib/zoned-time';
import type { ScheduledJob } from '@/types/jobs';

/**
 * The jobs that run on a schedule, one line each (issue 2009): how often,
 * when next or why not, how the last run went, and behind Last runs the few
 * before it. One that failed can be tried again from here.
 */
export function ScheduledJobs({
    jobs,
    zone,
}: {
    jobs: ScheduledJob[];
    zone: string;
}) {
    if (jobs.length === 0) {
        return (
            <EmptyState
                kind="nothing-yet"
                icon={Clock}
                title={__('Nothing runs on a schedule')}
                description={__(
                    'A plugin that does something every hour or every day has its line here.',
                )}
            />
        );
    }

    return (
        <>
            <p className="text-small text-ink-3">
                {__(
                    'One line for each. The last few runs are kept, and one that failed for 90 days.',
                )}
            </p>
            <ul
                aria-label={__('Jobs on a schedule')}
                className="bg-surface shadow-raised divide-line divide-y rounded-lg"
            >
                {jobs.map((job) => (
                    <ScheduledRow key={job.id} job={job} zone={zone} />
                ))}
            </ul>
        </>
    );
}

function ScheduledRow({ job, zone }: { job: ScheduledJob; zone: string }) {
    const last = job.runs[0];

    return (
        <li data-test={`scheduled-${job.id}`} className="px-5 py-4">
            <Collapsible className="grid grid-cols-1 gap-3">
                <div className="grid gap-x-6 gap-y-3 md:grid-cols-4 md:items-start">
                    <div className="grid grid-cols-1 justify-items-start gap-1">
                        <LongText className="font-semibold">
                            {job.label}
                        </LongText>
                        <PluginMark name={job.plugin} />
                    </div>
                    <div className="grid gap-0.5">
                        <span className="text-caption text-ink-3 md:sr-only">
                            {__('Runs')}
                        </span>
                        <span>{job.every}</span>
                        <span className="text-small text-ink-3">
                            {job.stopped ??
                                (job.next === null
                                    ? null
                                    : __('Next: :time', {
                                          time: formatInZone(job.next, zone),
                                      }))}
                        </span>
                    </div>
                    <div className="grid justify-items-start gap-1">
                        <span className="text-caption text-ink-3 md:sr-only">
                            {__('Last run')}
                        </span>
                        {last === undefined ? (
                            <span className="text-ink-2">
                                {__('It hasn’t run yet')}
                            </span>
                        ) : (
                            <>
                                <StatusPill tone={JOB_TONES[last.state]}>
                                    {last.stateLabel}
                                </StatusPill>
                                <span className="text-small text-ink-3 wrap-anywhere">
                                    {formatInZone(last.startedAt, zone)}
                                    {last.state === 'failed' &&
                                        last.message !== null &&
                                        `. ${last.message}`}
                                </span>
                            </>
                        )}
                    </div>
                    <div className="flex flex-wrap items-center gap-2 md:justify-end">
                        {last?.canRetry && (
                            <Form
                                {...JobsController.retry.form({
                                    job: last.id,
                                })}
                                options={{ preserveScroll: true }}
                            >
                                {({ processing }) => (
                                    <Button
                                        type="submit"
                                        size="sm"
                                        variant="outline"
                                        aria-label={__('Try :label again', {
                                            label: job.label,
                                        })}
                                        disabled={processing}
                                    >
                                        <RefreshCw aria-hidden="true" />
                                        {__('Try again')}
                                    </Button>
                                )}
                            </Form>
                        )}
                        {job.runs.length > 1 && (
                            <CollapsibleTrigger asChild>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    aria-label={__('Last runs of :label', {
                                        label: job.label,
                                    })}
                                    className="group/runs"
                                >
                                    {__('Last runs')}
                                    <ChevronDown
                                        aria-hidden="true"
                                        className="transition-transform duration-(--dur-1) group-data-[state=open]/runs:rotate-180"
                                    />
                                </Button>
                            </CollapsibleTrigger>
                        )}
                    </div>
                </div>
                <CollapsibleContent>
                    <ol
                        aria-label={__('Last runs of :label', {
                            label: job.label,
                        })}
                        className="bg-surface-2 divide-line divide-y rounded-md px-4"
                    >
                        {job.runs.map((run) => (
                            <li
                                key={run.id}
                                className="text-small flex flex-wrap items-center gap-x-4 gap-y-1 py-2"
                            >
                                <StatusPill tone={JOB_TONES[run.state]}>
                                    {run.stateLabel}
                                </StatusPill>
                                <span>{formatInZone(run.startedAt, zone)}</span>
                                {run.message !== null && (
                                    <span className="text-ink-3 min-w-0 wrap-anywhere">
                                        {run.message}
                                    </span>
                                )}
                            </li>
                        ))}
                    </ol>
                </CollapsibleContent>
            </Collapsible>
        </li>
    );
}
