import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useLeaveGuard } from '@/hooks/use-leave-guard';
import { __ } from '@/lib/i18n';

/**
 * The question asked before a page is left with changes unsaved
 * (docs/architecture/design-system.md, section 4.12): the save bar's, and
 * that of a page whose Save sits elsewhere, such as Edit image.
 */
export function LeaveGuard({
    dirty,
    what,
}: {
    dirty: boolean;
    /** What is unsaved: "Your changes to {what}…". */
    what: string;
}) {
    const guard = useLeaveGuard(dirty);

    return (
        <Dialog
            open={guard.asking}
            onOpenChange={(open) => {
                if (!open) {
                    guard.stay();
                }
            }}
        >
            <DialogContent size="sm" data-test="leave-guard">
                <DialogHeader>
                    <DialogTitle>{__('Leave without saving?')}</DialogTitle>
                    <DialogDescription>
                        {__(
                            'Your changes to :what are not saved, and leaving discards them.',
                            { what },
                        )}
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="neutral"
                        data-test="leave-guard-stay"
                        onClick={guard.stay}
                    >
                        {__('Keep editing')}
                    </Button>
                    <Button
                        type="button"
                        variant="danger"
                        data-test="leave-guard-leave"
                        onClick={guard.leave}
                    >
                        {__('Discard and leave')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
