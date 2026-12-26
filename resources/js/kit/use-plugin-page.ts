import { router, usePage } from '@inertiajs/react';
import { useContext } from 'react';
import { __ } from '@/lib/i18n';
import { PluginPageContext } from './plugin-page-context';

/** The answer a plugin's action gives, as the server sends it. */
export type PluginPageAnswer = {
    accepted: boolean;
    reason: string;
    data: Record<string, unknown>;
};

/** What a plugin's own page reads and does: its props, an action, and a reload of the props. */
export type PluginPage<T> = {
    props: T;
    act: (
        action: string,
        input?: Record<string, unknown>,
    ) => Promise<PluginPageAnswer>;
    reload: () => void;
};

/** The request's XSRF token, which Laravel reads from its header. */
export function xsrfToken(): string {
    const cookie = document.cookie
        .split('; ')
        .find((part) => part.startsWith('XSRF-TOKEN='));

    return cookie === undefined
        ? ''
        : decodeURIComponent(cookie.slice('XSRF-TOKEN='.length));
}

/** Runs one of a page's actions; one that can't run answers with a sentence, never throws. */
export async function runPageAction(
    url: string,
    input: Record<string, unknown>,
): Promise<PluginPageAnswer> {
    const refused: PluginPageAnswer = {
        accepted: false,
        reason: __('This action couldn’t run. Try again.'),
        data: {},
    };

    try {
        const response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-XSRF-TOKEN': xsrfToken(),
            },
            body: JSON.stringify({ input }),
        });

        if (!response.ok) {
            return refused;
        }

        return (await response.json()) as PluginPageAnswer;
    } catch {
        return refused;
    }
}

/** The same, on a page of the plugin's own: its data are the page's props. */
function useOwnPage<T>(): PluginPage<T> {
    const { props } = usePage<{ data: T; ownPage: { actUrl: string } }>();

    return {
        props: props.data,
        act: (action, input = {}) =>
            runPageAction(
                props.ownPage.actUrl + encodeURIComponent(action),
                input,
            ),
        reload: () => router.reload({ only: ['data'] }),
    };
}

/**
 * The data a plugin's own page was given, an action it can run from the page, and a
 * reload of that data (issue 821); in a spot of the editor, those of the part drawn
 * there (issue 1362). An action that can't run answers with a sentence, never throws,
 * so the page can show it.
 */
export function usePluginPage<T = Record<string, unknown>>(): PluginPage<T> {
    const spot = useContext(PluginPageContext);

    // A part never moves between a spot and a page, so the same hooks run each time.
    // eslint-disable-next-line react-hooks/rules-of-hooks
    return spot === null ? useOwnPage<T>() : (spot as PluginPage<T>);
}
