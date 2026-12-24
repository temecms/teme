import { Component, useCallback, useEffect, useMemo, useState } from 'react';
import type { ComponentType, ReactNode } from 'react';
import PluginPageController from '@/actions/App/Http/Admin/PluginPageController';
import PluginPageActionController from '@/actions/App/Http/Admin/PluginPageActionController';
import { ErrorState } from '@/components/ui/error-state';
import { Skeleton } from '@/components/ui/skeleton';
import { PluginPageContext } from '@/kit/plugin-page-context';
import { runPageAction } from '@/kit/use-plugin-page';
import type { PluginPage } from '@/kit/use-plugin-page';
import { __ } from '@/lib/i18n';
import type { PluginSpotEntry } from './spot-props';

/** What a plugin draws can fail; the screen around it must not (docs/architecture/plugins.md). */
export class PartBoundary extends Component<
    { failed: ReactNode; children: ReactNode },
    { failed: boolean }
> {
    state = { failed: false };

    static getDerivedStateFromError(): { failed: boolean } {
        return { failed: true };
    }

    render(): ReactNode {
        return this.state.failed ? this.props.failed : this.props.children;
    }
}

/** The part's stylesheet, linked while it shows; in a cascade layer below the admin's own. */
function useStyle(href: string | null): void {
    useEffect(() => {
        if (href === null) {
            return;
        }

        const link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = href;
        document.head.appendChild(link);

        return () => link.remove();
    }, [href]);
}

/**
 * One part a plugin draws in a spot of an admin screen (issue 1362), as its
 * own page is drawn: its script is imported when the spot first shows, its
 * default export is given the spot's props, and usePluginPage() answers its
 * data and actions. A script, its data or its drawing that fails leaves one
 * line naming the plugin and Try again; the screen around it is unaffected.
 */
export function PluginSpot<Props extends object>({
    spot,
    itemId,
    mediaId,
    given,
    failure,
    instead,
    frame = (drawn) => drawn,
}: {
    spot: PluginSpotEntry;
    /** The item open in the editor, which the plugin's data and actions are told. */
    itemId?: string;
    /** The file whose details are open, told the same way. */
    mediaId?: string;
    given: Props;
    /** The line for a part that failed. */
    failure: string;
    /** Drawn in the failed part's place instead of that line, given a way to try again. */
    instead?: (retry: () => void) => ReactNode;
    /** What stands around the part while it loads and once it is drawn, and never around one that failed. */
    frame?: (drawn: ReactNode) => ReactNode;
}) {
    const [Drawn, setDrawn] = useState<ComponentType<Props> | null>(null);
    const [data, setData] = useState<Record<string, unknown> | null>(null);
    const [failed, setFailed] = useState(false);
    const [attempt, setAttempt] = useState(0);
    const { code, id, script } = spot;

    useStyle(spot.style);

    useEffect(() => {
        let current = true;
        // A browser keeps a failed import, so another try asks for another address.
        const address =
            attempt === 0 ? script : `${script}&attempt=${String(attempt)}`;

        import(/* @vite-ignore */ address)
            .then((loaded: { default?: unknown }) => {
                if (!current) {
                    return;
                }

                if (typeof loaded.default === 'function') {
                    setDrawn(() => loaded.default as ComponentType<Props>);
                } else {
                    setFailed(true);
                }
            })
            .catch(() => {
                if (current) {
                    setFailed(true);
                }
            });

        return () => {
            current = false;
        };
    }, [script, attempt]);

    const query = useMemo(
        () => ({
            query: {
                ...(itemId === undefined ? {} : { item: itemId }),
                ...(mediaId === undefined ? {} : { media: mediaId }),
            },
        }),
        [itemId, mediaId],
    );

    const load = useCallback(async () => {
        try {
            const response = await fetch(
                PluginPageController.data.url({ code, page: id }, query),
                {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' },
                },
            );
            const answer = (await response.json()) as {
                data: Record<string, unknown>;
                failed: boolean;
            };

            if (!response.ok || answer.failed) {
                setFailed(true);
            } else {
                setData(answer.data);
            }
        } catch {
            setFailed(true);
        }
    }, [code, id, query]);

    useEffect(() => {
        void load();
    }, [load, attempt]);

    const page = useMemo<PluginPage<unknown>>(
        () => ({
            props: data ?? {},
            act: (action, input = {}) =>
                runPageAction(
                    PluginPageActionController.run.url(
                        { code, page: id, action },
                        query,
                    ),
                    input,
                ),
            reload: () => void load(),
        }),
        [data, code, id, query, load],
    );

    const retry = () => {
        setFailed(false);
        setDrawn(null);
        setData(null);
        setAttempt((tries) => tries + 1);
    };

    const line =
        instead === undefined ? (
            <ErrorState
                data-test="plugin-spot-failed"
                className="px-0 pt-0 pb-0"
                message={failure}
                onRetry={retry}
            />
        ) : (
            instead(retry)
        );

    if (failed) {
        return line;
    }

    if (Drawn === null || data === null) {
        return frame(
            <div className="grid gap-2" aria-busy="true">
                <span className="sr-only">
                    {__('Loading :label…', { label: spot.label })}
                </span>
                <Skeleton className="h-4 w-2/3" />
                <Skeleton className="h-4 w-1/2" />
            </div>,
        );
    }

    return (
        <PartBoundary key={attempt} failed={line}>
            {frame(
                <PluginPageContext.Provider value={page}>
                    <Drawn {...given} />
                </PluginPageContext.Provider>,
            )}
        </PartBoundary>
    );
}
