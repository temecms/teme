// What the admin shows when Teme does not answer a visit with a page: a proxy
// or a platform that is swapping the web container, a dropped connection, or
// a server error. Inertia would draw the raw reply in a white overlay that
// stays until a reload. Here the overlay is cancelled, a calm notice is drawn
// in the admin's own frame, and a request that is safe to repeat is carried
// on quietly. A save that may have reached Teme is never replayed: a GET
// checks the page instead, and the person is asked to save again.

import { router } from '@inertiajs/react';
import { useSyncExternalStore } from 'react';

/**
 * What the notice says. `updating`: Teme is not answering yet, and the visit
 * will be carried on. `resave`: the page answers and the save did not go
 * through, so save again. `nothing`: the reply says nothing was saved.
 * `unknown`: the save may or may not have gone through. `session`: the
 * session has expired.
 */
export type ConnectionState =
    | 'updating'
    | 'resave'
    | 'nothing'
    | 'unknown'
    | 'session'
    | null;

/** A visit as Inertia starts it: its options and the id it is known by. */
type StartedVisit = Record<string, unknown> & {
    id: string;
    prefetch?: boolean;
    url: URL | string;
    method: string;
    data: unknown;
};

/** The request that will be sent again, and what to say if it is given up on. */
type Plan = {
    url: string;
    method: string;
    options: Record<string, unknown>;
    /** A GET that checks the page, rather than repeating the save. */
    verify: boolean;
    /** Whether a give-up leaves the person unsure if the save landed. */
    unknownIfGivenUp: boolean;
    since?: number;
};

/** The status a dropped connection is given, since no reply came. */
const DROPPED = 0;

/** What came back from a visit that Teme did not answer with a page. */
type Reply = { status: number; html: boolean };

/** Every few seconds: quiet enough for a server that is still starting, quick enough to feel like a pause. */
const RETRY_MS = 3_000;

/** Two minutes of trying is enough for a planned update; after that the notice says what is known. */
const GIVE_UP_MS = 120_000;

/** Visit options that belong to one request, not to the next, so they are not carried on. */
const OWN_TO_ONE_REQUEST = new Set([
    'id',
    'cancelled',
    'completed',
    'interrupted',
    'url',
    'data',
    'optimistic',
    'component',
    'pageProps',
    'cached',
    'prefetch',
    'onBefore',
    'onCancelToken',
    'onCancel',
]);

const listeners = new Set<() => void>();
let state: ConnectionState = null;
/** The visit in flight that the person or a retry started; cleared when it finishes. */
let current: StartedVisit | null = null;
/** The retry that is waiting, or null. */
let retry: Plan | null = null;
let timer: ReturnType<typeof setTimeout> | undefined;
/** Set only while the retry is being sent, so its own visit is not taken for the person's. */
let sendingRetry = false;
/** The id of the last visit the retry sent. */
let retryId: string | null = null;

function setState(next: ConnectionState): void {
    state = next;
    listeners.forEach((notify) => notify());
}

/** Lets React read the notice's state; the component re-draws when it changes. */
export function subscribeConnection(listener: () => void): () => void {
    listeners.add(listener);

    return () => {
        listeners.delete(listener);
    };
}

/** The notice to draw now, or null when Teme is answering. */
export function getConnectionState(): ConnectionState {
    return state;
}

/** The person let the notice go. */
export function dismissConnectionError(): void {
    setState(null);
}

/** Stops any retry that is waiting. */
function stopRetry(): void {
    clearTimeout(timer);
    timer = undefined;
    retry = null;
}

/** The options a visit was started with, minus what belongs to that one request, so the same callbacks and headers apply. */
function carriedOptions(visit: StartedVisit): Record<string, unknown> {
    return Object.fromEntries(
        Object.entries(visit).filter(([key]) => !OWN_TO_ONE_REQUEST.has(key)),
    );
}

/** The request that repeats a visit the way it was made. */
function replayPlan(visit: StartedVisit): Plan {
    const method = visit.method.toLowerCase();

    return {
        url: String(visit.url),
        method,
        // A GET's data is already in its address.
        options: {
            ...carriedOptions(visit),
            data: method === 'get' ? {} : visit.data,
        },
        verify: false,
        unknownIfGivenUp: false,
    };
}

/** The GET that checks the page after a save may have reached Teme. It carries no save callbacks, so nothing is marked saved. */
function verifyPlan(visit: StartedVisit): Plan {
    const page = new URL(String(visit.url), window.location.href);
    page.searchParams.delete('_method');

    return {
        url: page.toString(),
        method: 'get',
        options: { data: {} },
        verify: true,
        unknownIfGivenUp: true,
    };
}

/** Sends the waiting request again, unless it is out of time. */
function attempt(): void {
    timer = undefined;

    if (retry === null) {
        return;
    }

    if (Date.now() - (retry.since ?? 0) > GIVE_UP_MS) {
        const given = retry.unknownIfGivenUp ? 'unknown' : 'nothing';
        stopRetry();
        setState(given);

        return;
    }

    if (retry.verify) {
        void checkTeme(retry);

        return;
    }

    sendingRetry = true;

    try {
        router.visit(retry.url, {
            ...retry.options,
            method: retry.method as 'get',
            preserveState: true,
            preserveScroll: true,
            headers: {
                ...(retry.options.headers as Record<string, string>),
                'X-Teme-Recovery': '1',
            },
        });
    } finally {
        sendingRetry = false;
    }
}

/**
 * Asks Teme for the page, without touching the form, to learn whether it
 * answers again. A reply that is Teme's own, whatever its status, means it
 * does: the save did not go through, so the person is asked to save again.
 */
async function checkTeme(plan: Plan): Promise<void> {
    let reply: Reply | null = null;

    try {
        const response = await fetch(plan.url, {
            headers: { Accept: 'text/html', 'X-Teme-Recovery': '1' },
            credentials: 'same-origin',
            cache: 'no-store',
        });

        reply = {
            status: response.status,
            html: (response.headers.get('content-type') ?? '').includes(
                'text/html',
            ),
        };
    } catch {
        reply = null;
    }

    // The person may have started a visit, or the notice may have been let go, while the check was on its way.
    if (retry === null || !retry.verify) {
        return;
    }

    if (reply !== null && !isProxyReply(reply)) {
        stopRetry();
        setState('resave');

        return;
    }

    schedule(plan);
}

/** A reply a proxy gives while the container is swapped: a 502, a 503, or a plain 404. */
function isProxyReply(reply: Reply): boolean {
    return (
        reply.status === 502 ||
        reply.status === 503 ||
        (reply.status === 404 && !reply.html)
    );
}

/** Waits, then sends the request again. The first failure's time is kept across retries. */
function schedule(plan: Plan): void {
    retry = { ...plan, since: retry?.since ?? Date.now() };
    setState('updating');
    clearTimeout(timer);
    timer = setTimeout(attempt, RETRY_MS);
}

/** What a reply that is not Teme's page means for the notice, for a visit that is not a retry. */
function statusState(method: string, status: number): ConnectionState {
    if (status === 419) {
        return 'session';
    }

    // A server error on a save leaves it unknown whether it was saved.
    if (method !== 'get' && status >= 500) {
        return 'unknown';
    }

    return 'nothing';
}

/**
 * A visit Teme did not answer with a page. A proxy's 502, 503 or plain 404 is
 * a platform in the middle, and the visit is carried on. Any other reply
 * from Teme, or a dropped connection on a save, is reported.
 */
function failed(visit: StartedVisit | null, reply: Reply): void {
    // A prefetch's failure is nothing the person asked for.
    if (visit === null) {
        return;
    }

    const method = visit.method.toLowerCase();
    const proxy = reply.status === DROPPED || isProxyReply(reply);

    if (!proxy) {
        stopRetry();
        setState(statusState(method, reply.status));

        return;
    }

    // A save that a proxy answered with a 502, or that dropped, may have reached Teme: check the page, do not repeat the save.
    const mayHaveReached =
        method !== 'get' && (reply.status === DROPPED || reply.status === 502);

    schedule(mayHaveReached ? verifyPlan(visit) : replayPlan(visit));
}

/**
 * Installs the listeners once; app.tsx calls it before Inertia starts. A visit
 * is recorded when it starts, not when it is queued, and a prefetch is
 * ignored. The retry stops when the person starts another visit, when Teme
 * answers, when the notice has waited two minutes, or when the page changes.
 */
export function installConnectionRecovery(): void {
    router.on('before', (event) => {
        if (sendingRetry) {
            retryId = event.detail.visit.id;
        }
    });

    router.on('start', (event) => {
        const visit = event.detail.visit as unknown as StartedVisit;

        if (visit.prefetch) {
            return;
        }

        current = visit;

        if (visit.id === retryId) {
            return;
        }

        stopRetry();
        setState(null);
    });

    router.on('finish', (event) => {
        if (
            current?.id === (event.detail.visit as unknown as StartedVisit).id
        ) {
            current = null;
        }
    });

    router.on('httpException', (event) => {
        const { response } = event.detail;

        // A reply with Inertia's header is a Teme page: Inertia draws it as usual.
        if (response.headers['x-inertia'] !== undefined) {
            return;
        }

        event.preventDefault();

        const html = String(response.headers['content-type'] ?? '').includes(
            'text/html',
        );

        failed(current, { status: response.status, html });
    });

    router.on('networkError', (event) => {
        event.preventDefault();

        failed(current, { status: DROPPED, html: false });
    });

    router.on('success', () => {
        const verified = retry?.verify === true;

        stopRetry();
        setState(verified ? 'resave' : null);
    });

    // Teme answered with validation errors, so the request is no longer waiting.
    router.on('error', () => {
        if (state === 'updating') {
            stopRetry();
            setState(null);
        }
    });

    router.on('navigate', () => {
        if (state === 'updating') {
            stopRetry();
            setState(null);
        }
    });
}

/** The notice's state for React; null when there is nothing to say. */
export function useConnectionState(): ConnectionState {
    return useSyncExternalStore(
        subscribeConnection,
        getConnectionState,
        getConnectionState,
    );
}
