import { Check, Plus } from 'lucide-react';
import type { RequestPayload } from '@inertiajs/core';
import ExtensionsController from '@/actions/App/Http/Admin/ExtensionsController';
import { useAsk } from '@/components/extensions/use-ask';
import { ResponsiveDialogContent } from '@/components/patterns/responsive-dialog';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { StatusPill } from '@/components/ui/status-pill';
import { __ } from '@/lib/i18n';
import type { ExtensionRequestDetail, PluginRowPage } from '@/types';

/** What a waiting update asks for, as the installer found it. */
type Access = { version: string; words: string[] };

/** The access a waiting request asks for, when that is all it waits for. */
export function accessOf(
    request: ExtensionRequestDetail | null,
): Access | null {
    const access = request?.needs.access as Access | undefined;

    return access === undefined || Object.keys(request?.needs ?? {}).length > 1
        ? null
        : access;
}

/**
 * A new version that asks for more (issue 1373), before anything changes:
 * what is new, what was agreed to before, and two answers. No keeps the
 * version that runs; yes lets the installer go on.
 */
export function AccessDialog({
    plugin,
    request,
    onClose,
}: {
    plugin: PluginRowPage | null;
    request: ExtensionRequestDetail | null;
    onClose: () => void;
}) {
    const { ask, busy, password } = useAsk(
        __('Your answer asks for your password.'),
    );
    const access = accessOf(request);
    const open = plugin !== null && request !== null && access !== null;

    return (
        <Dialog open={open} onOpenChange={(next) => !next && onClose()}>
            {open && (
                <ResponsiveDialogContent data-test="access-dialog">
                    <DialogHeader>
                        <DialogTitle>
                            {__(':name :version asks for more access', {
                                name: plugin.label,
                                version: access.version,
                            })}
                        </DialogTitle>
                        <DialogDescription>
                            {__(
                                'You have :version now. It keeps running, exactly as it is, unless you agree.',
                                { version: plugin.version },
                            )}
                        </DialogDescription>
                    </DialogHeader>
                    <section className="grid gap-2">
                        <h3 className="text-body font-semibold">
                            {__('New in :version', { version: access.version })}
                        </h3>
                        <ul className="grid gap-2" data-test="access-new">
                            {access.words.map((words) => (
                                <li key={words} className="flex gap-2">
                                    <Plus
                                        aria-hidden="true"
                                        className="mt-1 size-4 shrink-0"
                                    />
                                    <span className="min-w-0 flex-1">
                                        {words}
                                    </span>
                                    <StatusPill tone="warn">
                                        {__('New')}
                                    </StatusPill>
                                </li>
                            ))}
                        </ul>
                    </section>
                    {plugin.agreed.length > 0 && (
                        <section className="grid gap-2">
                            <h3 className="text-body font-semibold">
                                {__('You agreed to this before')}
                            </h3>
                            <ul className="text-ink-2 grid gap-2">
                                {plugin.agreed.map((line) => (
                                    <li key={line.words} className="flex gap-2">
                                        <Check
                                            aria-hidden="true"
                                            className="mt-1 size-4 shrink-0"
                                        />
                                        <span>{line.words}</span>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )}
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="neutral"
                            data-test="access-stay"
                            onClick={() =>
                                ask({
                                    url: ExtensionsController.cancel.url(
                                        request.id,
                                    ),
                                    onDone: onClose,
                                })
                            }
                        >
                            {__('Stay on :version', {
                                version: plugin.version,
                            })}
                        </Button>
                        <Button
                            type="button"
                            variant="primary"
                            loading={busy}
                            data-test="access-agree"
                            onClick={() =>
                                ask({
                                    url: ExtensionsController.agree.url(
                                        request.id,
                                    ),
                                    data: {
                                        needs: request.needs,
                                    } as RequestPayload,
                                    onDone: onClose,
                                })
                            }
                        >
                            {__('Agree and update')}
                        </Button>
                    </DialogFooter>
                    {password}
                </ResponsiveDialogContent>
            )}
        </Dialog>
    );
}
