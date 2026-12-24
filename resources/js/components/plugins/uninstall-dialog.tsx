import { Link } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import PluginsController from '@/actions/App/Http/Admin/PluginsController';
import { post, send } from '@/components/editor/editor-http';
import { FreshPasswordInline } from '@/components/patterns/fresh-password';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { ScrollArea } from '@/components/ui/scroll-area';
import { __ } from '@/lib/i18n';
import type { PluginRowPage } from '@/types';

type Line = { label: string; count: number; names: string[] };

/** What the server says an uninstall would do (UninstallPreview). */
type Preview = {
    plugin: { name: string; code: string; label: string };
    enabled: boolean;
    canUninstall: boolean;
    groups: { key: string; title: string; lines: Line[] }[];
    stays: string[];
    blockers: { text: string; href: string }[];
};

/**
 * The one Uninstall (issue 1373): the plugin goes, and its data and settings
 * too when that is ticked. A plugin of the site's own build keeps its files,
 * which only whoever runs the server takes out, so there its data is what
 * goes. While anything still uses the plugin it says so, names each with a
 * link and offers only Close. The password is asked for in place. Nothing
 * is read until the dialog opens.
 */
export function UninstallDialog({
    plugin,
    onClose,
    onUninstalled,
}: {
    plugin: PluginRowPage | null;
    onClose: () => void;
    /** Done: `files` when the installer has still to take its files out. */
    onUninstalled: (plugin: PluginRowPage, files: boolean) => void;
}) {
    const [preview, setPreview] = useState<Preview | null>(null);
    const [askPassword, setAskPassword] = useState(false);
    const [deleteData, setDeleteData] = useState(false);
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const code = plugin?.code ?? null;

    useEffect(() => {
        if (code === null) {
            return;
        }

        let current = true;
        setPreview(null);
        setDeleteData(false);
        setError('');
        setAskPassword(false);

        void send({
            url: PluginsController.uninstallPreview.url({ code }),
            method: 'get',
        })
            .then((answer) => {
                if (current && answer.status === 200) {
                    setPreview(answer.body as unknown as Preview);
                } else if (current && answer.status === 404) {
                    // Never turned on, so it brought nothing that could go or stay.
                    setPreview({
                        plugin: { name: '', code, label: '' },
                        enabled: false,
                        canUninstall: true,
                        groups: [],
                        stays: [],
                        blockers: [],
                    });
                } else if (current) {
                    setError(__('This could not be read. Try again.'));
                }
            })
            .catch(() => {
                if (current) {
                    setError(__('This could not be read. Try again.'));
                }
            });

        return () => {
            current = false;
        };
    }, [code]);

    const uninstall = async () => {
        if (plugin === null) {
            return;
        }

        setBusy(true);
        setError('');

        try {
            const answer = await post(
                PluginsController.takeOut.url({ code: plugin.code }),
                { delete_data: deleteData || !installed },
            );

            if (answer.status === 423) {
                setAskPassword(true);
            } else if (answer.status >= 200 && answer.status < 300) {
                onUninstalled(plugin, answer.body.files === true);
                onClose();
            } else {
                setError(
                    (answer.body.message as string | undefined) ??
                        __('It could not be uninstalled.'),
                );
            }
        } finally {
            setBusy(false);
        }
    };

    const installed = plugin?.origin === 'extensions';
    const blocked = preview !== null && preview.blockers.length > 0;

    return (
        <Dialog
            open={plugin !== null}
            onOpenChange={(next) => {
                if (!next) {
                    setPreview(null);
                    onClose();
                }
            }}
        >
            {plugin !== null && (
                <DialogContent
                    data-test="uninstall-dialog"
                    onCloseAutoFocus={(event) => event.preventDefault()}
                >
                    <DialogHeader>
                        <DialogTitle>
                            {blocked
                                ? __('Can’t uninstall :name yet', {
                                      name: plugin.label,
                                  })
                                : __('Uninstall :name?', {
                                      name: plugin.label,
                                  })}
                        </DialogTitle>
                        <DialogDescription>
                            {blocked
                                ? __(
                                      'Something still uses it. Deal with each of these first.',
                                  )
                                : installed
                                  ? __(
                                        'It leaves your site, and everything it adds to the admin goes with it. Articles that use it keep their text.',
                                    )
                                  : __(
                                        'It is part of your site’s build, so its files stay until whoever runs the server takes them out. Uninstalling turns it off and deletes its data and settings.',
                                    )}
                        </DialogDescription>
                    </DialogHeader>

                    {error !== '' && (
                        <p
                            role="alert"
                            data-test="uninstall-error"
                            className="text-danger-ink text-body"
                        >
                            {error}
                        </p>
                    )}

                    {blocked && (
                        <ul
                            data-test="uninstall-blockers"
                            className="text-body grid gap-2"
                        >
                            {preview.blockers.map((blocker) => (
                                <li key={blocker.text}>
                                    <Link
                                        href={blocker.href}
                                        className="text-accent-ink hover:underline"
                                    >
                                        {blocker.text}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}

                    {preview !== null && !blocked && installed && (
                        <div className="grid gap-1">
                            <label className="flex items-start gap-2">
                                <Checkbox
                                    checked={deleteData}
                                    data-test="uninstall-data"
                                    onCheckedChange={(checked) =>
                                        setDeleteData(checked === true)
                                    }
                                />
                                <span>
                                    {__('Also delete its data and settings')}
                                </span>
                            </label>
                            <p className="text-small text-ink-2 ps-6">
                                {deleteData
                                    ? __('This can’t be undone.')
                                    : __(
                                          'Left unticked, its data is kept, and comes back if you install it again.',
                                      )}
                            </p>
                        </div>
                    )}

                    {preview !== null &&
                        !blocked &&
                        (deleteData || !installed) && (
                            <Collapsible defaultOpen={!installed}>
                                <CollapsibleTrigger asChild>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        data-test="uninstall-what"
                                    >
                                        {__('What goes, and what stays')}
                                    </Button>
                                </CollapsibleTrigger>
                                <CollapsibleContent>
                                    <ScrollArea
                                        label={__('What an uninstall removes')}
                                        className="max-h-80"
                                    >
                                        <div
                                            data-test="uninstall-groups"
                                            className="grid gap-4 py-1 pr-3"
                                        >
                                            {preview.groups.map((group) => (
                                                <section
                                                    key={group.key}
                                                    data-test={`uninstall-group-${group.key}`}
                                                    className="grid gap-1"
                                                >
                                                    <h3 className="text-body font-semibold">
                                                        {group.title}
                                                    </h3>
                                                    <ul className="text-small grid gap-1">
                                                        {group.lines.map(
                                                            (line) => (
                                                                <li
                                                                    key={
                                                                        line.label
                                                                    }
                                                                    className={
                                                                        line.count ===
                                                                        0
                                                                            ? 'text-ink-3'
                                                                            : 'text-ink-2'
                                                                    }
                                                                >
                                                                    {line.label}
                                                                    :{' '}
                                                                    {line.count ===
                                                                    0
                                                                        ? __(
                                                                              'None',
                                                                          )
                                                                        : line
                                                                                .names
                                                                                .length >
                                                                            0
                                                                          ? line.names.join(
                                                                                ', ',
                                                                            )
                                                                          : line.count}
                                                                </li>
                                                            ),
                                                        )}
                                                    </ul>
                                                </section>
                                            ))}
                                            <section
                                                data-test="uninstall-stays"
                                                className="grid gap-1"
                                            >
                                                <h3 className="text-body font-semibold">
                                                    {__('What stays and why')}
                                                </h3>
                                                <ul className="text-small text-ink-2 grid list-disc gap-1 pl-5">
                                                    {preview.stays.map(
                                                        (line) => (
                                                            <li key={line}>
                                                                {line}
                                                            </li>
                                                        ),
                                                    )}
                                                </ul>
                                            </section>
                                        </div>
                                    </ScrollArea>
                                </CollapsibleContent>
                            </Collapsible>
                        )}

                    <FreshPasswordInline
                        open={askPassword}
                        onOpenChange={setAskPassword}
                        title={__('Confirm your password')}
                        text={__(
                            'Type your password to uninstall. What you see here stays.',
                        )}
                        confirmLabel={__('Confirm')}
                        onConfirmed={() => void uninstall()}
                    />

                    <DialogFooter>
                        <DialogClose asChild>
                            <Button
                                type="button"
                                variant="outline"
                                data-test="uninstall-close"
                            >
                                {blocked ? __('Close') : __('Cancel')}
                            </Button>
                        </DialogClose>
                        {preview !== null && !blocked && (
                            <Button
                                type="button"
                                variant="destructive"
                                data-test="uninstall-confirm"
                                loading={busy}
                                disabled={askPassword}
                                onClick={() => void uninstall()}
                            >
                                {__('Uninstall')}
                            </Button>
                        )}
                    </DialogFooter>
                </DialogContent>
            )}
        </Dialog>
    );
}
