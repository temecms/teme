import type { CardMedia } from '@/types/editor';

/**
 * The credit readers see under an image: its own for this use, else the
 * library's; '' for none, or when this use shows none (issue 2013). Keep in
 * step with ImageCard::credit().
 */
export function imageCredit(
    attrs: { credit?: unknown; hideCredit?: unknown },
    item: Pick<CardMedia, 'credit'> | undefined,
): string {
    if (attrs.hideCredit === true) {
        return '';
    }

    const own = typeof attrs.credit === 'string' ? attrs.credit.trim() : '';

    return own || (item?.credit ?? '').trim();
}
