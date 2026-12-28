import { Head, Link, setLayoutProps } from '@inertiajs/react';
import { ChevronRight, CircleCheck, TriangleAlert } from 'lucide-react';
import type { CSSProperties, ReactNode } from 'react';
import { DashboardPage } from '@/components/patterns/dashboard-page';
import {
    AskForUpdate,
    Code,
    duration,
    LastUpdate,
    WithCode,
    WithSettingsLink,
} from '@/components/tools/update-progress';
import { UpdateWaiting } from '@/components/tools/update-waiting';
import { Form } from '@/components/form';
import CancelUpdateController from '@/actions/App/Http/Admin/Tools/Updates/CancelUpdateController';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { Notice } from '@/components/ui/notice';
import { Button } from '@/components/ui/button';
import { Panel, PanelBody, PanelHeader } from '@/components/ui/panel';
import { StatusPill } from '@/components/ui/status-pill';
import { __, __n } from '@/lib/i18n';
import { formatInZone } from '@/lib/zoned-time';
import { index } from '@/routes/tools';
import { index as backupsIndex } from '@/routes/tools/backups';
import { index as updatesIndex } from '@/routes/tools/updates';
import type { TemeUpdate, UpdatesPage } from '@/types';

/** Where every release and its notes are. */
const RELEASES = 'https://github.com/temecms/teme/releases';

/** Minutes without a look from the updater before a request is no longer waited for (Q3a). */
const UPDATER_QUIET_MINUTES = 2;

/** The settings and commands the page names, typed as they are. */
const CODES = {
    channel: 'TEME_UPDATES_CHANNEL',
    check: 'TEME_UPDATES_CHECK',
    deploy: 'php artisan teme:deploy',
    checkNow: 'php artisan teme:updates:check',
    image: 'TEME_IMAGE',
    updaterImage: 'TEME_UPDATER_IMAGE',
    env: '.env',
    pull: 'docker compose pull',
    up: 'docker compose up --detach',
};

/** Definition lists' two columns from the small breakpoint up. */
const FACTS: CSSProperties = {
    '--facts-cols': 'max-content 1fr',
} as CSSProperties;

/** How each kind of running work reads, with how many (issue 796); a kind the page doesn't know reads by its key. */
function workLine(kind: string, count: number): string {
    const lines: Record<string, string> = {
        imports: __n(':count import|:count imports', count),
        exports: __n(
            ':count export of the site|:count exports of the site',
            count,
        ),
        bulk: __n(
            ':count bulk change to many items|:count bulk changes to many items',
            count,
        ),
        addresses: __n(
            ':count rebuild of addresses or search|:count rebuilds of addresses or search',
            count,
        ),
        media: __n(
            ':count media job, making image sizes or deleting files|:count media jobs, making image sizes or deleting files',
            count,
        ),
        cache: __n(
            ':count page cache job, warming pages or purging the CDN|:count page cache jobs, warming pages or purging the CDN',
            count,
        ),
        fediverse: __n(
            ':count fediverse delivery or arrival|:count fediverse deliveries or arrivals',
            count,
        ),
        plugins: __n(':count plugin job|:count plugin jobs', count),
        ai: __n(
            ':count AI request waiting for an answer|:count AI requests waiting for an answer',
            count,
        ),
        emails: __n(
            ':count email job, to one person or many|:count email jobs, to one person or many',
            count,
        ),
    };

    return lines[kind] ?? __(':kind: :count', { kind, count });
}

/** The warning beside the update while long-running work is under way: each kind and how many, and what an update does to it. */
function RunningWork({
    work,
    minutes,
}: {
    work: UpdatesPage['runningWork'];
    minutes: number;
}) {
    return (
        <Notice
            tone="warn"
            id="update-running-work"
            title={__('Work is still running')}
            data-test="update-running-work"
        >
            <ul className="list-disc ps-5">
                {work.map((entry) => (
                    <li key={entry.kind} data-kind={entry.kind}>
                        {workLine(entry.kind, entry.count)}
                    </li>
                ))}
            </ul>
            <p className="mt-2">
                {__(
                    'An update waits up to :minutes minutes for the jobs a worker has in hand, then goes ahead. The jobs it cuts off are taken up again after the update, once. Teme’s own emails, AI requests and page warmings aren’t repeated, but a plugin’s job may do its work again. An export it cuts off must be run again. To avoid that, update once this work has finished.',
                    { minutes },
                )}
            </p>
        </Notice>
    );
}

/** How each deploy outcome reads, and its tone, looked up as it is drawn. */
function outcome(name: string): {
    label: string;
    tone: 'ok' | 'warn' | 'danger';
} {
    const outcomes: Record<
        string,
        { label: string; tone: 'ok' | 'warn' | 'danger' }
    > = {
        deployed: { label: __('Deployed'), tone: 'ok' },
        failed: { label: __('Failed'), tone: 'danger' },
        refused: { label: __('Refused'), tone: 'danger' },
        'backup-failed': { label: __('Backup failed'), tone: 'danger' },
        'migration-failed': { label: __('Migration failed'), tone: 'danger' },
        unfinished: { label: __('Unfinished'), tone: 'warn' },
        busy: { label: __('Busy'), tone: 'warn' },
    };

    return outcomes[name] ?? { label: name, tone: 'warn' };
}

/**
 * The settings updating needs. Whether each is set is said only for those
 * this server reads; the images and the platform are the updater's, set on
 * the platform, so the site can't see them (null).
 */
function neededSettings(
    checkOn: boolean,
    channelSet: boolean,
): { name: string; line: string; set: boolean | null }[] {
    return [
        {
            name: 'TEME_UPDATES_CHECK',
            line: __(
                'Asks GitHub once an hour which releases exist. Sends nothing about this site.',
            ),
            set: checkOn,
        },
        {
            name: 'TEME_UPDATES_CHANNEL',
            line: __(
                'Which releases this site gets: releases only, or pre-releases too.',
            ),
            set: channelSet,
        },
        {
            name: 'TEME_IMAGE',
            line: __('The Teme image this site runs, as an exact tag.'),
            set: null,
        },
        {
            name: 'TEME_UPDATER_IMAGE',
            line: __(
                'The updater service that carries out an update asked for on this page.',
            ),
            set: null,
        },
        {
            name: 'TEME_UPDATER_PLATFORM',
            line: __(
                'Where the site runs, so the updater knows how to restart it (Dokploy).',
            ),
            set: null,
        },
    ];
}

/** One of the page's sections: a panel under its heading. */
function Section({
    id,
    title,
    children,
}: {
    id: string;
    title: string;
    children: ReactNode;
}) {
    return (
        <Panel aria-labelledby={id}>
            <PanelHeader>
                <h2 id={id} className="text-body font-semibold">
                    {title}
                </h2>
            </PanelHeader>
            <PanelBody className="text-body">{children}</PanelBody>
        </Panel>
    );
}

/** The card's own heading. */
function Lead({ children }: { children: ReactNode }) {
    return (
        <h2 id="update-lead" className="text-title font-semibold">
            {children}
        </h2>
    );
}

function OnGitHub() {
    return (
        <a
            href={RELEASES}
            target="_blank"
            rel="noreferrer"
            className="text-accent-ink underline"
            data-test="update-releases"
        >
            {__('Read every release on GitHub')}
            <span className="sr-only"> {__('(opens in a new tab)')}</span>
        </a>
    );
}

/** A request no updater has looked at: how to go on without one. */
function Asked({
    update,
    seenAt,
    when,
}: {
    update: TemeUpdate;
    seenAt: string | null;
    when: (iso: string) => string;
}) {
    return (
        <>
            <Lead>
                {__('Waiting to update to Teme :version', {
                    version: update.to,
                })}
            </Lead>
            <p className="text-ink-2">
                {seenAt === null
                    ? __(
                          'No updater has looked for requests yet. Without one, update by hand: see Technical details.',
                      )
                    : __(
                          'No updater has looked for requests since :time. Without one, update by hand: see Technical details.',
                          { time: when(seenAt) },
                      )}
            </p>
            {update.canCancel && (
                <Form {...CancelUpdateController.form({ update: update.id })}>
                    {({ processing }) => (
                        <Button
                            type="submit"
                            variant="outline"
                            data-test="update-cancel"
                            disabled={processing}
                        >
                            {__('Cancel the update')}
                        </Button>
                    )}
                </Form>
            )}
        </>
    );
}

/** An update that stopped, or was undone: why, what the site runs, and trying again. */
function Stopped({ update }: { update: TemeUpdate }) {
    const back = update.kind === 'rollback';

    return (
        <>
            <Lead>
                {update.status === 'switched_back'
                    ? __('The site went back to Teme :version', {
                          version: update.from,
                      })
                    : back
                      ? __('Going back to Teme :version didn’t work', {
                            version: update.to,
                        })
                      : __('The update to Teme :version didn’t work', {
                            version: update.to,
                        })}
            </Lead>
            {(update.error ?? '') !== '' && (
                <Notice tone="danger" data-test="update-why">
                    <WithSettingsLink words={update.error ?? ''} />
                </Notice>
            )}
            <p className="text-ink-2">
                {__(
                    'Your site runs Teme :version. Put this right, then try again.',
                    {
                        version: update.from,
                    },
                )}
            </p>
            <AskForUpdate
                version={update.to}
                kind={update.kind}
                label={__('Try again')}
                testId="update-now"
            />
        </>
    );
}

/** Tools › Updates (I-3329): one card for what matters now, the rest folded under Technical details (issue 1338). */
export default function Updates({
    running,
    newer,
    headlines,
    newest,
    check,
    deploys,
    update,
    rollback,
    updaterSeenAt,
    canUpdate,
    siteTimezone,
    runningWork,
    updateWaitMinutes,
    cannotRun,
    hostKeepsRestorePoint,
    backsUpFirst,
}: UpdatesPage) {
    setLayoutProps({
        breadcrumbs: [
            { title: __('Tools'), href: index() },
            { title: __('Updates'), href: updatesIndex() },
        ],
    });
    const when = (iso: string) => formatInZone(iso, siteTimezone);
    const open = update?.status === 'requested' || update?.status === 'running';
    // With no updater looking, nothing would ever answer: the request is shown on the page instead.
    const quiet =
        update?.status === 'requested' &&
        (updaterSeenAt === null ||
            Date.now() - new Date(updaterSeenAt).getTime() >
                UPDATER_QUIET_MINUTES * 60_000);
    const lastDeployed = deploys.find((run) => run.outcome === 'deployed');
    const top = newer[0] ?? null;
    // An update that stopped or was undone is said until another is asked for, or the site moved on by hand.
    const ended =
        update !== null &&
        ['failed', 'switched_back'].includes(update.status) &&
        update.from === running.version
            ? update
            : null;
    const securityBefore =
        top !== null && !top.security
            ? newer.find((release) => release.security)
            : undefined;

    const notRelease = __(
        'This build isn’t a release, so Teme doesn’t compare it with the releases.',
    );
    const noDeploy = (
        <WithCode
            words={__(
                'No deploy recorded yet. Each :deploy is recorded from this release on.',
            )}
            codes={CODES}
        />
    );

    return (
        <>
            <Head title={__('Updates')} />
            {open && !quiet && update !== null && (
                <UpdateWaiting key={update.id} update={update} />
            )}

            <DashboardPage
                title={__('Updates')}
                description={__(
                    'Which Teme this site runs, and the releases after it.',
                )}
            >
                <div className="grid gap-4">
                    {cannotRun !== null && (
                        <Notice
                            tone="warn"
                            role="status"
                            data-test="updates-cannot-run"
                        >
                            <span className="font-medium">
                                {__('Updates can’t run:')}
                            </span>{' '}
                            <WithSettingsLink words={cannotRun} />
                        </Notice>
                    )}

                    <Panel
                        aria-labelledby="update-lead"
                        data-test="update-card"
                    >
                        <PanelBody className="text-body justify-items-start gap-4 p-6">
                            {quiet && update !== null ? (
                                <Asked
                                    update={update}
                                    seenAt={updaterSeenAt}
                                    when={when}
                                />
                            ) : ended !== null ? (
                                <Stopped update={ended} />
                            ) : !running.tagged ? (
                                <>
                                    <Lead>
                                        {__('This site runs its own build')}
                                    </Lead>
                                    <p className="text-ink-2">{notRelease}</p>
                                    {newest !== null && (
                                        <p className="text-ink-2">
                                            {__(
                                                'The newest release is Teme :version, published :date.',
                                                {
                                                    version: newest.version,
                                                    date: when(
                                                        newest.publishedAt,
                                                    ),
                                                },
                                            )}
                                        </p>
                                    )}
                                </>
                            ) : top !== null ? (
                                <>
                                    <p
                                        className="flex flex-wrap items-center gap-2 font-semibold tabular-nums"
                                        data-test="update-versions"
                                    >
                                        <StatusPill tone="neutral">
                                            {running.version}
                                        </StatusPill>
                                        {__('to')}
                                        <StatusPill tone="ok">
                                            {top.version}
                                        </StatusPill>
                                        {top.prerelease && (
                                            <StatusPill tone="neutral">
                                                {__('Pre-release')}
                                            </StatusPill>
                                        )}
                                    </p>
                                    <Lead>{__('A new Teme is ready')}</Lead>
                                    {(top.security ||
                                        securityBefore !== undefined) && (
                                        <Notice tone="warn">
                                            {securityBefore === undefined
                                                ? __(
                                                      'It carries security fixes, so update soon.',
                                                  )
                                                : __(
                                                      ':before carries security fixes. Updating to :version brings them too.',
                                                      {
                                                          before: securityBefore.version,
                                                          version: top.version,
                                                      },
                                                  )}
                                        </Notice>
                                    )}
                                    <p className="text-ink-2">
                                        {hostKeepsRestorePoint
                                            ? __(
                                                  'Your host keeps a restore point. It takes about three minutes, readers can’t open the site for part of it, and you can go back.',
                                              )
                                            : backsUpFirst
                                              ? __(
                                                    'Teme backs up your site first when the update changes the database. It takes about three minutes, readers can’t open the site for part of it, and you can go back.',
                                                )
                                              : __(
                                                    'It takes about three minutes, and readers can’t open the site for part of it.',
                                                )}
                                    </p>
                                    {!hostKeepsRestorePoint &&
                                        !backsUpFirst && (
                                            <Notice
                                                tone="warn"
                                                data-test="update-no-backup"
                                            >
                                                {__(
                                                    'Backups aren’t set up, so Teme won’t back up your site before this update.',
                                                )}{' '}
                                                <Link
                                                    href={backupsIndex()}
                                                    className="underline"
                                                >
                                                    {__('Set up backups')}
                                                </Link>
                                            </Notice>
                                        )}
                                    {runningWork.length > 0 && (
                                        <RunningWork
                                            work={runningWork}
                                            minutes={updateWaitMinutes}
                                        />
                                    )}
                                    <AskForUpdate
                                        version={top.version}
                                        kind="update"
                                        label={__('Update now')}
                                        disabled={canUpdate !== null}
                                        describedBy={
                                            canUpdate !== null
                                                ? 'update-reason'
                                                : runningWork.length > 0
                                                  ? 'update-running-work'
                                                  : undefined
                                        }
                                        testId="update-now"
                                    />
                                    {canUpdate !== null && (
                                        <p
                                            id="update-reason"
                                            className="text-ink-2"
                                        >
                                            {canUpdate}
                                        </p>
                                    )}
                                    {headlines.length > 0 && (
                                        <div
                                            className="grid gap-2"
                                            data-test="update-headlines"
                                        >
                                            <h3 className="font-semibold">
                                                {__('New since :version', {
                                                    version: running.version,
                                                })}
                                            </h3>
                                            <ul className="text-ink-2 grid list-disc gap-1 ps-5">
                                                {headlines.map((line) => (
                                                    <li key={line}>{line}</li>
                                                ))}
                                            </ul>
                                        </div>
                                    )}
                                    <OnGitHub />
                                </>
                            ) : newest === null ? (
                                <>
                                    <Lead>
                                        {__('Teme :version', {
                                            version: running.version,
                                        })}
                                    </Lead>
                                    <p className="text-ink-2">
                                        {check.enabled
                                            ? __(
                                                  'No release has been found yet.',
                                              )
                                            : __(
                                                  'Update checks are off, so Teme can’t say whether a newer one is out.',
                                              )}
                                    </p>
                                </>
                            ) : (
                                <>
                                    {update?.status === 'done' &&
                                        update.finishedAt !== null && (
                                            <p className="text-ok-ink flex items-center gap-2 font-semibold">
                                                <CircleCheck
                                                    aria-hidden="true"
                                                    className="size-5 shrink-0"
                                                />
                                                {update.kind === 'rollback'
                                                    ? __('Went back on :date', {
                                                          date: when(
                                                              update.finishedAt,
                                                          ),
                                                      })
                                                    : __('Updated on :date', {
                                                          date: when(
                                                              update.finishedAt,
                                                          ),
                                                      })}
                                            </p>
                                        )}
                                    <Lead>
                                        {__('You’re on Teme :version', {
                                            version: running.version,
                                        })}
                                    </Lead>
                                    <p className="text-ink-2">
                                        {check.enabled
                                            ? __('This is the newest release.')
                                            : __(
                                                  'Update checks are off, so Teme can’t say whether a newer one is out.',
                                              )}
                                    </p>
                                    <OnGitHub />
                                </>
                            )}
                            {check.error !== null &&
                                check.succeededAt !== null && (
                                    <p className="text-warn-ink flex items-start gap-2">
                                        <TriangleAlert
                                            aria-hidden="true"
                                            className="size-5 shrink-0"
                                        />
                                        {__(
                                            'Teme last read the list of releases on :date.',
                                            { date: when(check.succeededAt) },
                                        )}
                                    </p>
                                )}
                            {update?.status === 'done' &&
                                update.kind === 'update' &&
                                rollback !== null &&
                                (rollback.refusal === null ? (
                                    <AskForUpdate
                                        version={rollback.version}
                                        kind="rollback"
                                        label={__('Go back to :version', {
                                            version: rollback.version,
                                        })}
                                        variant="outline"
                                        testId="update-rollback"
                                    />
                                ) : (
                                    <p className="text-ink-2">
                                        {rollback.refusal}
                                    </p>
                                ))}
                        </PanelBody>
                    </Panel>

                    <Collapsible data-test="updates-details">
                        <CollapsibleTrigger className="text-body focus-visible:outline-ring group flex w-full items-center gap-2 rounded-lg py-3 text-start font-semibold focus-visible:outline-2">
                            <ChevronRight
                                aria-hidden="true"
                                className="size-4 shrink-0 transition-transform group-data-[state=open]:rotate-90"
                            />
                            {__('Technical details')}
                        </CollapsibleTrigger>
                        <CollapsibleContent className="grid gap-4">
                            {update !== null && !open && (
                                <Section
                                    id="updates-last"
                                    title={__('The last update')}
                                >
                                    <LastUpdate
                                        update={update}
                                        deploys={deploys}
                                        when={when}
                                    />
                                </Section>
                            )}
                            <div className="grid items-start gap-4 lg:grid-cols-2">
                                <Section
                                    id="updates-site"
                                    title={__('This site')}
                                >
                                    <dl
                                        className="grid gap-x-6 gap-y-2 sm:grid-cols-(--facts-cols)"
                                        style={FACTS}
                                    >
                                        <dt className="text-small text-ink-2">
                                            {__('Version')}
                                        </dt>
                                        <dd>
                                            <strong className="font-semibold">
                                                {__('Teme :version', {
                                                    version: running.version,
                                                })}
                                            </strong>
                                            {running.tagged && (
                                                <>
                                                    {' '}
                                                    <StatusPill tone="ok">
                                                        {__('A release')}
                                                    </StatusPill>
                                                </>
                                            )}
                                            {running.revision !== null && (
                                                <>
                                                    {` · ${__('Build')} `}
                                                    <Code>
                                                        {running.revision}
                                                    </Code>
                                                </>
                                            )}
                                            {!running.tagged && (
                                                <span className="text-ink-2 block">
                                                    {notRelease}
                                                </span>
                                            )}
                                        </dd>

                                        <dt className="text-small text-ink-2">
                                            {__('Gets')}
                                        </dt>
                                        <dd>
                                            {running.channel === 'prerelease'
                                                ? __(
                                                      'Every release, pre-releases too',
                                                  )
                                                : __('Releases only')}
                                            <span className="text-small text-ink-3 block">
                                                <WithCode
                                                    words={
                                                        running.channelSet
                                                            ? __(
                                                                  'Set by :channel.',
                                                              )
                                                            : __(
                                                                  'Follows the version this site runs. To choose, set :channel.',
                                                              )
                                                    }
                                                    codes={CODES}
                                                />
                                            </span>
                                        </dd>

                                        <dt className="text-small text-ink-2">
                                            {__('Last deploy')}
                                        </dt>
                                        <dd>
                                            {lastDeployed === undefined
                                                ? noDeploy
                                                : __(
                                                      'Deployed Teme :version on :date.',
                                                      {
                                                          version:
                                                              lastDeployed.version,
                                                          date: when(
                                                              lastDeployed.finishedAt,
                                                          ),
                                                      },
                                                  )}
                                        </dd>
                                    </dl>
                                </Section>
                                <Section
                                    id="updates-check"
                                    title={__('Checking for releases')}
                                >
                                    {!check.enabled ? (
                                        <p>
                                            <WithCode
                                                words={__(
                                                    'Update checks are off on this server (:check).',
                                                )}
                                                codes={CODES}
                                            />
                                        </p>
                                    ) : (
                                        <>
                                            <p>
                                                {__(
                                                    'Once an hour Teme asks GitHub for its list of releases. It sends nothing about this site.',
                                                )}
                                            </p>
                                            {check.checkedAt === null ? (
                                                <p className="text-ink-2">
                                                    <WithCode
                                                        words={__(
                                                            'Not checked yet. It runs within the hour, or now with :checkNow.',
                                                        )}
                                                        codes={CODES}
                                                    />
                                                </p>
                                            ) : (
                                                <>
                                                    {check.error !== null && (
                                                        <Notice tone="warn">
                                                            <span className="sr-only">
                                                                {__(
                                                                    'Problem:',
                                                                )}{' '}
                                                            </span>
                                                            {check.error}
                                                        </Notice>
                                                    )}
                                                    <dl
                                                        className="grid gap-x-6 gap-y-2 sm:grid-cols-(--facts-cols)"
                                                        style={FACTS}
                                                    >
                                                        <dt className="text-small text-ink-2">
                                                            {__('Last checked')}
                                                        </dt>
                                                        <dd>
                                                            {when(
                                                                check.checkedAt,
                                                            )}
                                                        </dd>
                                                        {check.succeededAt !==
                                                            null && (
                                                            <>
                                                                <dt className="text-small text-ink-2">
                                                                    {__(
                                                                        'Last read the list',
                                                                    )}
                                                                </dt>
                                                                <dd>
                                                                    {when(
                                                                        check.succeededAt,
                                                                    )}
                                                                </dd>
                                                            </>
                                                        )}
                                                    </dl>
                                                </>
                                            )}
                                        </>
                                    )}
                                </Section>
                            </div>

                            <section
                                aria-labelledby="updates-deploys"
                                className="text-body grid gap-3"
                            >
                                <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                                    <h2
                                        id="updates-deploys"
                                        className="text-lead font-semibold"
                                    >
                                        {__('Deploys')}
                                    </h2>
                                    <span className="text-small text-ink-2">
                                        {__('The last ten, newest first.')}
                                    </span>
                                </div>
                                {deploys.length === 0 ? (
                                    <p className="text-ink-2">{noDeploy}</p>
                                ) : (
                                    <ul className="grid gap-3">
                                        {deploys.map((run, at) => {
                                            const { label, tone } = outcome(
                                                run.outcome,
                                            );
                                            const sentence =
                                                run.outcome === 'deployed'
                                                    ? __(
                                                          'Updated to Teme :version. :ran',
                                                          {
                                                              version:
                                                                  run.version,
                                                              ran:
                                                                  run.migrations ===
                                                                  0
                                                                      ? __(
                                                                            'No migrations to run.',
                                                                        )
                                                                      : run.backupRun !==
                                                                          null
                                                                        ? __n(
                                                                              ':count migration ran, after a backup.|:count migrations ran, after a backup.',
                                                                              run.migrations,
                                                                          )
                                                                        : __n(
                                                                              ':count migration ran.|:count migrations ran.',
                                                                              run.migrations,
                                                                          ),
                                                          },
                                                      )
                                                    : __(
                                                          'Teme :version. :sentence',
                                                          {
                                                              version:
                                                                  run.version,
                                                              sentence:
                                                                  run.sentence,
                                                          },
                                                      );

                                            return (
                                                <li
                                                    key={at}
                                                    className="grid justify-items-start gap-1"
                                                >
                                                    <StatusPill tone={tone}>
                                                        {label}
                                                    </StatusPill>
                                                    <span>{sentence}</span>
                                                    <span className="text-ink-2">
                                                        {__(
                                                            ':date · took :took',
                                                            {
                                                                date: when(
                                                                    run.finishedAt,
                                                                ),
                                                                took: duration(
                                                                    run.startedAt,
                                                                    run.finishedAt,
                                                                ),
                                                            },
                                                        )}
                                                        {run.backupRun !==
                                                            null && (
                                                            <>
                                                                {' · '}
                                                                <Link
                                                                    href={backupsIndex()}
                                                                    className="underline"
                                                                >
                                                                    {__(
                                                                        'See the backup',
                                                                    )}
                                                                </Link>
                                                            </>
                                                        )}
                                                    </span>
                                                </li>
                                            );
                                        })}
                                    </ul>
                                )}
                            </section>

                            <Section
                                id="updates-settings"
                                title={__('Settings this needs')}
                            >
                                <ul className="grid gap-3">
                                    {neededSettings(
                                        check.enabled,
                                        running.channelSet,
                                    ).map((setting) => (
                                        <li
                                            key={setting.name}
                                            className="flex flex-wrap items-start justify-between gap-x-3 gap-y-1"
                                        >
                                            <span className="grid min-w-0 flex-1 basis-60 gap-1">
                                                <Code>{setting.name}</Code>
                                                <span className="text-small text-ink-2">
                                                    {setting.line}
                                                </span>
                                            </span>
                                            {setting.set !== null && (
                                                <StatusPill
                                                    tone={
                                                        setting.set
                                                            ? 'ok'
                                                            : 'warn'
                                                    }
                                                >
                                                    {setting.set
                                                        ? __('Set')
                                                        : __('Not set')}
                                                </StatusPill>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                                <p className="text-small text-ink-2">
                                    {__(
                                        'The host sets these in the environment. Teme shows only whether each is set, never its value.',
                                    )}
                                </p>
                            </Section>

                            <Collapsible
                                className="bg-surface shadow-raised rounded-lg"
                                data-test="updates-how"
                            >
                                <CollapsibleTrigger className="text-body focus-visible:outline-ring group flex w-full items-center gap-2 rounded-lg px-5 py-4 text-start font-semibold focus-visible:outline-2">
                                    <ChevronRight
                                        aria-hidden="true"
                                        className="size-4 shrink-0 transition-transform group-data-[state=open]:rotate-90"
                                    />
                                    {__('How to update by hand')}
                                </CollapsibleTrigger>
                                <CollapsibleContent className="text-body grid gap-3 px-5 pb-5">
                                    <p>{__('To update by hand instead:')}</p>
                                    <ul className="grid list-disc gap-1 ps-5">
                                        <li>
                                            <strong className="font-medium">
                                                {__('On Dokploy:')}
                                            </strong>{' '}
                                            <WithCode
                                                words={__(
                                                    'set :image and :updaterImage to the new tag and Deploy.',
                                                )}
                                                codes={CODES}
                                            />
                                        </li>
                                        <li>
                                            <strong className="font-medium">
                                                {__('With Docker Compose:')}
                                            </strong>{' '}
                                            <WithCode
                                                words={__(
                                                    'change :image in :env to the new tag, then run :pull and :up.',
                                                )}
                                                codes={CODES}
                                            />
                                        </li>
                                    </ul>
                                </CollapsibleContent>
                            </Collapsible>
                        </CollapsibleContent>
                    </Collapsible>
                </div>
            </DashboardPage>
        </>
    );
}
