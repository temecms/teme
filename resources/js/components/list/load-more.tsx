import { Button } from '@/components/ui/button';
import { __ } from '@/lib/i18n';

/**
 * Under a grid that grows in place, such as the media library's tiles
 * (issue 1350): how many are shown of how many there are, and the button
 * that loads the next ones. It never loads by itself, so the end of the page
 * can be reached. Nothing is drawn once everything there is shows.
 */
export function LoadMore({
    shown,
    total,
    onMore,
    busy = false,
    'data-test': test,
}: {
    shown: number;
    /** How many there are; null past the cap the count stops at. */
    total: number | null;
    /** Loads the next ones; null when there are none. */
    onMore: (() => void) | null;
    busy?: boolean;
    'data-test'?: string;
}) {
    if (onMore === null) {
        return null;
    }

    return (
        <div className="flex flex-wrap items-center justify-center gap-x-4 gap-y-2">
            <Button
                type="button"
                variant="neutral"
                data-test={test}
                disabled={busy}
                onClick={onMore}
            >
                {busy ? __('Loading…') : __('Load more')}
            </Button>
            <p
                role="status"
                className="text-small text-ink-3 tabular-nums"
                data-test={test && `${test}-count`}
            >
                {total === null
                    ? __(':shown of 100,000+', {
                          shown: shown.toLocaleString(),
                      })
                    : __(':shown of :total', {
                          shown: shown.toLocaleString(),
                          total: Math.max(total, shown).toLocaleString(),
                      })}
            </p>
        </div>
    );
}
