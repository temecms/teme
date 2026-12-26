import { useEffect, useState } from 'react';
import ExportController from '@/actions/App/Http/Admin/Tools/ExportController';
import { send } from '@/components/editor/editor-http';
import { useAsk } from '@/components/extensions/use-ask';
import { ResponsiveDialogContent } from '@/components/patterns/responsive-dialog';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { sizeWords } from '@/lib/backup-words';
import { __ } from '@/lib/i18n';

type Part = 'everything' | 'writing';

/**
 * Tools › Export (issue 1372): what the copy holds, about how big each choice
 * is, and what is left out. Making it asks for the password; the download
 * then comes to the person's inbox.
 */
export function SiteCopyDialog({
    open,
    onOpenChange,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const [part, setPart] = useState<Part>('everything');
    const [sizes, setSizes] = useState<Record<Part, number> | null>(null);
    const { ask, busy, password } = useAsk(
        __(
            'A copy holds your drafts and people’s details, so Teme asks for your password.',
        ),
    );

    // Counted when the question opens, never on the Tools page itself.
    useEffect(() => {
        if (!open) {
            return;
        }

        let stopped = false;

        void send(ExportController.sizes())
            .then((answer) => {
                if (!stopped && answer.status === 200) {
                    setSizes(answer.body as Record<Part, number>);
                }
            })
            .catch(() => undefined);

        return () => {
            stopped = true;
        };
    }, [open]);

    const parts: { value: Part; label: string; text: string }[] = [
        {
            value: 'everything',
            label: __('Everything'),
            text: __(
                'Posts, pages, pictures, people, comments, menus and settings. Good for keeping, or for moving.',
            ),
        },
        {
            value: 'writing',
            label: __('Only the writing'),
            text: __('Posts and pages, without the pictures. Much smaller.'),
        },
    ];

    return (
        <>
            <Dialog open={open} onOpenChange={onOpenChange}>
                <ResponsiveDialogContent
                    phone="foot"
                    data-test="site-copy-dialog"
                >
                    <DialogHeader>
                        <DialogTitle>
                            {__('Take a copy of your site')}
                        </DialogTitle>
                        <DialogDescription>
                            {__(
                                'Teme makes it in the background. The download comes to your inbox, and is kept for seven days.',
                            )}
                        </DialogDescription>
                    </DialogHeader>
                    <RadioGroup
                        aria-label={__('What the copy holds')}
                        value={part}
                        onValueChange={(value) => setPart(value as Part)}
                        className="grid gap-3"
                    >
                        {parts.map((one) => (
                            <label
                                key={one.value}
                                className="border-edge has-data-[state=checked]:border-accent has-data-[state=checked]:bg-accent-soft flex cursor-pointer items-start gap-3 rounded-md border p-4"
                            >
                                <RadioGroupItem
                                    value={one.value}
                                    className="mt-1"
                                    data-test={`site-copy-${one.value}`}
                                />
                                <span className="grid min-w-0 flex-1 gap-1">
                                    <span className="flex flex-wrap justify-between gap-x-3 font-semibold">
                                        {one.label}
                                        {sizes !== null && (
                                            <span
                                                className="tabular-nums"
                                                data-test={`site-copy-size-${one.value}`}
                                            >
                                                {__('About :size', {
                                                    size: sizeWords(
                                                        sizes[one.value],
                                                    ),
                                                })}
                                            </span>
                                        )}
                                    </span>
                                    <span className="text-small text-ink-2">
                                        {one.text}
                                    </span>
                                </span>
                            </label>
                        ))}
                    </RadioGroup>
                    <p className="text-small text-ink-2">
                        {__('Passwords and secret keys are left out.')}
                    </p>
                    <DialogFooter>
                        <DialogClose asChild>
                            <Button variant="neutral">{__('Cancel')}</Button>
                        </DialogClose>
                        <Button
                            type="button"
                            loading={busy}
                            data-test="site-copy-make"
                            onClick={() =>
                                ask({
                                    url: ExportController.store.url(),
                                    data: { part },
                                    onDone: () => onOpenChange(false),
                                })
                            }
                        >
                            {__('Make the copy')}
                        </Button>
                    </DialogFooter>
                </ResponsiveDialogContent>
            </Dialog>
            {password}
        </>
    );
}
