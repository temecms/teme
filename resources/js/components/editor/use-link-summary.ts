import { useHttp } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import LinkSummaryController from '@/actions/App/Http/Admin/Contents/LinkSummaryController';
import { __ } from '@/lib/i18n';
import { isFragment, isSitePath, linkTarget } from './link-address';

/** Where a link by ID leads now (LinkSummary): its title, its kind, and its public address. */
export type LinkSummary = { title: string; kind: string; url: string | null };

/** What the link bubble and the link form say about a link's target. */
export type LinkDescription = {
    /** The title for this site's own content, the address otherwise; null while the title is asked for. */
    heading: string | null;
    /** The word under it: "On this site", "On this page" or "Outside address". */
    place: string;
    /** Where Open goes, or null when there is nowhere to go. */
    openHref: string | null;
    /** Whether the link points at something on this site that can no longer be found. */
    gone: boolean;
};

/** The answers already had, so a bubble shown again need not ask again. */
const answers = new Map<string, LinkSummary | null>();

/**
 * Where a link by ID leads, asked once per address: undefined while the
 * answer is on its way, null when the target is gone, 'unknown' when it
 * couldn't be asked, and always null for an address that is not a link by ID.
 * A failure isn't kept, so the next time the link is opened asks again
 * (issue 1666).
 */
export function useLinkSummary(
    href: string,
): LinkSummary | 'unknown' | null | undefined {
    const { submit } = useHttp();
    // The latest submit, read inside the effect: it changes with every state change of the request.
    const ask = useRef(submit);
    ask.current = submit;
    const wanted = linkTarget(href) !== null;
    const [, setTick] = useState(0);
    // The address that couldn't be asked, while this link stays open.
    const [failed, setFailed] = useState<string | null>(null);

    useEffect(() => {
        setFailed(null);

        if (!wanted || answers.has(href)) {
            return;
        }

        let live = true;
        const pending = (): void => {
            if (live) {
                setTick((tick) => tick + 1);
            }
        };

        void (
            ask.current(LinkSummaryController({ query: { href } })) as Promise<
                LinkSummary | Record<string, never>
            >
        )
            .then((found) => {
                answers.set(
                    href,
                    'title' in found ? (found as LinkSummary) : null,
                );
            })
            .catch(() => {
                if (live) {
                    setFailed(href);
                }
            })
            .finally(pending);

        return () => {
            live = false;
        };
    }, [href, wanted]);

    if (!wanted) {
        return null;
    }

    return answers.has(href)
        ? answers.get(href)
        : failed === href
          ? 'unknown'
          : undefined;
}

/** Forgets an answer, so the next bubble asks again (the target was edited). */
export function forgetLinkSummary(href: string): void {
    answers.delete(href);
}

/** The words for a link's target: "German Shepherd Dog Breed Guide · Post" on this site, the address outside it. */
export function describeLink(
    href: string,
    summary: LinkSummary | 'unknown' | null | undefined,
): LinkDescription {
    if (linkTarget(href) !== null && summary === 'unknown') {
        return {
            heading: __('Its title couldn’t be loaded just now'),
            place: __('On this site'),
            openHref: null,
            gone: false,
        };
    }

    if (linkTarget(href) !== null && summary !== 'unknown') {
        return {
            heading:
                summary === undefined
                    ? null
                    : summary === null
                      ? __('This item can’t be found any more')
                      : `${summary.title} · ${summary.kind}`,
            place: __('On this site'),
            openHref: summary?.url ?? null,
            gone: summary === null,
        };
    }

    if (isFragment(href)) {
        return {
            heading: href,
            place: __('On this page'),
            openHref: null,
            gone: false,
        };
    }

    return {
        heading: href,
        place: isSitePath(href) ? __('On this site') : __('Outside address'),
        openHref: href,
        gone: false,
    };
}
