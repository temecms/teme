import type { UpdatesPage } from '@/types';

/**
 * What Copy details for support puts on the clipboard (issue 1920): the
 * version, the build, the host and the last update's steps, for a report. In
 * English, for whoever reads the report, with times in UTC; it names no
 * person, no address and no setting's value.
 */
export function updateDetails(page: UpdatesPage): string {
    const { running, check, update, deploys } = page;
    const lines = [
        `Teme ${running.version}${running.tagged ? '' : ' (its own build)'}`,
        `Build: ${running.revision ?? 'unknown'}`,
        `Releases: ${running.channel}${running.channelSet ? ', set on the server' : ''}`,
        `Updater: ${page.platform ?? 'none'}, last seen ${page.updaterSeenAt ?? 'never'}`,
        `Checks: ${check.enabled ? 'on' : 'off'}, last ${check.checkedAt ?? 'never'}${check.error === null ? '' : `, ${check.error}`}`,
        `Newest release: ${page.newest?.version ?? 'unknown'}`,
        `Backup before an update: ${page.hostKeepsRestorePoint ? 'the host’s' : page.backsUpFirst ? 'yes' : 'no'}`,
    ];

    if (page.cannotRun !== null) {
        lines.push(`The host’s last answer: ${page.cannotRun.words}`);
    }

    if (update !== null) {
        lines.push(
            '',
            `Last ${update.kind}: ${update.from} to ${update.to}, ${update.status}, asked ${update.requestedAt}`,
            ...update.steps.map(
                (step) =>
                    `- ${step.step}: ${step.state}${step.finishedAt === null ? '' : ` ${step.finishedAt}`}${step.detail === null ? '' : ` (${step.detail})`}`,
            ),
            ...(update.error === null ? [] : [`Why: ${update.error}`]),
        );
    }

    if (deploys.length > 0) {
        lines.push(
            '',
            'Deploys:',
            ...deploys.map(
                (run) =>
                    `- ${run.finishedAt} ${run.version} ${run.outcome}, ${run.migrations} migrations${run.backupRun === null ? '' : ', after a backup'}: ${run.sentence}`,
            ),
        );
    }

    return lines.join('\n');
}
