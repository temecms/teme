import { useState } from 'react';
import PluginsController from '@/actions/App/Http/Admin/PluginsController';
import { useAsk } from '@/components/extensions/use-ask';
import { Button } from '@/components/ui/button';
import { Notice } from '@/components/ui/notice';
import { __ } from '@/lib/i18n';

/**
 * Under a record's address field (issue 469): the saved address is on a host
 * nobody agreed to, so the plugin sends nothing there. Whoever manages
 * plugins agrees here, with their password; anyone else reads who can.
 */
export function HostNotice({
    plugin,
    waiting,
    manager,
}: {
    plugin: { code: string; name: string };
    waiting: string | undefined;
    manager: boolean;
}) {
    const { ask, busy, password } = useAsk(
        waiting === undefined
            ? undefined
            : __(
                  ':plugin will be able to send data to :host, over HTTPS and nowhere else.',
                  { plugin: plugin.name, host: waiting },
              ),
    );
    const [agreed, setAgreed] = useState<string | null>(null);

    if (waiting === undefined) {
        return agreed === null ? null : (
            <Notice
                tone="ok"
                role="status"
                data-test="host-agreed"
                title={__('Host agreed.')}
            >
                {__(
                    ':plugin may reach :host. Anyone who manages plugins can remove it on the Plugins page, under Details and access.',
                    { plugin: plugin.name, host: agreed },
                )}
            </Notice>
        );
    }

    if (!manager) {
        return (
            <Notice
                tone="info"
                data-test="host-waiting"
                title={__(
                    'Waiting for agreement by someone who manages plugins.',
                )}
            >
                {__(
                    'Until then Teme keeps the address, and :plugin sends nothing to :host. They have been told.',
                    { plugin: plugin.name, host: waiting },
                )}
            </Notice>
        );
    }

    return (
        <>
            <Notice
                tone="warn"
                data-test="host-waiting"
                title={__(':plugin can’t reach :host yet.', {
                    plugin: plugin.name,
                    host: waiting,
                })}
                action={
                    <Button
                        type="button"
                        size="sm"
                        variant="neutral"
                        loading={busy}
                        data-test="host-agree"
                        onClick={() =>
                            ask({
                                url: PluginsController.agreeHost.url(
                                    plugin.code,
                                ),
                                data: { host: waiting },
                                onDone: () => setAgreed(waiting),
                            })
                        }
                    >
                        {__('Agree to this host')}
                    </Button>
                }
            >
                {__(
                    'It’s a new host for this plugin, so someone who manages plugins has to agree to it first. Agreeing lets :plugin reach that host and no other.',
                    { plugin: plugin.name },
                )}
            </Notice>
            {password}
        </>
    );
}
