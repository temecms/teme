import { router } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import type { ReactNode } from 'react';
import { toast } from 'sonner';
import ExtensionsController from '@/actions/App/Http/Admin/ExtensionsController';
import { useAsk } from '@/components/extensions/use-ask';
import { STEPS, stepLabel } from '@/components/extensions/words';
import { Button } from '@/components/ui/button';
import { Notice } from '@/components/ui/notice';
import { formatDateTime } from '@/lib/dates';
import { __ } from '@/lib/i18n';
import type {
    ExtensionKind,
    ExtensionRequestDetail,
    ExtensionsData,
} from '@/types';

/** When the installer was last there, for a notice that waits for it. */
function lastSeen(data: ExtensionsData): string {
    return data.installerSeenAt === null
        ? __('No installer has run on this server yet.')
        : __('The installer was last seen :when.', {
              when: formatDateTime(data.installerSeenAt),
          });
}

/** What the open request does, as its notice's title. */
function doing(open: ExtensionRequestDetail): string {
    return open.action === 'rollback'
        ? __('The last change is being undone')
        : __(':name is being installed', { name: open.label ?? '' });
}

/**
 * What the installer is doing, or couldn't do, at the top of Plugins or
 * Themes (issue 1751), for what has no row or card of its own to say it on:
 * an install under way, waiting for a yes or for the installer, or failed; an
 * undo; and everything waiting for a rebuild after Teme was updated. Nothing
 * when none of these is so.
 */
export function InstallNotices({
    data,
    kind,
    rows,
    onOpen,
}: {
    data: ExtensionsData;
    kind: ExtensionKind;
    /** The packages with a row or a card on this page. */
    rows: string[];
    /** Opens a request's sheet. */
    onOpen: (id: string) => void;
}) {
    const { ask, busy, password } = useAsk();
    const open =
        data.open !== null &&
        data.open.kind === kind &&
        (data.open.action === 'rollback' ||
            (data.open.action === 'install' &&
                !rows.includes(data.open.package ?? '')))
            ? data.open
            : null;
    const failures = data.failures.filter((failure) => failure.kind === kind);

    // One that was followed here and has now ended well says so.
    const followed = useRef<ExtensionRequestDetail | null>(null);

    useEffect(() => {
        const last = followed.current;
        followed.current = open;

        if (
            last !== null &&
            last.id !== open?.id &&
            data.requests.some(
                (request) =>
                    request.id === last.id && request.status === 'done',
            )
        ) {
            toast.success(
                last.action === 'rollback'
                    ? __('The last change was undone.')
                    : __(':name is installed.', { name: last.label ?? '' }),
            );
        }
    }, [open, data.requests]);

    const cancel = (id: string) => (
        <Button
            type="button"
            size="sm"
            variant="ghost"
            loading={busy}
            data-test="install-cancel"
            onClick={() => ask({ url: ExtensionsController.cancel.url(id) })}
        >
            {__('Cancel')}
        </Button>
    );
    const see = (id: string, words: string, first = true) => (
        <Button
            type="button"
            size="sm"
            variant={first ? 'neutral' : 'ghost'}
            data-test="install-open"
            onClick={() => onOpen(id)}
        >
            {words}
        </Button>
    );
    const actions = (children: ReactNode) => (
        <div className="flex flex-wrap gap-2">{children}</div>
    );

    return (
        <>
            {data.held !== null && (
                <Notice
                    tone="warn"
                    role="status"
                    title={
                        kind === 'plugin'
                            ? __('The plugins you added wait for a rebuild')
                            : __('The themes you added wait for a rebuild')
                    }
                    data-test="extension-held"
                >
                    <p className="break-words">
                        {data.held.reason ??
                            __(
                                'Teme was updated. The installer rebuilds them for the new version the next time it runs.',
                            )}{' '}
                        {!data.installerPresent && lastSeen(data)}
                    </p>
                </Notice>
            )}

            {open?.status === 'waiting' && (
                <Notice
                    tone="warn"
                    role="status"
                    title={__(':name waits for your agreement', {
                        name: open.label ?? '',
                    })}
                    action={see(open.id, __('Read what it asks'))}
                    data-test="install-waiting"
                >
                    {__('The installer found something you should read first.')}
                </Notice>
            )}

            {open?.status === 'requested' && !data.installerPresent && (
                <Notice
                    tone="warn"
                    role="status"
                    title={
                        open.action === 'rollback'
                            ? __(
                                  'Undoing the last change waits: the installer isn’t running',
                              )
                            : __(
                                  ':name is waiting: the installer isn’t running',
                                  { name: open.label ?? '' },
                              )
                    }
                    action={actions(
                        <>
                            {see(open.id, __('How to start it'))}
                            {cancel(open.id)}
                        </>,
                    )}
                    data-test="install-stopped"
                >
                    {lastSeen(data)}{' '}
                    {__('It goes on by itself once the installer runs.')}
                </Notice>
            )}

            {open !== null &&
                (open.status === 'running' ||
                    (open.status === 'requested' && data.installerPresent)) && (
                    <Notice
                        tone="info"
                        role="status"
                        title={doing(open)}
                        action={see(open.id, __('Show the steps'))}
                        data-test="install-running"
                    >
                        {open.step === null
                            ? __('Getting ready.')
                            : __('Step :at of :all: :step.', {
                                  at:
                                      STEPS.findIndex(
                                          (step) => step === open.step,
                                      ) + 1,
                                  all: STEPS.length,
                                  step: stepLabel(open.step),
                              })}{' '}
                        {__('Your site stays up.')}
                    </Notice>
                )}

            {failures.map((failure) => (
                <Notice
                    key={failure.id}
                    tone="danger"
                    title={
                        failure.label === null
                            ? __('The last change couldn’t be undone')
                            : __(':name couldn’t be installed', {
                                  name: failure.label,
                              })
                    }
                    action={actions(
                        <>
                            {failure.canTryAgain && (
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="neutral"
                                    loading={busy}
                                    disabled={data.open !== null}
                                    data-test="install-again"
                                    onClick={() =>
                                        ask({
                                            url: ExtensionsController.again.url(
                                                failure.id,
                                            ),
                                        })
                                    }
                                >
                                    {__('Try again')}
                                </Button>
                            )}
                            {see(
                                failure.id,
                                __('See why'),
                                !failure.canTryAgain,
                            )}
                        </>,
                    )}
                    onDismiss={() =>
                        router.post(
                            ExtensionsController.dismiss.url(failure.id),
                            {},
                            { preserveScroll: true, preserveState: true },
                        )
                    }
                    data-test="install-failed"
                >
                    <p className="line-clamp-3 break-words">
                        {failure.error ?? ''}
                    </p>
                    <p>{__('Nothing on your site was changed.')}</p>
                </Notice>
            ))}
            {password}
        </>
    );
}
