import { Link } from '@inertiajs/react';
import { TextButton } from '@/components/ui/text-button';

/**
 * Every term of an item by name, on a card on a phone (issue 1796): each
 * opens the list with that term's filter on. A dash for none.
 */
export function TermLinks({
    terms,
    hrefOf,
    emptyLabel,
}: {
    terms: { id: string; name: string }[];
    hrefOf: (id: string) => string;
    /** What none says to a screen reader, such as "No tags". */
    emptyLabel: string;
}) {
    if (terms.length === 0) {
        return (
            <span className="text-ink-3">
                <span aria-hidden="true">—</span>
                <span className="sr-only">{emptyLabel}</span>
            </span>
        );
    }

    return (
        <span className="flex flex-wrap items-center gap-x-1">
            {terms.map((term, at) => (
                <span
                    key={term.id}
                    className="inline-flex min-w-0 items-center"
                >
                    <TextButton
                        asChild
                        className="text-small min-h-6 min-w-0 pointer-coarse:min-h-(--ctl-h-sm) pointer-coarse:min-w-(--ctl-h-sm)"
                    >
                        <Link href={hrefOf(term.id)}>{term.name}</Link>
                    </TextButton>
                    {at < terms.length - 1 && ','}
                </span>
            ))}
        </span>
    );
}
