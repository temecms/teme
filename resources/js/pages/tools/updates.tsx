import { Head, Link, setLayoutProps } from '@inertiajs/react';
import { CircleCheck, Clock, ShieldCheck, Undo2 } from 'lucide-react';
import type { ReactNode } from 'react';
import CancelUpdateController from '@/actions/App/Http/Admin/Tools/Updates/CancelUpdateController';
import { showToast } from '@/components/flash-toast';
import { Form } from '@/components/form';
import { FormPage } from '@/components/patterns/form-page';
import {
    AskForUpdate,
    WithCode,
    WithSettingsLink,
} from '@/components/tools/update-progress';
import { UpdateWaiting } from '@/components/tools/update-waiting';
import { Button } from '@/components/ui/button';
import { Notice } from '@/components/ui/notice';
import { Panel, PanelBody } from '@/components/ui/panel';
import { StatusPill } from '@/components/ui/status-pill';
import { TextButton } from '@/components/ui/text-button';
import { LastUpdates } from '@/components/updates/last-updates';
import { useCheckNow } from '@/components/updates/use-check-now';
import { WhatsNew } from '@/components/updates/whats-new';
import { copyText } from '@/lib/clipboard';
import { __, __n } from '@/lib/i18n';
import { updateDetails } from '@/lib/update-details';
import { dayInZone, formatInZone } from '@/lib/zoned-time';
import { show as showSettings } from '@/routes/settings';
import { index } from '@/routes/tools';
import { index as backupsIndex } from '@/routes/tools/backups';
import { index as updatesIndex } from '@/routes/tools/updates';
import type { TemeUpdate, UpdatesPage } from '@/types';

/** The guide to updating: by hand, the settings it needs, and each host's own (issue 1920). */
const GUIDE = 'https://temecms.com/docs/updating-and-rolling-back/';

/** Minutes without a look from the updater before a request is no longer waited for (Q3a). */
const UPDATER_QUIET_MINUTES = 2;

/** The command that restores a backup, typed at the server as it is. */
const CODES = { command: 'php artisan teme:backup:restore' };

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

/** The card's own heading. */
function Lead({ children }: { children: ReactNode }) {
    return (
        <h2 id="update-lead" className="text-title font-semibold">
            {children}
        </h2>
    );
}

/** One thing to know before an update, on a line of its own. */
function Fact({ icon, children }: { icon: ReactNode; children: ReactNode }) {
    return (
        <li className="text-ink-2 flex gap-3">
            <span className="text-ink-3 flex h-lh shrink-0 items-center">
                {icon}
            </span>
            <span>{children}</span>
        </li>
    );
}

function HowUpdatesWork() {
    return (
        <TextButton asChild>
            <a
                href={GUIDE}
                target="_blank"
                rel="noreferrer"
                data-test="update-guide"
            >
                {__('How updates work')}
                <span className="sr-only"> {__('(opens in a new tab)')}</span>
            </a>
        </TextButton>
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
                          'No updater has looked for requests yet. Without one, update by hand: see How updates work.',
                      )
                    : __(
                          'No updater has looked for requests since :time. Without one, update by hand: see How updates work.',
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

/** An update that stopped, or was undone: what happened, why, and what the site runs. */
function Stopped({
    update,
    backup,
}: {
    update: TemeUpdate;
    /** The backup taken just before it, when there is one. */
    backup: string | null;
}) {
    return (
        <Notice
            tone="danger"
            data-test="update-why"
            title={
                update.status === 'switched_back'
                    ? __('The site went back to Teme :version', {
                          version: update.from,
                      })
                    : update.kind === 'rollback'
                      ? __('Going back to Teme :version didn’t work', {
                            version: update.to,
                        })
                      : __('The update to Teme :version didn’t work', {
                            version: update.to,
                        })
            }
        >
            {(update.error ?? '') !== '' && (
                <p>
                    <WithSettingsLink words={update.error ?? ''} />
                </p>
            )}
            <p>
                {__('Your site runs Teme :version.', {
                    version: update.from,
                })}
            </p>
            {update.status === 'failed' && backup !== null && (
                <p className="mt-2">
                    <WithCode
                        words={__(
                            'A backup was taken just before: :backup. If the database needs it, restore it at the server: :command, then choose that backup.',
                            { backup },
                        )}
                        codes={CODES}
                    />
                </p>
            )}
        </Notice>
    );
}

/**
 * Tools › Updates (I-3329), for the person who runs the site (issues 1918,
 * 1919 and 1920): the version that is ready and what an update means, what is
 * new in it, the last updates, and one line at the foot. Settings and
 * commands are in the guide, and a deploy's own particulars in the details
 * copied for support.
 */
export default function Updates(page: UpdatesPage) {
    const {
        running,
        newer,
        current,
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
        lastTookMinutes,
        cannotRun,
        hostKeepsRestorePoint,
        backsUpFirst,
    } = page;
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
    const top = newer[0] ?? null;
    // An update that stopped or was undone is said until another is asked for, or the site moved on by hand.
    const ended =
        update !== null &&
        ['failed', 'switched_back'].includes(update.status) &&
        update.from === running.version
            ? update
            : null;
    const endedBackup =
        ended === null
            ? null
            : (ended.backupRun ??
              deploys.find(
                  (run) =>
                      run.version === ended.to &&
                      ended.startedAt !== null &&
                      run.finishedAt >= ended.startedAt,
              )?.backupRun ??
              null);
    const securityBefore =
        top !== null && !top.security
            ? newer.find((release) => release.security)
            : undefined;
    const noBackup = !hostKeepsRestorePoint && !backsUpFirst;
    const { checkNow, checking } = useCheckNow({
        check,
        newest: newest?.version ?? null,
        waiting: top !== null,
    });
    const again = check.enabled && (
        <Button
            type="button"
            variant="outline"
            loading={checking}
            data-test="update-check-now"
            onClick={checkNow}
        >
            {checking ? __('Looking…') : __('Check now')}
        </Button>
    );
    const lookedAt =
        check.succeededAt === null
            ? __('Teme hasn’t looked for new versions yet.')
            : __('Teme last looked for new versions on :date.', {
                  date: when(check.succeededAt),
              });
    const copy = () =>
        void copyText(updateDetails(page)).then(
            () =>
                showToast({
                    type: 'success',
                    message: __(
                        'Copied: the version, the build, the host and the last update’s steps.',
                    ),
                }),
            () =>
                showToast({
                    type: 'error',
                    message: __('Your browser wouldn’t copy the details.'),
                }),
        );

    return (
        <>
            <Head title={__('Updates')} />
            {open && !quiet && update !== null && (
                <UpdateWaiting
                    key={update.id}
                    update={update}
                    lastTook={lastTookMinutes}
                />
            )}

            <FormPage
                title={__('Updates')}
                description={__(
                    'Which Teme this site runs, and the releases after it.',
                )}
            >
                <div className="grid grid-cols-1 gap-4">
                    {cannotRun !== null && (
                        <Notice
                            tone="warn"
                            role="status"
                            data-test="updates-cannot-run"
                            title={
                                cannotRun.certain
                                    ? __('Updates can’t run')
                                    : __('Teme’s last check didn’t work')
                            }
                        >
                            <p>
                                <WithSettingsLink words={cannotRun.words} />
                            </p>
                            {!cannotRun.certain && (
                                <p>
                                    {cannotRun.updatedAt === null
                                        ? __(
                                              'You can still try. If it fails, your site stays as it is and this page says why.',
                                          )
                                        : __(
                                              'But an update went through on :date, so you can still try. If it fails, your site stays as it is and this page says why.',
                                              {
                                                  date: when(
                                                      cannotRun.updatedAt,
                                                  ),
                                              },
                                          )}{' '}
                                    <Link
                                        href={showSettings({
                                            group: 'updates',
                                        })}
                                        className="underline"
                                    >
                                        {__('Open Settings › Updates')}
                                    </Link>
                                </p>
                            )}
                        </Notice>
                    )}

                    <Panel
                        aria-labelledby="update-lead"
                        data-test="update-card"
                    >
                        <PanelBody className="text-body grid-cols-1 justify-items-start gap-4 p-6">
                            {ended !== null && (
                                <Stopped update={ended} backup={endedBackup} />
                            )}
                            {quiet && update !== null ? (
                                <Asked
                                    update={update}
                                    seenAt={updaterSeenAt}
                                    when={when}
                                />
                            ) : !running.tagged ? (
                                <>
                                    <Lead>
                                        {__('This site runs its own build')}
                                    </Lead>
                                    <p className="text-ink-2">
                                        {__(
                                            'This build isn’t a release, so Teme doesn’t compare it with the releases.',
                                        )}
                                    </p>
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
                                    <div className="grid gap-1">
                                        <div className="flex flex-wrap items-center gap-3">
                                            <Lead>
                                                {__('Teme :version is ready', {
                                                    version: top.version,
                                                })}
                                            </Lead>
                                            {top.prerelease && (
                                                <StatusPill tone="neutral">
                                                    {__('Pre-release')}
                                                </StatusPill>
                                            )}
                                        </div>
                                        <p className="text-ink-2">
                                            {__(
                                                'You have :version. Released on :date.',
                                                {
                                                    version: running.version,
                                                    date: dayInZone(
                                                        top.publishedAt,
                                                        siteTimezone,
                                                    ),
                                                },
                                            )}
                                        </p>
                                    </div>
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
                                    <ul className="grid gap-2">
                                        <Fact
                                            icon={
                                                <Clock
                                                    aria-hidden="true"
                                                    className="size-4"
                                                />
                                            }
                                        >
                                            {lastTookMinutes === null
                                                ? __(
                                                      'It takes several minutes. Readers can’t open the site for part of it.',
                                                  )
                                                : __n(
                                                      'The last update took :count minute. Readers can’t open the site for part of it.|The last update took :count minutes. Readers can’t open the site for part of it.',
                                                      lastTookMinutes,
                                                  )}
                                        </Fact>
                                        {!noBackup && (
                                            <Fact
                                                icon={
                                                    <ShieldCheck
                                                        aria-hidden="true"
                                                        className="size-4"
                                                    />
                                                }
                                            >
                                                {hostKeepsRestorePoint
                                                    ? __(
                                                          'Your host keeps a restore point.',
                                                      )
                                                    : __(
                                                          'Your site is backed up first if the update changes the database.',
                                                      )}
                                            </Fact>
                                        )}
                                        {canUpdate === null && (
                                            <Fact
                                                icon={
                                                    <Undo2
                                                        aria-hidden="true"
                                                        className="size-4"
                                                    />
                                                }
                                            >
                                                {__(
                                                    'You can go back to :version afterwards.',
                                                    {
                                                        version:
                                                            running.version,
                                                    },
                                                )}
                                            </Fact>
                                        )}
                                    </ul>
                                    {noBackup && (
                                        <Notice
                                            tone="warn"
                                            data-test="update-no-backup"
                                            title={__(
                                                'Your site won’t be backed up first',
                                            )}
                                        >
                                            {__(
                                                'Backups aren’t set up. Without one, a database change can’t be undone.',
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
                                    {canUpdate !== null && (
                                        <p
                                            id="update-reason"
                                            className="text-ink-2"
                                        >
                                            {canUpdate}
                                        </p>
                                    )}
                                    <div className="flex flex-wrap gap-3">
                                        <AskForUpdate
                                            version={top.version}
                                            kind="update"
                                            label={
                                                ended?.kind === 'update'
                                                    ? __('Try again')
                                                    : __('Update now')
                                            }
                                            disabled={canUpdate !== null}
                                            withoutBackup={noBackup}
                                            describedBy={
                                                canUpdate !== null
                                                    ? 'update-reason'
                                                    : runningWork.length > 0
                                                      ? 'update-running-work'
                                                      : undefined
                                            }
                                            testId="update-now"
                                        />
                                        {ended !== null && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                data-test="update-copy-details"
                                                onClick={copy}
                                            >
                                                {__('Copy details for support')}
                                            </Button>
                                        )}
                                    </div>
                                </>
                            ) : (
                                <>
                                    <div className="grid gap-1">
                                        {newest !== null && check.enabled && (
                                            <p className="text-ok-ink flex items-center gap-2 font-semibold">
                                                <CircleCheck
                                                    aria-hidden="true"
                                                    className="size-5 shrink-0"
                                                />
                                                {__(
                                                    'You have the newest version',
                                                )}
                                            </p>
                                        )}
                                        <Lead>
                                            {__('Teme :version', {
                                                version: running.version,
                                            })}
                                        </Lead>
                                    </div>
                                    <p className="text-ink-2">
                                        {check.enabled
                                            ? `${__('Teme looks for new versions every hour.')} ${lookedAt}`
                                            : __(
                                                  'Looking for new versions is switched off on this server, so Teme can’t say whether a newer one is out.',
                                              )}
                                    </p>
                                    {again}
                                </>
                            )}
                            {check.enabled && check.error !== null && (
                                <Notice
                                    tone="warn"
                                    data-test="update-check-error"
                                >
                                    {check.error}
                                </Notice>
                            )}
                        </PanelBody>
                    </Panel>

                    <WhatsNew
                        releases={
                            newer.length > 0
                                ? newer
                                : current === null
                                  ? []
                                  : [current]
                        }
                        running={newer.length === 0}
                        when={(iso) => dayInZone(iso, siteTimezone)}
                    />

                    <LastUpdates
                        deploys={deploys}
                        running={running.version}
                        rollback={rollback}
                        when={when}
                    />

                    <div
                        className="text-small text-ink-2 flex flex-wrap items-center gap-x-5 gap-y-2 px-1"
                        data-test="updates-foot"
                    >
                        {top !== null && check.enabled && (
                            <>
                                <span>{lookedAt}</span>
                                <TextButton
                                    disabled={checking}
                                    data-test="update-check-now"
                                    onClick={checkNow}
                                >
                                    {checking
                                        ? __('Looking…')
                                        : __('Check now')}
                                </TextButton>
                            </>
                        )}
                        <HowUpdatesWork />
                        {(ended === null || top === null) && (
                            <TextButton
                                data-test="update-copy-details"
                                onClick={copy}
                            >
                                {__('Copy details for support')}
                            </TextButton>
                        )}
                    </div>
                </div>
            </FormPage>
        </>
    );
}
