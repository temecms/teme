import { CircleCheck, Loader2, Minus } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import ExtensionsController from '@/actions/App/Http/Admin/ExtensionsController';
import { send } from '@/components/editor/editor-http';
import { ResponsiveDialogContent } from '@/components/patterns/responsive-dialog';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Notice } from '@/components/ui/notice';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { ExtensionRequestDetail } from '@/types';

/** How often the request is read again, in milliseconds. */
const POLL_MS = 2000;

/** The installer's seven steps, as the three a person follows. */
const PARTS: { words: () => string; steps: string[] }[] = [
    {
        words: () => __('Getting it'),
        steps: ['checking', 'preparing', 'fetching'],
    },
    {
        words: () => __('Checking it is safe to add'),
        steps: ['verifying', 'validating'],
    },
    {
        words: () => __('Adding it to your site'),
        steps: ['switching', 'finishing'],
    },
];

/**
 * An install as it happens (issue 1374): three plain steps, read again until
 * the installer ends. Done, the page takes over to offer turning it on. It
 * may be closed; the installer carries on. What needs more than waiting, a
 * failure, an agreement or a server with no installer, says so and opens the
 * request's own sheet.
 */
export function InstallDialog({
    requestId,
    label,
    onClose,
    onDone,
    onDetails,
}: {
    requestId: string | null;
    label: string;
    onClose: () => void;
    onDone: () => void;
    onDetails: (id: string) => void;
}) {
    const [request, setRequest] = useState<ExtensionRequestDetail | null>(null);
    const [present, setPresent] = useState(true);
    const done = useRef(onDone);
    done.current = onDone;

    useEffect(() => {
        setRequest(null);

        if (requestId === null) {
            return;
        }

        let stopped = false;
        let timer = 0;

        const read = async () => {
            try {
                const answer = await send(ExtensionsController.show(requestId));

                if (stopped) {
                    return;
                }

                if (answer.status === 200) {
                    const now = answer.body.request as ExtensionRequestDetail;
                    setRequest(now);
                    setPresent(answer.body.installerPresent === true);

                    if (now.status === 'done') {
                        done.current();

                        return;
                    }

                    if (['failed', 'cancelled'].includes(now.status)) {
                        return;
                    }
                }
            } catch {
                // The connection dropped: read again at the next turn.
            }

            timer = window.setTimeout(() => void read(), POLL_MS);
        };

        void read();

        return () => {
            stopped = true;
            window.clearTimeout(timer);
        };
    }, [requestId]);

    const at = PARTS.findIndex((part) =>
        part.steps.includes(request?.step ?? ''),
    );
    const status = request?.status;
    const stuck =
        status === 'failed'
            ? __('It couldn’t be installed. Nothing on your site changed.')
            : status === 'cancelled'
              ? __('The install was cancelled. Nothing on your site changed.')
              : status === 'waiting'
                ? __('The installer found something you should read first.')
                : status === 'requested' && !present
                  ? __(
                        'It waits for the installer, which isn’t running on this server.',
                    )
                  : null;

    return (
        <Dialog
            open={requestId !== null}
            onOpenChange={(next) => !next && onClose()}
        >
            {requestId !== null && (
                <ResponsiveDialogContent data-test="install-dialog">
                    <DialogHeader>
                        <DialogTitle>
                            {__('Installing :name', { name: label })}
                        </DialogTitle>
                        <DialogDescription>
                            {__(
                                'Your site keeps running as it is until this is done.',
                            )}
                        </DialogDescription>
                    </DialogHeader>
                    {stuck === null ? (
                        <ol className="grid gap-3" aria-live="polite">
                            {PARTS.map((part, index) => {
                                const over = at > index || status === 'done';
                                const on = !over && index === Math.max(at, 0);
                                const Icon = over
                                    ? CircleCheck
                                    : on
                                      ? Loader2
                                      : Minus;

                                return (
                                    <li
                                        key={index}
                                        aria-current={on ? 'step' : undefined}
                                        className={cn(
                                            'flex items-center gap-2',
                                            !over && !on && 'text-ink-2',
                                        )}
                                    >
                                        <Icon
                                            aria-hidden="true"
                                            className={cn(
                                                'size-4 shrink-0',
                                                over && 'text-ok-ink',
                                                on &&
                                                    'motion-safe:animate-spin',
                                            )}
                                        />
                                        {part.words()}
                                    </li>
                                );
                            })}
                        </ol>
                    ) : (
                        <Notice
                            tone={status === 'failed' ? 'danger' : 'warn'}
                            role="status"
                            data-test="install-stuck"
                        >
                            {stuck}
                        </Notice>
                    )}
                    <DialogFooter>
                        <DialogClose asChild>
                            <Button type="button" variant="neutral">
                                {__('Close')}
                            </Button>
                        </DialogClose>
                        {stuck !== null && (
                            <Button
                                type="button"
                                data-test="install-details"
                                onClick={() => onDetails(requestId)}
                            >
                                {status === 'failed'
                                    ? __('See why')
                                    : __('See what to do')}
                            </Button>
                        )}
                    </DialogFooter>
                </ResponsiveDialogContent>
            )}
        </Dialog>
    );
}
