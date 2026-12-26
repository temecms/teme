import { ChevronDown } from 'lucide-react';
import { useId, useState } from 'react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { __ } from '@/lib/i18n';
import type { CardLayout } from '@/types/list-pages';

/**
 * A row's card on a phone, under its title (issue 1796): the state and the
 * date on one line, who on the next, then what can be done, and an arrow
 * that opens each column the person has on, plugins' among them, with its
 * name beside what it says. A column that is off is not there.
 */
export function StackedCard<Row>({
    row,
    stacked,
    state,
}: {
    row: Row;
    stacked: NonNullable<CardLayout<Row>['stacked']>;
    /** The row's state, such as its pill. */
    state: ReactNode;
}) {
    const [open, setOpen] = useState(false);
    const id = useId();
    const who = stacked.who?.(row) ?? null;

    return (
        <>
            <div
                data-card="facts"
                className="text-small text-ink-2 grid min-w-0 gap-1"
            >
                <div className="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1">
                    <span data-fact="status">{state}</span>
                    {stacked.date !== null && (
                        <span data-fact="date" className="whitespace-nowrap">
                            {stacked.date(row)}
                        </span>
                    )}
                </div>
                {who !== null && (
                    <span data-fact="author" className="text-ink-3 truncate">
                        {who}
                    </span>
                )}
            </div>
            <div
                data-card="actions"
                className="border-line -mx-4 mt-1 -mb-4 flex items-center justify-between gap-2 border-t px-4 py-1"
            >
                {stacked.actions(row)}
                {stacked.details.length > 0 && (
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        className="group/fold -me-3 shrink-0"
                        aria-expanded={open}
                        aria-controls={open ? id : undefined}
                        aria-label={__('Details of :title', {
                            title: stacked.name(row),
                        })}
                        data-test="card-details"
                        onClick={() => setOpen(!open)}
                    >
                        <ChevronDown
                            aria-hidden="true"
                            className="transition-transform duration-(--dur-1) group-aria-expanded/fold:rotate-180"
                        />
                    </Button>
                )}
            </div>
            {open && stacked.details.length > 0 && (
                <dl
                    id={id}
                    data-card="details"
                    className="border-line text-small -mx-4 mt-4 -mb-4 grid gap-3 border-t p-4"
                >
                    {stacked.details.map((detail) => (
                        <div
                            key={detail.id}
                            data-detail={detail.id}
                            className="grid grid-cols-3 items-center gap-3"
                        >
                            <dt className="text-ink-3 min-w-0">
                                {detail.label}
                            </dt>
                            <dd className="text-ink col-span-2 min-w-0">
                                {detail.value(row)}
                            </dd>
                        </div>
                    ))}
                </dl>
            )}
        </>
    );
}
