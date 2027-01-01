import { router } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import { toast } from 'sonner';
import ManagementApiController from '@/actions/App/Http/Admin/Settings/ManagementApiController';
import { AccessChooser } from '@/components/apps/access-chooser';
import type { AccessGroup, AccessSet } from '@/components/apps/access-chooser';
import { ConfirmAction } from '@/components/confirm-action';
import { send } from '@/components/editor/editor-http';
import { useAsk } from '@/components/extensions/use-ask';
import { ResponsiveSheetContent } from '@/components/patterns/responsive-sheet';
import { Button } from '@/components/ui/button';
import { Notice } from '@/components/ui/notice';
import {
    Sheet,
    SheetBody,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { formatDate, formatRecent } from '@/lib/dates';
import { __ } from '@/lib/i18n';

/** One token or connected app: never its secret, only its start. */
export type Connection = {
    id: string;
    name: string;
    /** The start of a token; null for an app that signed in. */
    start: string | null;
    person: string;
    may: string[];
    /** What it may do, one by one, when no choice of ticks says it; null for any other. */
    only: string[] | null;
    changes: number;
    createdAt: string | null;
    lastUsedAt: string | null;
    expiresAt: string | null;
    live: boolean;
};

type Change = {
    id: string;
    text: string;
    at: string;
    undone: boolean;
    undoable: boolean;
};

/** A moment as people say it: "Today, 08:52". */
export function recently(at: string): string {
    return formatRecent(at, {
        today: (time) => __('Today, :time', { time }),
        yesterday: (time) => __('Yesterday, :time', { time }),
    });
}

/** What it did, the newest first, each with its Undo. */
function WhatItDid({ connection }: { connection: Connection }) {
    const [changes, setChanges] = useState<Change[] | null>(null);
    const [next, setNext] = useState<string | null>(null);
    const [failed, setFailed] = useState(false);
    const [busy, setBusy] = useState<string | null>(null);
    const [refused, setRefused] = useState<{ id: string; why: string } | null>(
        null,
    );
    const id = connection.id;

    const load = useCallback(
        async (after: string | null) => {
            setFailed(false);

            try {
                const route = ManagementApiController.changes.get(
                    { key: id },
                    after === null ? undefined : { query: { after } },
                );
                const reply = await send(route);

                if (reply.status !== 200) {
                    setFailed(true);

                    return;
                }

                const more = reply.body.changes as Change[];
                setChanges((now) =>
                    after === null ? more : [...(now ?? []), ...more],
                );
                setNext(reply.body.next as string | null);
            } catch {
                setFailed(true);
            }
        },
        [id],
    );

    useEffect(() => {
        // eslint-disable-next-line react-hooks/set-state-in-effect -- the first page, once the sheet opens
        void load(null);
    }, [load]);

    const undo = async (change: Change) => {
        setBusy(change.id);
        setRefused(null);

        try {
            const reply = await send(
                ManagementApiController.undo.post({ change: change.id }),
            );

            if (reply.status === 200) {
                setChanges(
                    (now) =>
                        now?.map((one) =>
                            one.id === change.id
                                ? { ...one, undone: true }
                                : one,
                        ) ?? null,
                );
                toast.success(__('Undone.'));
                router.reload({ only: ['connections'] });
            } else {
                const errors = reply.body.errors as
                    | Record<string, string[]>
                    | undefined;
                setRefused({
                    id: change.id,
                    why:
                        errors?.change?.[0] ??
                        __('That could not be undone. Try again.'),
                });
            }
        } catch {
            setRefused({
                id: change.id,
                why: __('That could not be undone. Try again.'),
            });
        } finally {
            setBusy(null);
        }
    };

    if (failed && changes === null) {
        return (
            <div className="flex flex-wrap items-center gap-3">
                <p role="alert" className="text-body text-ink-2">
                    {__('What it did could not be read.')}
                </p>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => void load(null)}
                >
                    {__('Try again')}
                </Button>
            </div>
        );
    }

    if (changes === null) {
        return (
            <p role="status" className="text-body text-ink-2">
                {__('Loading…')}
            </p>
        );
    }

    if (changes.length === 0) {
        return (
            <p className="text-body text-ink-2">
                {__('Nothing yet. Each change it makes is listed here.')}
            </p>
        );
    }

    return (
        <div className="grid gap-2">
            <ul data-test="connection-changes">
                {changes.map((change) => (
                    <li
                        key={change.id}
                        className="border-line grid gap-1 border-b py-2 last:border-b-0"
                    >
                        <div className="flex items-start justify-between gap-3">
                            <div className="grid min-w-0">
                                <p className="text-body text-ink">
                                    {change.text}
                                </p>
                                <p className="text-small text-ink-2">
                                    {recently(change.at)}
                                </p>
                            </div>
                            {change.undone || !change.undoable ? (
                                <p className="text-small text-ink-2 shrink-0">
                                    {change.undone
                                        ? __('Undone')
                                        : __('Can’t be undone')}
                                </p>
                            ) : (
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    className="shrink-0"
                                    loading={busy === change.id}
                                    disabled={busy !== null}
                                    data-test="connection-undo"
                                    onClick={() => void undo(change)}
                                >
                                    {__('Undo')}
                                    <span className="sr-only">
                                        : {change.text}
                                    </span>
                                </Button>
                            )}
                        </div>
                        {refused?.id === change.id && (
                            <p
                                role="alert"
                                className="text-small text-danger-ink"
                            >
                                {refused.why}
                            </p>
                        )}
                    </li>
                ))}
            </ul>
            {next !== null && (
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    className="justify-self-start"
                    data-test="connection-older"
                    onClick={() => void load(next)}
                >
                    {__('Show older')}
                </Button>
            )}
            {failed && (
                <p role="alert" className="text-small text-danger-ink">
                    {__('What it did could not be read.')}
                </p>
            )}
        </div>
    );
}

/** One connection's own part of the sheet; keyed by it, so each opens fresh. */
function Opened({
    connection,
    sets,
    groups,
    onClose,
}: {
    connection: Connection;
    sets: AccessSet[];
    groups: AccessGroup[];
    onClose: () => void;
}) {
    const [may, setMay] = useState(connection.may);
    const { ask, busy, password } = useAsk(
        __('Changing or stopping an app asks for your password.'),
    );
    const token = connection.start !== null;
    const same =
        may.length === connection.may.length &&
        may.every((tick) => connection.may.includes(tick));
    const stop = token ? __('Revoke token') : __('Disconnect');

    const facts: [string, string][] = [
        [__('Works as'), connection.person],
        token
            ? [__('Token'), `${connection.start}…`]
            : [__('Signed in'), __('On this site')],
        [
            __('Since'),
            connection.createdAt === null
                ? '—'
                : formatDate(connection.createdAt),
        ],
        [
            __('Ends'),
            connection.expiresAt === null
                ? __('Never')
                : formatDate(connection.expiresAt),
        ],
    ];

    return (
        <>
            {password}
            <SheetHeader>
                <SheetTitle>{connection.name}</SheetTitle>
                <SheetDescription className="sr-only">
                    {__('What it did, and what it may do.')}
                </SheetDescription>
            </SheetHeader>
            <SheetBody>
                <dl className="grid grid-cols-2 gap-x-4 gap-y-3">
                    {facts.map(([name, value]) => (
                        <div key={name} className="min-w-0">
                            <dt className="text-small text-ink-2">{name}</dt>
                            <dd className="text-body text-ink">{value}</dd>
                        </div>
                    ))}
                </dl>
                <section className="grid gap-2">
                    <h3 className="text-body text-ink font-semibold">
                        {__('What it did')}
                    </h3>
                    <WhatItDid connection={connection} />
                </section>
                <section className="grid gap-3">
                    <h3 className="text-body text-ink font-semibold">
                        {__('What it may do')}
                    </h3>
                    {connection.only !== null && (
                        <Notice tone="info">
                            {__(
                                'It may do exactly this: :what. Saving a choice below replaces it.',
                                { what: connection.only.join('; ') },
                            )}
                        </Notice>
                    )}
                    <AccessChooser
                        sets={sets}
                        groups={groups}
                        may={may}
                        onChange={setMay}
                    />
                </section>
            </SheetBody>
            <SheetFooter>
                <ConfirmAction
                    title={__('Stop “:name”?', { name: connection.name })}
                    description={
                        token
                            ? __(
                                  'Anything using this token is refused at once. What it made stays.',
                              )
                            : __(
                                  'It is refused at once. What it made stays. To use it again, connect it again.',
                              )
                    }
                    confirmLabel={stop}
                    cancelLabel={__('Keep it')}
                    onConfirm={() =>
                        ask({
                            url: ManagementApiController.destroy.url({
                                key: connection.id,
                            }),
                            method: 'delete',
                            onDone: onClose,
                        })
                    }
                >
                    <Button
                        type="button"
                        variant="ghost"
                        className="text-danger-ink me-auto"
                        disabled={busy}
                        data-test="connection-stop"
                    >
                        {stop}
                    </Button>
                </ConfirmAction>
                <Button
                    type="button"
                    loading={busy}
                    disabled={same || may.length === 0 || !connection.live}
                    data-test="connection-save"
                    onClick={() =>
                        ask({
                            url: ManagementApiController.change.url({
                                key: connection.id,
                            }),
                            method: 'patch',
                            data: { may },
                        })
                    }
                >
                    {__('Save')}
                </Button>
            </SheetFooter>
        </>
    );
}

/**
 * One token or connected app, opened (issue 1880): what it did with Undo,
 * what it may do, and stopping it.
 */
export function ConnectionSheet({
    connection,
    sets,
    groups,
    onClose,
}: {
    connection: Connection | null;
    sets: AccessSet[];
    groups: AccessGroup[];
    onClose: () => void;
}) {
    return (
        <Sheet
            open={connection !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <ResponsiveSheetContent side="right" data-test="connection-sheet">
                {connection !== null && (
                    <Opened
                        key={connection.id}
                        connection={connection}
                        sets={sets}
                        groups={groups}
                        onClose={onClose}
                    />
                )}
            </ResponsiveSheetContent>
        </Sheet>
    );
}
