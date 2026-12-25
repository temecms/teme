import { useHttp } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import LinkTargetsController from '@/actions/App/Http/Admin/Contents/LinkTargetsController';

/** An article a link or a button may lead to. */
export type LinkTarget = {
    id: string;
    title: string;
    type: string;
    status: string;
};

/**
 * The articles whose titles match the query, fetched a moment after typing
 * stops, while `enabled` is true. The link popover and the button card
 * search the same way.
 */
export function useLinkTargets(query: string, enabled: boolean): LinkTarget[] {
    return useLinkSearch(query, enabled).targets;
}

/**
 * As useLinkTargets(), and whether the answer for the words now typed is
 * still on its way, so a box never says nothing matches before it knows
 * (issue 48).
 */
export function useLinkSearch(
    query: string,
    enabled: boolean,
): { targets: LinkTarget[]; pending: boolean } {
    const [targets, setTargets] = useState<LinkTarget[]>([]);
    const [answered, setAnswered] = useState<string | null>(null);
    const { submit } = useHttp();

    useEffect(() => {
        if (!enabled) {
            return;
        }

        let current = true;
        const timer = window.setTimeout(() => {
            void submit(LinkTargetsController({ query: { q: query } })).then(
                (found) => {
                    // An answer to words typed over since is no answer.
                    if (current) {
                        setTargets(found as LinkTarget[]);
                        setAnswered(query);
                    }
                },
            );
        }, 200);

        return () => {
            current = false;
            window.clearTimeout(timer);
        };
    }, [enabled, query, submit]);

    return { targets, pending: enabled && answered !== query };
}
