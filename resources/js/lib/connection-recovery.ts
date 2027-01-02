// What the admin shows when Teme does not answer a visit with a page: a proxy
// or a platform that is swapping the web container, a dropped connection, or
// a server error. Inertia would draw the raw reply in a white overlay that
// stays until a reload. Here the overlay is cancelled, a calm notice is drawn
// in the admin's own frame, and a request that is safe to repeat is carried
// on quietly. A save that may have reached Teme is never replayed: the page
// is checked instead, and the person is asked to save again.
//
// Only the person's own visits are tracked. Polls, reloads, deferred props
// and prefetches are background requests: they neither start nor stop a retry,
// and their outcomes are dropped. Each outcome is applied when its visit
// finishes, so an outcome is only ever read against the visit it came from.

import { http, router } from '@inertiajs/react';
import type { Method, PendingVisit, VisitOptions } from '@inertiajs/core';
import { useSyncExternalStore } from 'react';

/**
 * What the notice says. `updating`: Teme is not answering yet, and the visit
 * will be carried on. `resave`: Teme answers and the save did not go through,
 * so save again. `nothing`: the reply says nothing was saved. `unknown`: the
 * save may or may not have gone through. `session`: the session has expired.
 * `wait`: too many requests in a minute, so nothing was done (issue 2121).
 */
export type ConnectionState =
    | 'updating'
    | 'resave'
    | 'nothing'
    | 'unknown'
    | 'session'
    | 'wait'
    | null;

/** The request that will be sent again, and what to say if it is given up on. */
type Plan = {
    url: string;
    method: Method;
    options: VisitOptions;
    /** A GET that checks the page, rather than repeating the save. */
    verify: boolean;
    /** Whether a give-up leaves the person unsure if the save landed. */
    unknownIfGivenUp: boolean;
    since?: number;
};

/** What came back from a visit that Teme did not answer with a page. */
type Reply = { status: number; html: boolean };

/** What one request reported on its way to finishing, applied when it finishes. */
type Outcome = {
    reply?: Reply;
    success?: boolean;
    invalid?: boolean;
    navigated?: boolean;
};

/** The status a dropped connection is given, since no reply came. */
const DROPPED = 0;

/** Every few seconds: quiet enough for a server that is still starting, quick enough to feel like a pause. */
const RETRY_MS = 3_000;

/** Two minutes of trying is enough for a planned update; after that the notice says what is known. */
const GIVE_UP_MS = 120_000;

/** One check of Teme's answer may not hold the connection open longer than this. */
const CHECK_MS = 10_000;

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
/** The person's visit in flight, or the retry's; cleared when it finishes. */
let current: PendingVisit | null = null;
/** What the save's visit has reported so far. A visit's report is read only at its own finish. */
let outcome: Outcome & { visitId: string | null } = { visitId: null };
/** The URL of each failed reply, keyed by the reply's headers object, which Inertia passes on to httpException unchanged. */
const failedUrls = new WeakMap<object, string>();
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

/** A poll, a reload, a deferred prop or a prefetch: a request the person did not start. */
function isBackground(visit: PendingVisit): boolean {
    return (
        visit.prefetch ||
        ('async' in visit && visit.async === true) ||
        ('poll' in visit && visit.poll === true) ||
        ('deferredProps' in visit && visit.deferredProps === true)
    );
}

/** Whether a request URL is the save's, ignoring any hash. */
function isSaveUrl(url: string, save: PendingVisit): boolean {
    const asked = new URL(url, window.location.href);
    const saved = new URL(String(save.url), window.location.href);

    asked.hash = '';
    saved.hash = '';

    return asked.href === saved.href;
}

/** The options a visit was started with, minus what belongs to that one request, so the same callbacks and headers apply. */
function carriedOptions(visit: PendingVisit): VisitOptions {
    const kept: Record<string, unknown> = {};

    for (const [key, value] of Object.entries(visit)) {
        if (!OWN_TO_ONE_REQUEST.has(key)) {
            kept[key] = value;
        }
    }

    // Inertia's visit options are a superset of what the list above removes; the list is the part that differs.
    return kept as VisitOptions;
}

/** The request that repeats a visit the way it was made. */
function replayPlan(visit: PendingVisit): Plan {
    return {
        url: String(visit.url),
        method: visit.method,
        // A GET's data is already in its address.
        options: {
            ...carriedOptions(visit),
            data: visit.method === 'get' ? {} : visit.data,
        },
        verify: false,
        unknownIfGivenUp: false,
    };
}

/** The GET that checks the page after a save may have reached Teme. It carries no save callbacks, so nothing is marked saved. */
function verifyPlan(visit: PendingVisit): Plan {
    const page = new URL(String(visit.url), window.location.href);
    page.searchParams.delete('_method');

    return {
        url: page.toString(),
        method: 'get',
        options: {},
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
            method: retry.method,
            preserveState: true,
            preserveScroll: true,
            headers: {
                ...retry.options.headers,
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
 * A check that holds the connection open times out and is tried again.
 */
async function checkTeme(plan: Plan): Promise<void> {
    let reply: Reply | null = null;

    try {
        const response = await fetch(plan.url, {
            headers: { Accept: 'text/html', 'X-Teme-Recovery': '1' },
            credentials: 'same-origin',
            cache: 'no-store',
            signal: AbortSignal.timeout(CHECK_MS),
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
function statusState(method: Method, status: number): ConnectionState {
    if (status === 419) {
        return 'session';
    }

    if (status === 429) {
        return 'wait';
    }

    // A server error on a save leaves it unknown whether it was saved.
    if (method !== 'get' && status >= 500) {
        return 'unknown';
    }

    return 'nothing';
}

/**
 * A visit Teme did not answer with a page, applied when that visit finishes.
 * A proxy's 502, 503 or plain 404 is a platform in the middle, and the visit
 * is carried on. Any other reply from Teme, or a dropped connection on a
 * save, is reported.
 */
function failed(visit: PendingVisit, reply: Reply): void {
    const proxy = reply.status === DROPPED || isProxyReply(reply);

    if (!proxy) {
        stopRetry();
        setState(statusState(visit.method, reply.status));

        return;
    }

    // A save that a proxy answered with a 502, or that dropped, may have reached Teme: check the page, do not repeat the save.
    const mayHaveReached =
        visit.method !== 'get' &&
        (reply.status === DROPPED || reply.status === 502);

    schedule(mayHaveReached ? verifyPlan(visit) : replayPlan(visit));
}

/**
 * Installs the listeners once; app.tsx calls it before Inertia starts. Only
 * the person's own visit is tracked, and what it reports is kept against its
 * id. Background requests (polls, reloads, deferred props, prefetches) never
 * touch that record, and a failed request is attributed to the save only when
 * its URL is the save's.
 */
export function installConnectionRecovery(): void {
    // http.onError runs for a failed request before Inertia raises httpException for it.
    http.onError((error) => {
        if (
            error.name === 'HttpResponseError' &&
            'response' in error &&
            error.url !== undefined
        ) {
            failedUrls.set(error.response.headers, error.url);
        }
    });

    router.on('before', (event) => {
        if (sendingRetry) {
            retryId = event.detail.visit.id;
        }
    });

    router.on('start', (event) => {
        const visit = event.detail.visit;

        if (isBackground(visit)) {
            return;
        }

        current = visit;
        outcome = { visitId: visit.id };

        if (visit.id === retryId) {
            return;
        }

        stopRetry();
        setState(null);
    });

    router.on('httpException', (event) => {
        const { response } = event.detail;
        const url = failedUrls.get(response.headers);

        // A reply with Inertia's header is a Teme page: Inertia draws it as usual.
        if (response.headers['x-inertia'] !== undefined) {
            return;
        }

        event.preventDefault();

        // Only a reply to the save's own URL is the save's. Inertia's raw overlay is cancelled for any other reply.
        if (
            current === null ||
            (url !== undefined && !isSaveUrl(url, current))
        ) {
            return;
        }

        const html = String(response.headers['content-type'] ?? '').includes(
            'text/html',
        );

        outcome = {
            ...outcome,
            reply: { status: response.status, html },
        };
    });

    router.on('networkError', (event) => {
        event.preventDefault();

        const { error } = event.detail;
        const url =
            error.name === 'HttpNetworkError' &&
            'url' in error &&
            typeof error.url === 'string'
                ? error.url
                : undefined;

        // A failed prefetch or poll, or any request for another URL, is not the save's failure.
        if (current === null || url === undefined || !isSaveUrl(url, current)) {
            return;
        }

        outcome = {
            ...outcome,
            reply: { status: DROPPED, html: false },
        };
    });

    router.on('success', (event) => {
        if (event.detail.visitId === outcome.visitId) {
            outcome = { ...outcome, success: true };
        }
    });

    // Teme answered with validation errors, so the request is no longer waiting.
    router.on('error', (event) => {
        if (event.detail.visitId === outcome.visitId) {
            outcome = { ...outcome, invalid: true };
        }
    });

    router.on('navigate', (event) => {
        if (event.detail.visitId === outcome.visitId) {
            outcome = { ...outcome, navigated: true };
        }
    });

    router.on('finish', (event) => {
        const visit = event.detail.visit;

        if (current === null || visit.id !== current.id) {
            return;
        }

        const reported = outcome;

        outcome = { visitId: null };
        current = null;

        // A save that landed is never reported as failed, whatever another request answered.
        if (reported.success === true) {
            stopRetry();
            setState(null);

            return;
        }

        if (reported.reply !== undefined) {
            failed(visit, reported.reply);

            return;
        }

        // A validation error or a page change: the request is no longer waiting, so the bar goes.
        if (
            (reported.invalid === true || reported.navigated === true) &&
            state === 'updating'
        ) {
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
