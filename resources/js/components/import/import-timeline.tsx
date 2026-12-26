import { Form } from '@/components/form';
import { CheckIcon, LoaderCircle, TriangleAlertIcon } from 'lucide-react';
import ImportRunController from '@/actions/App/Http/Admin/Tools/Import/ImportRunController';
import { DataTable } from '@/components/list/data-table';
import type { Column } from '@/components/list/data-table';
import { FigureTiles } from '@/components/tools/figure-tiles';
import type { FigureTile } from '@/components/tools/figure-tiles';
import { Button } from '@/components/ui/button';
import { Panel, PanelBody, PanelHeader } from '@/components/ui/panel';
import { Progress } from '@/components/ui/progress';
import { StatusPill } from '@/components/ui/status-pill';
import { __, __n } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type {
    ImportTimeline,
    TimelineBlock,
    TimelineStep,
} from '@/types/import';

/** What a step's count counts, in the words of the run's line. */
const NOUNS: Record<string, () => string> = {
    media: () => __('pictures'),
    'media-rest': () => __('pictures'),
    content: () => __('posts and pages'),
    comments: () => __('comments'),
    users: () => __('people'),
    terms: () => __('categories and tags'),
    menus: () => __('menus'),
};

/** A length of time in hours and minutes: "3 h 38 min", "6 min", "under 1 min". */
export function span(seconds: number): string {
    const minutes = Math.floor(seconds / 60);

    if (minutes < 1) {
        return __('under 1 min');
    }

    const hours = Math.floor(minutes / 60);
    const rest = minutes % 60;

    if (hours === 0) {
        return __(':minutes min', { minutes: String(minutes) });
    }

    return rest === 0
        ? __(':hours h', { hours: String(hours) })
        : __(':hours h :minutes min', {
              hours: String(hours),
              minutes: String(rest),
          });
}

/** Imported, With warnings, Failed and Left, over the whole import. */
export function TimelineFigures({
    timeline,
    finished,
}: {
    timeline: ImportTimeline;
    finished: boolean;
}) {
    const { figures } = timeline;
    const left =
        figures.left.state === 'time' && figures.left.seconds !== null
            ? __('about :time', { time: span(figures.left.seconds) })
            : figures.left.state === 'working-out'
              ? __('working out time left')
              : finished
                ? __('Done')
                : '—';
    const tiles: FigureTile[] = [
        {
            key: 'imported',
            label: __('Imported'),
            value: figures.imported,
            tone: 'ok',
        },
        {
            key: 'warnings',
            label: __('With warnings'),
            value: figures.warnings,
            tone: 'warn',
        },
        {
            key: 'failed',
            label: __('Failed'),
            value: figures.failed,
            tone: 'danger',
        },
        { key: 'left', label: __('Left'), value: left, tone: 'neutral' },
    ];

    return (
        <FigureTiles
            figures={tiles}
            label={__('Counts so far')}
            testId="import-counts"
        />
    );
}

const MARKS = {
    done: 'bg-ok-soft text-ok-ink',
    now: 'bg-accent text-on-accent',
    next: 'bg-surface-3 text-ink-2',
    stopped: 'bg-warn-soft text-warn-ink',
} as const;

/** One step: its icon, its name and how long it took; the running one open with its bar and counts. */
function Step({
    step,
    index,
    block,
}: {
    step: TimelineStep;
    index: number;
    block: TimelineBlock;
}) {
    const noun = NOUNS[step.key]?.() ?? '';
    const known = step.done !== null && step.total !== null;
    const word =
        step.state === 'done'
            ? step.seconds === null
                ? __('Done')
                : `· ${span(step.seconds)}`
            : step.state === 'next'
              ? __('Waiting')
              : step.state === 'stopped'
                ? __('Stopped')
                : '';
    const line =
        step.state !== 'now'
            ? null
            : [
                  known
                      ? `${__(':done of :total :noun', {
                            done: (step.done ?? 0).toLocaleString(),
                            total: (step.total ?? 0).toLocaleString(),
                            noun,
                        }).trim()}`
                      : null,
                  known
                      ? __(':count to go', {
                            count: Math.max(
                                0,
                                (step.total ?? 0) - (step.done ?? 0),
                            ).toLocaleString(),
                        })
                      : null,
                  step.secondsLeft !== null
                      ? __('about :time left', { time: span(step.secondsLeft) })
                      : step.estimating
                        ? __('working out time left')
                        : null,
                  step.seconds !== null
                      ? __('running :time', { time: span(step.seconds) })
                      : null,
                  block.waiting !== null && block.waiting > 0
                      ? __n(
                            ':count post still shows pictures from the old site|:count posts still show pictures from the old site',
                            block.waiting,
                            { count: block.waiting.toLocaleString() },
                        )
                      : null,
              ]
                  .filter((part) => part !== null)
                  .join(' · ');

    return (
        <li
            data-state={step.state}
            data-test={`timeline-step-${step.key}`}
            aria-current={step.state === 'now' ? 'step' : undefined}
            className={cn(
                'grid gap-2 rounded-md px-3 py-2',
                step.state === 'now' && 'bg-accent-soft',
            )}
        >
            <div className="flex items-start gap-3">
                <span
                    aria-hidden="true"
                    className={cn(
                        'text-caption grid size-6 shrink-0 place-items-center rounded-full font-semibold',
                        MARKS[step.state],
                    )}
                >
                    {step.state === 'done' ? (
                        <CheckIcon className="size-3.5" />
                    ) : step.state === 'now' ? (
                        <LoaderCircle className="size-3.5 motion-safe:animate-spin" />
                    ) : step.state === 'stopped' ? (
                        <TriangleAlertIcon className="size-3.5" />
                    ) : (
                        index + 1
                    )}
                </span>
                <span className="flex min-w-0 flex-1 flex-wrap items-baseline justify-between gap-x-3">
                    <span className="font-medium">{step.label}</span>
                    {word !== '' && (
                        <span
                            className={cn(
                                'text-small text-ink-2 tabular-nums',
                                step.state === 'stopped' &&
                                    'text-warn-ink font-medium',
                            )}
                        >
                            {word}
                        </span>
                    )}
                </span>
            </div>
            {step.state === 'now' && (
                <div
                    className="grid gap-2 ps-8"
                    data-test="timeline-running-step"
                >
                    {known && (step.total ?? 0) > 0 && (
                        <Progress
                            value={Math.min(
                                100,
                                Math.round(
                                    ((step.done ?? 0) / (step.total ?? 1)) *
                                        100,
                                ),
                            )}
                            label={__('Progress of :step', {
                                step: step.label,
                            })}
                        />
                    )}
                    {line !== null && line !== '' && (
                        <p
                            role="status"
                            className="text-small text-ink-2 tabular-nums"
                        >
                            {line}
                        </p>
                    )}
                </div>
            )}
        </li>
    );
}

/** One run's block: its title and time, Stop or Carry on at its right, and its steps. */
function Block({ block, latest }: { block: TimelineBlock; latest: boolean }) {
    const running = block.state === 'running';
    const pictures = block.title === __('Pictures');
    const heading = running
        ? __(':title · running · :time so far', {
              title: block.title,
              time: span(block.seconds),
          })
        : block.state === 'finished'
          ? __(':title · finished in :time', {
                title: block.title,
                time: span(block.seconds),
            })
          : __(':title · stopped · :time', {
                title: block.title,
                time: span(block.seconds),
            });

    return (
        <Panel
            aria-labelledby={`timeline-${block.id}`}
            data-test="timeline-block"
            data-state={block.state}
        >
            <PanelHeader className="flex flex-wrap items-center justify-between gap-3">
                <h2
                    id={`timeline-${block.id}`}
                    className="text-body font-semibold"
                    data-test="timeline-heading"
                >
                    {heading}
                </h2>
                {running ? (
                    <Form
                        {...ImportRunController.stop.form({ run: block.id })}
                        options={{ preserveScroll: true }}
                    >
                        {({ processing }) => (
                            <Button
                                type="submit"
                                variant="outline"
                                size="sm"
                                data-test={
                                    pictures ? 'picture-stop' : 'import-stop'
                                }
                                disabled={processing}
                            >
                                {pictures
                                    ? __('Stop the pictures')
                                    : __('Stop the import')}
                            </Button>
                        )}
                    </Form>
                ) : block.state === 'stopped' && latest ? (
                    <Form
                        {...ImportRunController.carryOn.form({ run: block.id })}
                        options={{ preserveScroll: true }}
                    >
                        {({ processing }) => (
                            <Button
                                type="submit"
                                size="sm"
                                data-test={
                                    pictures
                                        ? 'picture-carry-on'
                                        : 'import-carry-on'
                                }
                                disabled={processing}
                            >
                                {__('Carry on')}
                            </Button>
                        )}
                    </Form>
                ) : block.state === 'finished' ? (
                    <StatusPill tone="ok">{__('Finished')}</StatusPill>
                ) : (
                    <StatusPill tone="warn">{__('Stopped')}</StatusPill>
                )}
            </PanelHeader>
            <PanelBody className="text-body gap-3">
                {block.state === 'stopped' && block.stopMessage !== null && (
                    <p>{block.stopMessage}</p>
                )}
                <ol
                    aria-label={__('Steps of :title', { title: block.title })}
                    data-test="import-progress-steps"
                    className="grid gap-1"
                >
                    {block.steps.map((step, index) => (
                        <Step
                            key={step.key}
                            step={step}
                            index={index}
                            block={block}
                        />
                    ))}
                </ol>
            </PanelBody>
        </Panel>
    );
}

/** The blocks of the timeline, newest run first. */
export function TimelineBlocks({
    timeline,
    latest,
}: {
    timeline: ImportTimeline;
    latest: boolean;
}) {
    return (
        <div className="grid gap-4" data-test="import-timeline">
            {timeline.blocks.map((block) => (
                <Block key={block.id} block={block} latest={latest} />
            ))}
        </div>
    );
}

type WholeRun = ImportTimeline['whole']['runs'][number];

/** The whole import: both runs, what each brought and its own file, then the two files for all of it. */
export function WholeImport({ timeline }: { timeline: ImportTimeline }) {
    const { whole } = timeline;
    const columns: Column<WholeRun>[] = [
        {
            id: 'run',
            owner: 'core',
            header: __('Run'),
            cell: (row) => row.label,
        },
        {
            id: 'state',
            owner: 'core',
            header: __('State'),
            cell: (row) => row.stateLabel,
        },
        {
            id: 'brought',
            owner: 'core',
            header: __('Brought'),
            cell: (row) =>
                __(
                    ':imported imported · :warnings with warnings · :failed failed',
                    {
                        imported: (
                            row.counts.created + row.counts.updated
                        ).toLocaleString(),
                        warnings: row.counts.warnings.toLocaleString(),
                        failed: row.counts.failed.toLocaleString(),
                    },
                ),
        },
        {
            id: 'file',
            owner: 'core',
            header: __('File'),
            cell: (row) => (
                <a
                    href={row.href}
                    download
                    data-test="import-run-download"
                    className="text-ink inline-block min-h-6 underline underline-offset-4"
                >
                    {row.label}
                </a>
            ),
        },
    ];

    return (
        <Panel aria-labelledby="import-whole" data-test="import-whole">
            <PanelHeader>
                <h2 id="import-whole" className="text-body font-semibold">
                    {__('The whole import')}
                </h2>
            </PanelHeader>
            <PanelBody className="text-body gap-4">
                <DataTable
                    caption={__('Runs of this import')}
                    columns={columns}
                    rows={whole.runs}
                    rowKey={(row) => row.id}
                />
                <div className="flex flex-wrap gap-3">
                    <Button variant="outline" size="sm" asChild>
                        <a
                            href={whole.everything}
                            download
                            data-test="import-download-whole"
                        >
                            {__('Whole import (CSV)')}
                        </a>
                    </Button>
                    <Button variant="outline" size="sm" asChild>
                        <a
                            href={whole.attention}
                            download
                            data-test="import-download-attention"
                        >
                            {__('Needs attention (CSV)')}
                        </a>
                    </Button>
                </div>
            </PanelBody>
        </Panel>
    );
}
