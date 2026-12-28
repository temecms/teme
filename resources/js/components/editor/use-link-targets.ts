import { useHttp } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import LinkTargetsController from '@/actions/App/Http/Admin/Contents/LinkTargetsController';

/** An article a link or a button may lead to. */
export type LinkTarget = {
    id: string;
    title: string;
    type: string;
    status: string;
    /** Whether the query is an address of this article (issue 1862). */
    address?: true;
};

/**
 * The articles whose titles or address match the query, fetched a moment after typing
 * stops, while `enabled` is true. The link popover and the button card
 * search the same way. With `types`, only articles of those types.
 */
export function useLinkTargets(
    query: string,
    enabled: boolean,
    types: string[] = [],
): LinkTarget[] {
    return useLinkSearch(query, enabled, types).targets;
}

/**
 * As useLinkTargets(), and whether the answer for the words now typed is
 * still on its way, so a box never says nothing matches before it knows
 * (issue 48). With `each`, every type has its own share of the answer, for a
 * list grouped by type (issue 1886).
 */
export function useLinkSearch(
    query: string,
    enabled: boolean,
    types: string[] = [],
    each = false,
): { targets: LinkTarget[]; pending: boolean } {
    const [targets, setTargets] = useState<LinkTarget[]>([]);
    const [answered, setAnswered] = useState<string | null>(null);
    const { submit } = useHttp();
    // One word for the list, so a new array of the same types asks nothing again.
    const only = types.join(',');

    useEffect(() => {
        if (!enabled) {
            return;
        }

        let current = true;
        const timer = window.setTimeout(() => {
            void submit(
                LinkTargetsController({
                    query: {
                        q: query,
                        ...(only === '' ? {} : { types: only.split(',') }),
                        ...(each ? { each: 1 } : {}),
                    },
                }),
            ).then((found) => {
                // An answer to words typed over since is no answer.
                if (current) {
                    setTargets(found as LinkTarget[]);
                    setAnswered(query);
                }
            });
        }, 200);

        return () => {
            current = false;
            window.clearTimeout(timer);
        };
    }, [each, enabled, only, query, submit]);

    return { targets, pending: enabled && answered !== query };
}
