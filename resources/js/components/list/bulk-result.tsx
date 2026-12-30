import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Notice } from '@/components/ui/notice';
import { TextButton } from '@/components/ui/text-button';
import { __, __n } from '@/lib/i18n';
import { shownTitle } from '@/lib/titles';

type Skipped = { id: string; title: string; reason: string };

/** Each reason once, with the items it stopped. */
function byReason(skipped: Skipped[]): { reason: string; items: Skipped[] }[] {
    const reasons = new Map<string, Skipped[]>();

    for (const skip of skipped) {
        reasons.set(skip.reason, [...(reasons.get(skip.reason) ?? []), skip]);
    }

    return [...reasons].map(([reason, items]) => ({ reason, items }));
}

/** A line for one reason, its titles folded behind it. */
function Reason({ reason, items }: { reason: string; items: Skipped[] }) {
    const [open, setOpen] = useState(false);

    return (
        <li>
            <p>
                {__(':count skipped: :reason', {
                    count: items.length.toLocaleString(),
                    reason,
                })}{' '}
                <TextButton aria-expanded={open} onClick={() => setOpen(!open)}>
                    {open ? __('Hide them') : __('Show them')}
                </TextButton>
            </p>
            {open && (
                <ul className="list-disc ps-5">
                    {items.map((item) => (
                        <li key={item.id}>{shownTitle(item.title)}</li>
                    ))}
                </ul>
            )}
        </li>
    );
}

/**
 * How a change to many items went (issue 2045): what was done in one line, a
 * line for each reason something was skipped, with the titles on asking, the
 * undo while there is one, and a way to close it.
 */
export function BulkResult({
    title,
    skipped = [],
    left,
    failed = [],
    busy = false,
    onUndo,
    onClose,
    testId = 'bulk-result',
}: {
    title: string;
    skipped?: Skipped[];
    /** What a run in the background skipped, which keeps only counts. */
    left?: string;
    /** Items never sent, because a request before them failed. */
    failed?: { id: string; title: string }[];
    busy?: boolean;
    onUndo?: () => void;
    onClose: () => void;
    testId?: string;
}) {
    return (
        <Notice
            tone={failed.length > 0 ? 'warn' : 'info'}
            role="status"
            title={title}
            data-test={testId}
            onDismiss={onClose}
            action={
                onUndo === undefined ? undefined : (
                    <Button
                        type="button"
                        variant="neutral"
                        size="sm"
                        disabled={busy}
                        data-test="bulk-undo"
                        onClick={onUndo}
                    >
                        {__('Undo')}
                    </Button>
                )
            }
        >
            {skipped.length > 0 && (
                <ul>
                    {byReason(skipped).map((group) => (
                        <Reason key={group.reason} {...group} />
                    ))}
                </ul>
            )}
            {left !== undefined && <p>{left}</p>}
            {failed.length > 0 && (
                <p>
                    {__n(
                        'Something went wrong, so :count wasn’t changed: :titles. Select it and try again.|Something went wrong, so :count weren’t changed: :titles. Select them and try again.',
                        failed.length,
                        {
                            titles: failed
                                .map((item) => shownTitle(item.title))
                                .join(', '),
                        },
                    )}
                </p>
            )}
        </Notice>
    );
}
