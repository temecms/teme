import { useState } from 'react';
import PluginsController from '@/actions/App/Http/Admin/PluginsController';
import { useAsk } from '@/components/extensions/use-ask';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { StatusPill } from '@/components/ui/status-pill';
import { formatDate } from '@/lib/dates';
import { __ } from '@/lib/i18n';
import type { PluginHostRow, PluginRowPage } from '@/types';

/** Who agreed and when, and where the host was named, in one line. */
function hostLine(row: PluginHostRow): string {
    const named = row.setting
        ? __('Named in its settings')
        : row.title === ''
          ? ''
          : __('Named by “:title”', { title: row.title });
    const agreed =
        row.waiting || row.at === null
            ? ''
            : row.by === null
              ? __('Agreed on :date', { date: formatDate(row.at) })
              : __('Agreed by :person, :date', {
                    person: row.by,
                    date: formatDate(row.at),
                });

    return [agreed, named].filter(Boolean).join(' · ');
}

/**
 * The hosts people named that a plugin may reach (issue 469): those that
 * wait first, each with Agree, then those agreed, each with Remove. A host
 * its settings name is changed there, so it has no button.
 */
export function HostsList({
    plugin,
    hosts,
}: {
    plugin: PluginRowPage;
    hosts: PluginHostRow[];
}) {
    const { ask, busy, password } = useAsk(
        __('Agreeing to a host asks for your password.'),
    );
    const [removing, setRemoving] = useState<string | null>(null);

    return (
        <section
            aria-labelledby="details-hosts"
            className="grid gap-2"
            data-test="details-hosts"
        >
            <h3 id="details-hosts" className="text-small font-semibold">
                {__('Hosts it may reach')}
            </h3>
            {hosts.length === 0 ? (
                <p className="text-small text-ink-2">
                    {__(
                        'No hosts yet. When someone types an address into this plugin, its host shows here.',
                    )}
                </p>
            ) : (
                <>
                    <p className="text-small text-ink-2">
                        {__('An agreed host stays agreed until you remove it.')}
                    </p>
                    <ul className="grid gap-3">
                        {hosts.map((row) => (
                            <li
                                key={`${row.setting ? 'setting' : 'record'}-${row.host}`}
                                className="flex flex-wrap items-center justify-between gap-2"
                                data-test="details-host"
                            >
                                <div className="grid min-w-0 flex-1 basis-60 gap-1">
                                    <span className="text-small font-mono wrap-anywhere">
                                        {row.host}
                                    </span>
                                    <span className="text-caption text-ink-2">
                                        {hostLine(row)}
                                    </span>
                                </div>
                                {row.waiting && (
                                    <div className="ms-auto flex items-center gap-2">
                                        <StatusPill tone="warn">
                                            {__('Waiting for agreement')}
                                        </StatusPill>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="neutral"
                                            loading={busy}
                                            aria-label={__('Agree to :host', {
                                                host: row.host,
                                            })}
                                            onClick={() =>
                                                ask({
                                                    url: PluginsController.agreeHost.url(
                                                        plugin.code,
                                                    ),
                                                    data: { host: row.host },
                                                })
                                            }
                                        >
                                            {__('Agree')}
                                        </Button>
                                    </div>
                                )}
                                {!row.waiting && !row.setting && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="danger-quiet"
                                        className="ms-auto"
                                        aria-label={__('Remove :host', {
                                            host: row.host,
                                        })}
                                        onClick={() => setRemoving(row.host)}
                                    >
                                        {__('Remove')}
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                </>
            )}
            {password}
            <Dialog
                open={removing !== null}
                onOpenChange={(open) => !open && setRemoving(null)}
            >
                <DialogContent size="sm" data-test="host-remove-confirm">
                    <DialogHeader>
                        <DialogTitle>
                            {__('Remove :host?', { host: removing ?? '' })}
                        </DialogTitle>
                        <DialogDescription>
                            {__(
                                ':plugin can’t reach it again until someone agrees to it. What names it keeps its address.',
                                { plugin: plugin.label },
                            )}
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="neutral"
                            onClick={() => setRemoving(null)}
                        >
                            {__('Keep it')}
                        </Button>
                        <Button
                            type="button"
                            variant="danger"
                            loading={busy}
                            data-test="host-remove-go"
                            onClick={() =>
                                ask({
                                    url: PluginsController.removeHost.url(
                                        plugin.code,
                                    ),
                                    data: { host: removing ?? '' },
                                    onDone: () => setRemoving(null),
                                })
                            }
                        >
                            {__('Remove host')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </section>
    );
}
