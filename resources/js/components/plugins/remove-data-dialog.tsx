import { useState } from 'react';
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
import { __ } from '@/lib/i18n';
import type { PluginRowPage } from '@/types';

/**
 * Confirms removing a plugin’s recorded tables (I-3442): lists each table
 * with its approximate rows, offers to delete its own values on items too,
 * unticked so they are kept, then the danger button. The password is asked
 * on Teme’s password screen, as Enable is.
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

    return (
        <Dialog
            open={plugin !== null}
            onOpenChange={(next) => {
                if (!next) {
                    setDeleteValues(false);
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
                    {plugin.savedData.items > 0 && (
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
                                    {__(
                                        'They are on :count items, in every version. Left unticked, they are kept.',
                                        { count: plugin.savedData.items },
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
                            onClick={() => {
                                onConfirm(plugin, deleteValues);
                                setDeleteValues(false);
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
