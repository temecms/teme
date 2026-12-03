import { useHttp } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import PluginsController from '@/actions/App/Http/Admin/PluginsController';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { ScrollArea } from '@/components/ui/scroll-area';
import { __, __n } from '@/lib/i18n';
import type { PluginRowPage } from '@/types';

/**
 * Confirms removing a plugin’s recorded tables (I-3442): lists each table
 * with its approximate rows, offers to delete its own values on items too,
 * unticked so they are kept, then the danger button. The items holding
 * values are counted only once the dialog opens, and only for a plugin that
 * may keep some. The password is asked on Teme’s password screen, as Enable is.
 */
export function RemoveDataDialog({
    plugin,
    onClose,
    onConfirm,
}: {
    plugin: PluginRowPage | null;
    onClose: () => void;
    onConfirm: (plugin: PluginRowPage, deleteValues: boolean) => void;
}) {
    const [deleteValues, setDeleteValues] = useState(false);
    const [items, setItems] = useState<{ code: string; count: number } | null>(
        null,
    );
    const { submit } = useHttp();
    const code = plugin?.savedData.mayHoldValues ? plugin.code : null;

    useEffect(() => {
        if (code === null) {
            return;
        }

        let current = true;
        void submit(PluginsController.savedValues(code))
            .then((answer) => {
                if (current) {
                    setItems({
                        code,
                        count: (answer as { items: number }).items,
                    });
                }
            })
            .catch(() => undefined);

        return () => {
            current = false;
        };
    }, [code, submit]);

    const itemCount =
        plugin !== null && items?.code === plugin.code ? items.count : 0;
    // Nothing else to remove: Confirm waits for the box, so it never deletes nothing.
    const onlyValues =
        plugin !== null &&
        plugin.tables.length === 0 &&
        !plugin.savedData.saved;

    return (
        <Dialog
            open={plugin !== null}
            onOpenChange={(next) => {
                if (!next) {
                    setDeleteValues(false);
                    setItems(null);
                    onClose();
                }
            }}
        >
            {plugin !== null && (
                <DialogContent
                    data-test="remove-data-dialog"
                    onCloseAutoFocus={(event) => event.preventDefault()}
                >
                    <DialogHeader>
                        <DialogTitle>
                            {__('Remove :name’s data?', {
                                name: plugin.label,
                            })}
                        </DialogTitle>
                        <DialogDescription>
                            {__(
                                'These tables, any saved settings and stored secrets, and everything in them are deleted. This can’t be undone.',
                            )}
                        </DialogDescription>
                    </DialogHeader>
                    <ScrollArea
                        label={__('Tables to remove')}
                        className="max-h-60"
                    >
                        <ul
                            data-test="remove-data-tables"
                            className="text-small list-disc space-y-1 py-1 pr-3 pl-8"
                        >
                            {plugin.tables.map((table) => (
                                <li key={table.name}>
                                    {table.rows < 0
                                        ? table.name
                                        : __(':table (about :count rows)', {
                                              table: table.name,
                                              count: table.rows,
                                          })}
                                </li>
                            ))}
                            {plugin.savedData.saved && (
                                <li data-test="remove-data-settings">
                                    {plugin.savedData.secrets > 0
                                        ? __(
                                              'Its saved settings and :count stored secrets',
                                              {
                                                  count: plugin.savedData
                                                      .secrets,
                                              },
                                          )
                                        : __('Its saved settings')}
                                </li>
                            )}
                        </ul>
                    </ScrollArea>
                    {itemCount > 0 && (
                        <div className="flex items-start gap-2">
                            <Checkbox
                                id="remove-data-values"
                                data-test="remove-data-values"
                                checked={deleteValues}
                                onCheckedChange={(next) =>
                                    setDeleteValues(next === true)
                                }
                            />
                            <div className="grid gap-1">
                                <Label htmlFor="remove-data-values">
                                    {__(
                                        'Also delete this plugin’s saved values',
                                    )}
                                </Label>
                                <p className="text-ink-2 text-caption">
                                    {__n(
                                        'They are on :count item, in every version. Left unticked, they are kept.|They are on :count items, in every version. Left unticked, they are kept.',
                                        itemCount,
                                    )}
                                </p>
                            </div>
                        </div>
                    )}
                    <DialogFooter>
                        <DialogClose asChild>
                            <Button type="button" variant="outline">
                                {__('Cancel')}
                            </Button>
                        </DialogClose>
                        <Button
                            type="button"
                            variant="destructive"
                            data-test="remove-data-confirm"
                            disabled={onlyValues && !deleteValues}
                            onClick={() => {
                                onConfirm(plugin, deleteValues);
                                setDeleteValues(false);
                                setItems(null);
                            }}
                        >
                            {__('Remove data')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            )}
        </Dialog>
    );
}
