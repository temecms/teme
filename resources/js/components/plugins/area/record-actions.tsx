import { router } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import { useState } from 'react';
import PluginAreaController from '@/actions/App/Http/Admin/PluginAreaController';
import { ConfirmAction } from '@/components/confirm-action';
import { PANEL_ICONS } from '@/components/editor/plugin-panels/plugin-panel';
import {
    ResponsiveMenu,
    ResponsiveMenuContent,
    ResponsiveMenuItem,
    ResponsiveMenuTrigger,
} from '@/components/patterns/responsive-menu';
import { Button } from '@/components/ui/button';
import type { AreaRecordAction } from '@/types/plugin-area';

/**
 * The plugin's own buttons on a record's page: each queues the job a row's
 * action of the same name queues, asks first where that one does, and opens
 * a menu where the record gives it choices.
 */
export function RecordActions({
    code,
    record,
    id,
    title,
    actions,
}: {
    code: string;
    record: string;
    id: string;
    title: string;
    actions: AreaRecordAction[];
}) {
    const [running, setRunning] = useState<string | null>(null);
    const [asking, setAsking] = useState<{
        action: AreaRecordAction;
        choice?: string;
    } | null>(null);

    const run = (action: AreaRecordAction, choice?: string) =>
        router.post(
            PluginAreaController.action.url({ code, action: action.id }),
            { record: id, kind: record, choice },
            {
                preserveScroll: true,
                // What was typed on the form stays typed.
                preserveState: true,
                onStart: () => setRunning(action.id),
                onFinish: () => setRunning(null),
            },
        );

    const press = (action: AreaRecordAction, choice?: string) =>
        action.confirm === null
            ? run(action, choice)
            : setAsking({ action, choice });

    return (
        <>
            {actions.map((action) => {
                const Icon =
                    action.icon === null ? undefined : PANEL_ICONS[action.icon];
                const button = (
                    <Button
                        key={action.id}
                        type="button"
                        variant="neutral"
                        loading={running === action.id}
                        data-test={`record-action-${action.id}`}
                        onClick={
                            action.choices === null
                                ? () => press(action)
                                : undefined
                        }
                    >
                        {Icon !== undefined && <Icon aria-hidden="true" />}
                        {action.label}
                        {action.choices !== null && (
                            <ChevronDown aria-hidden="true" />
                        )}
                    </Button>
                );

                if (action.choices === null) {
                    return button;
                }

                return (
                    <ResponsiveMenu key={action.id} modal={false}>
                        <ResponsiveMenuTrigger asChild>
                            {button}
                        </ResponsiveMenuTrigger>
                        <ResponsiveMenuContent
                            title={action.label.replace(/…$/, '')}
                            align="end"
                        >
                            {action.choices.map((choice) => (
                                <ResponsiveMenuItem
                                    key={choice.value}
                                    onSelect={() => press(action, choice.value)}
                                >
                                    {choice.label}
                                </ResponsiveMenuItem>
                            ))}
                        </ResponsiveMenuContent>
                    </ResponsiveMenu>
                );
            })}
            {asking?.action.confirm != null && (
                <ConfirmAction
                    open
                    onOpenChange={(open) => !open && setAsking(null)}
                    title={asking.action.confirm.title.replaceAll(
                        '{name}',
                        title,
                    )}
                    description={asking.action.confirm.text}
                    confirmLabel={asking.action.confirm.button}
                    cancelLabel={asking.action.confirm.cancel}
                    onConfirm={() => run(asking.action, asking.choice)}
                />
            )}
        </>
    );
}
