import { Link } from '@inertiajs/react';
import { useState } from 'react';
import { AskForUpdate } from '@/components/tools/update-progress';
import { Panel, PanelBody } from '@/components/ui/panel';
import { TextButton } from '@/components/ui/text-button';
import { __ } from '@/lib/i18n';
import { index as backupsIndex } from '@/routes/tools/backups';
import type { UpdatesPage } from '@/types';

/** How many show before the rest is asked for. */
const FEW = 3;

type Deploy = UpdatesPage['deploys'][number];

/** One line for each time the site moved to a version: a restart of the same one says nothing new. */
function moves(deploys: Deploy[]): Deploy[] {
    return deploys.filter((run, at) => {
        const before = deploys[at + 1];

        return !(
            run.outcome === 'deployed' &&
            before?.outcome === 'deployed' &&
            before.version === run.version
        );
    });
}

/** The way back to the release before, or why there is none. */
function GoBack({
    rollback,
}: {
    rollback: NonNullable<UpdatesPage['rollback']>;
}) {
    return rollback.refusal === null ? (
        <AskForUpdate
            version={rollback.version}
            kind="rollback"
            label={__('Go back to :version', { version: rollback.version })}
            variant="outline"
            testId="update-rollback"
        />
    ) : (
        <p className="text-small text-ink-2 w-full">{rollback.refusal}</p>
    );
}

/**
 * Your last updates: each version and when, the one that runs named, one that
 * didn't work with why, and the way back to the one before. The rest of a
 * deploy is in the details for support.
 */
export function LastUpdates({
    deploys,
    running,
    rollback,
    when,
}: {
    deploys: Deploy[];
    running: string;
    rollback: UpdatesPage['rollback'];
    when: (iso: string) => string;
}) {
    const [all, setAll] = useState(false);
    const list = moves(deploys);

    if (list.length === 0) {
        return null;
    }

    const now = list.findIndex(
        (run) => run.outcome === 'deployed' && run.version === running,
    );
    const back =
        rollback === null
            ? -1
            : list.findIndex(
                  (run, at) =>
                      at > now &&
                      run.outcome === 'deployed' &&
                      run.version === rollback.version,
              );
    // The one to go back to is never among those not shown.
    const shown = all ? list : list.slice(0, Math.max(FEW, back + 1));
    const goBack = rollback !== null && <GoBack rollback={rollback} />;

    return (
        <Panel aria-labelledby="updates-past" data-test="updates-past">
            <PanelBody className="text-body gap-1 px-6 py-5">
                <h2 id="updates-past" className="text-lead font-semibold">
                    {__('Your last updates')}
                </h2>
                <ul className="divide-line divide-y">
                    {shown.map((run, at) => (
                        <li
                            key={`${run.version}-${run.finishedAt}`}
                            className="flex min-h-13 flex-wrap items-center justify-between gap-x-4 gap-y-2 py-2"
                        >
                            <div className="grid min-w-0">
                                <span className="font-medium">
                                    {__('Teme :version', {
                                        version: run.version,
                                    })}
                                </span>
                                <span className="text-small text-ink-3">
                                    {when(run.finishedAt)}
                                    {at === now && ` · ${__('running now')}`}
                                    {run.outcome !== 'deployed' &&
                                        ` · ${__('didn’t work')}`}
                                    {run.backupRun !== null && (
                                        <>
                                            {' · '}
                                            <Link
                                                href={backupsIndex()}
                                                className="underline"
                                            >
                                                {__('See the backup')}
                                            </Link>
                                        </>
                                    )}
                                </span>
                                {run.outcome !== 'deployed' && (
                                    <span className="text-small text-ink-2">
                                        {run.sentence}
                                    </span>
                                )}
                            </div>
                            {at === back && goBack}
                        </li>
                    ))}
                </ul>
                {/* Longer ago than the list reaches. */}
                {back === -1 && goBack}
                {shown.length < list.length && (
                    <TextButton
                        onClick={() => setAll(true)}
                        className="justify-self-start"
                    >
                        {__('Show all :count', { count: list.length })}
                    </TextButton>
                )}
            </PanelBody>
        </Panel>
    );
}
