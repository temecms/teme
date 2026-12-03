// What the admin shows when Teme does not answer a visit with a page: a proxy
// or a platform that is swapping the web container, a dropped connection, or
// a server error. Inertia would draw the raw reply in a white overlay that
// stays until a reload. Here the overlay is cancelled, a calm notice is drawn
// in the admin's own frame, and an interrupted visit is retried quietly.

import { router } from '@inertiajs/react';
import { useSyncExternalStore } from 'react';

/** What the notice says: Teme is updating (a proxy or a dropped line), or Teme itself failed. */
export type ConnectionState = { kind: 'updating' } | { kind: 'error' } | null;

/** The last visit the admin made, so it can be carried on once Teme answers. */
type InterruptedVisit = { url: string; method: string; data: unknown };

/** Every few seconds: quiet enough for a server that is still starting, quick enough to feel like a pause. */
const RETRY_MS = 3_000;

const listeners = new Set<() => void>();
let state: ConnectionState = null;
let visit: InterruptedVisit | null = null;
let timer: ReturnType<typeof setTimeout> | undefined;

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

/** Carries the interrupted visit on, with the form's values kept because the page is not replaced. */
function retryVisit(): void {
    clearTimeout(timer);
    timer = undefined;

    if (visit === null) {
        return;
    }

    router.visit(visit.url, {
        method: visit.method as 'get',
        data: visit.data as Record<string, never>,
        preserveState: true,
        preserveScroll: true,
    });
}

/** Schedules one quiet retry, unless one is already waiting. */
function scheduleRetry(): void {
    timer ??= setTimeout(retryVisit, RETRY_MS);
}

/** The person let the error notice go. */
export function dismissConnectionError(): void {
    setState(null);
}

/**
 * Installs the listeners once; app.tsx calls it before Inertia starts. A reply
 * that is not an Inertia page with a 404, 502 or 503 from the proxy, or a
 * dropped GET, shows the updating notice and retries. Any other reply that is
 * not Teme's page, and a dropped save, shows the error notice and does not
 * repeat the save on its own, since it may have reached the server.
 */
export function installConnectionRecovery(): void {
    router.on('before', (event) => {
        const pending = event.detail.visit;

        visit = {
            url: String(pending.url),
            method: String(pending.method),
            data: pending.data,
        };
    });

    router.on('httpException', (event) => {
        const { response } = event.detail;

        // A reply with Inertia's header is a Teme page: Inertia draws it as usual.
        if (response.headers['x-inertia'] !== undefined) {
            return;
        }

        event.preventDefault();

        if ([404, 502, 503].includes(response.status)) {
            setState({ kind: 'updating' });
            scheduleRetry();

            return;
        }

        setState({ kind: 'error' });
    });

    router.on('networkError', (event) => {
        event.preventDefault();

        if (visit?.method.toLowerCase() === 'get') {
            setState({ kind: 'updating' });
            scheduleRetry();

            return;
        }

        setState({ kind: 'error' });
    });

    router.on('success', () => {
        clearTimeout(timer);
        timer = undefined;
        setState(null);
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
