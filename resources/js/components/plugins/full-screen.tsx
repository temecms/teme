import { useState } from 'react';
import type { ReactNode } from 'react';
import { PartBoundary } from '@/components/plugins/plugin-spot';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { ErrorState } from '@/components/ui/error-state';
import { PluginMark } from '@/components/ui/plugin-mark';
import { ScrollArea } from '@/components/ui/scroll-area';
import { __ } from '@/lib/i18n';

/**
 * A full screen a plugin's part opens (issue 1362): Teme draws the bar with
 * the title, the plugin's mark, one main action and Close; the plugin draws
 * the rest. Closing with work not applied asks first. Drawing that fails
 * leaves one line, with the bar and the article as they were.
 */
export function FullScreen({
    open,
    onClose,
    title,
    plugin,
    action,
    onAction,
    actionDisabled = false,
    unapplied = false,
    children,
}: {
    open: boolean;
    onClose: () => void;
    title: string;
    /** The plugin's name, shown beside the title. */
    plugin: string;
    /** The main action's words; none draws no button. */
    action?: string;
    onAction?: () => void;
    actionDisabled?: boolean;
    /** Whether closing now loses work. */
    unapplied?: boolean;
    children: ReactNode;
}) {
    const [asking, setAsking] = useState(false);

    return (
        <>
            <Dialog
                open={open}
                onOpenChange={(next) => {
                    if (next) {
                        return;
                    }

                    if (unapplied) {
                        setAsking(true);
                    } else {
                        onClose();
                    }
                }}
            >
                <DialogContent
                    size="full"
                    aria-describedby={undefined}
                    data-test="plugin-full-screen"
                >
                    <div className="border-line bg-surface flex flex-wrap items-center gap-3 border-b py-3 ps-6 pe-12">
                        <DialogTitle className="min-w-0 truncate">
                            {title}
                        </DialogTitle>
                        <PluginMark name={plugin} />
                        {action !== undefined && (
                            <Button
                                type="button"
                                className="ms-auto"
                                data-test="plugin-full-screen-action"
                                disabled={actionDisabled}
                                onClick={onAction}
                            >
                                {action}
                            </Button>
                        )}
                    </div>
                    <ScrollArea className="min-h-0 flex-1 p-6">
                        <PartBoundary
                            failed={
                                <ErrorState
                                    message={__(
                                        ':plugin couldn’t show this screen. Your article is unchanged.',
                                        { plugin },
                                    )}
                                    retryLabel={__('Back to the article')}
                                    onRetry={onClose}
                                />
                            }
                        >
                            {children}
                        </PartBoundary>
                    </ScrollArea>
                </DialogContent>
            </Dialog>
            <Dialog open={asking} onOpenChange={setAsking}>
                <DialogContent size="sm" data-test="plugin-full-screen-leave">
                    <DialogHeader>
                        <DialogTitle>
                            {__('Close without applying?')}
                        </DialogTitle>
                        <DialogDescription>
                            {__('What you did here isn’t in the article yet.')}
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="neutral"
                            onClick={() => setAsking(false)}
                        >
                            {__('Keep working')}
                        </Button>
                        <Button
                            type="button"
                            variant="danger"
                            onClick={() => {
                                setAsking(false);
                                onClose();
                            }}
                        >
                            {__('Close and discard')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
