import { Button } from '@/components/ui/button';
import { __ } from '@/lib/i18n';

/** What stands in for a file's details, or its uses, when they couldn't be loaded (issues 1648 and 1687). */
export function DetailsFailed({
    children,
    onRetry,
}: {
    children: string;
    onRetry: () => void;
}) {
    return (
        <div role="alert" className="text-small grid justify-items-start gap-2">
            <p className="text-ink-2">{children}</p>
            <Button type="button" variant="neutral" size="sm" onClick={onRetry}>
                {__('Try again')}
            </Button>
        </div>
    );
}
