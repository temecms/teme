import { usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import CancelUpdateController from '@/actions/App/Http/Admin/Tools/Updates/CancelUpdateController';
import { Form } from '@/components/form';
import { Button } from '@/components/ui/button';
import { ScrollArea } from '@/components/ui/scroll-area';
import { __, __n } from '@/lib/i18n';
import type { TemeUpdate } from '@/types';

/** Between two questions, how long one may take, and how long the site may stay away before the screen says so. */
const EVERY = 3_000;
const PATIENCE = 5_000;
const TOO_LONG = 10 * 60_000;

/**
 * What one question brings back: the update still under way, with what it
 * waits for and whether the updater has yet to begin it; over, by its own word
 * or because the page now belongs to another release; or null, when the site
 * didn't answer.
 */
async function look(
    id: string,
    version: string | null,
): Promise<{ over: boolean; waits: string | null; asked: boolean } | null> {
    try {
        // Asked by itself, not with the page's own poll: a question left hanging must end (issue 1337).
        const answer = await fetch(window.location.pathname, {
            headers: {
                Accept: 'text/html, application/xhtml+xml',
                'X-Requested-With': 'XMLHttpRequest',
                'X-Inertia': 'true',
                'X-Inertia-Version': version ?? '',
                'X-Inertia-Partial-Component': 'tools/updates',
                'X-Inertia-Partial-Data': 'update',
            },
            cache: 'no-store',
            credentials: 'same-origin',
            signal: AbortSignal.timeout(PATIENCE),
        });

        // Another release's page, as its files changed: open it afresh.
        if (answer.status === 409 && answer.headers.has('x-inertia-location')) {
            return { over: true, waits: null, asked: false };
        }

        // Anything without Teme's own mark is the server in front, not the site.
        if (!answer.ok || !answer.headers.has('x-inertia')) {
            return null;
        }

        const { component, props } = (await answer.json()) as {
            component: string;
            props: { update?: TemeUpdate | null };
        };
        const update = props.update ?? null;

        if (
            component !== 'tools/updates' ||
            update === null ||
            update.id !== id
        ) {
            return { over: true, waits: null, asked: false };
        }

        return {
            over: !['requested', 'running'].includes(update.status),
            waits: waitsFor(update),
            asked: update.canCancel,
        };
    } catch {
        return null;
    }
}

/** What the update waits for before it starts, such as a running backup. */
function waitsFor(update: TemeUpdate): string | null {
    const deploy = update.steps.find((step) => step.step === 'deploy');

    return deploy?.state === 'pending' ? deploy.detail : null;
}

/** How long it may take, by the last one on this site alone (issue 2006). */
function howLong(lastTook: number | null, longer: boolean): string {
    if (lastTook === null) {
        return __(
            'This takes several minutes, and your site is away for part of it.',
        );
    }

    return longer
        ? __('It is taking longer than last time, and may still be working.')
        : __n(
              'The last update took :count minute. Your site is away for part of it.|The last update took :count minutes. Your site is away for part of it.',
              lastTook,
          );
}

/**
 * The one screen while an update is under way (issue 1338): no steps and no
 * bar, since the site that would report them is the part being restarted. It
 * asks by itself and opens the result; after ten minutes with no answer it
 * says so.
 */
export function UpdateWaiting({
    update,
    lastTook,
}: {
    update: TemeUpdate;
    /** How many minutes the last one took here, or null before the first. */
    lastTook: number | null;
}) {
    const version = usePage().version;
    const [waits, setWaits] = useState(waitsFor(update));
    // Until the updater begins, the request can still be cancelled (issue 1846).
    const [asked, setAsked] = useState(update.canCancel);
    const [lost, setLost] = useState(false);
    // Counted from when this screen opened, so it is never said too early.
    const [opened] = useState(() => Date.now());
    const [longer, setLonger] = useState(false);
    const [round, setRound] = useState(0);
    const heading = useRef<HTMLHeadingElement>(null);

    useEffect(() => {
        const app = document.getElementById('app');
        const page = document.documentElement;
        const { overflow, scrollbarGutter } = page.style;
        app?.setAttribute('inert', '');
        // The page behind is longer than the window, and would show a scroll bar for something nobody sees (issue 1424).
        page.style.overflow = 'hidden';
        page.style.scrollbarGutter = 'auto';

        return () => {
            app?.removeAttribute('inert');
            page.style.overflow = overflow;
            page.style.scrollbarGutter = scrollbarGutter;
        };
    }, []);

    useEffect(() => heading.current?.focus(), [lost]);

    useEffect(() => {
        let stopped = false;
        let timer = 0;
        let good = 0;
        let away = Date.now();

        const ask = async () => {
            const answer = await look(update.id, version);

            if (stopped) {
                return;
            }

            setLonger(
                lastTook !== null && Date.now() - opened > lastTook * 60_000,
            );

            if (answer === null) {
                good = 0;

                if (Date.now() - away > TOO_LONG) {
                    setLost(true);

                    return;
                }
            } else {
                away = Date.now();
                good = answer.over ? good + 1 : 0;
                setWaits(answer.waits);
                setAsked(answer.asked);

                // Twice in a row, so the page is never opened on a site that is still coming and going.
                if (good === 2) {
                    window.location.reload();

                    return;
                }
            }

            timer = window.setTimeout(() => void ask(), EVERY);
        };

        timer = window.setTimeout(() => void ask(), EVERY);

        return () => {
            stopped = true;
            window.clearTimeout(timer);
        };
    }, [update.id, version, round, lastTook, opened]);

    const back = update.kind === 'rollback';

    return createPortal(
        <main
            data-test="update-waiting"
            data-lost={lost}
            className="bg-page text-ink text-body fixed inset-0 z-(--z-overlay)"
        >
            <ScrollArea className="grid size-full place-items-center p-6">
                <div className="grid max-w-(--dialog-sm) justify-items-center gap-4 text-center">
                    {!lost && (
                        <span
                            aria-hidden="true"
                            className="relative grid size-20 place-items-center"
                        >
                            <span className="border-accent absolute inset-0 rounded-full border-2 border-t-transparent border-l-transparent motion-safe:animate-spin" />
                            <span className="bg-accent text-on-accent text-title grid size-12 place-items-center rounded-lg font-semibold">
                                T
                            </span>
                        </span>
                    )}
                    <h1
                        ref={heading}
                        tabIndex={-1}
                        className="text-title font-semibold"
                    >
                        {lost
                            ? __('This is taking longer than usual')
                            : asked
                              ? back
                                  ? __(
                                        'Going back to Teme :version starts within a minute',
                                        { version: update.to },
                                    )
                                  : __('Teme :version starts within a minute', {
                                        version: update.to,
                                    })
                              : back
                                ? __('Going back to Teme :version', {
                                      version: update.to,
                                  })
                                : __('Updating to Teme :version', {
                                      version: update.to,
                                  })}
                    </h1>
                    <p role="status" className="text-ink-2">
                        {lost
                            ? __(
                                  'Your site hasn’t answered for ten minutes. If the update failed, Teme goes back to :version by itself, so try once more before you check the server.',
                                  { version: update.from },
                              )
                            : (waits ??
                              `${howLong(lastTook, longer)} ${__('This page opens the result by itself. You can also close it: the update carries on.')}`)}
                    </p>
                    {lost && (
                        <Button
                            type="button"
                            data-test="update-try-again"
                            onClick={() => {
                                setLost(false);
                                setRound(round + 1);
                            }}
                        >
                            {__('Try the site again')}
                        </Button>
                    )}
                    {!lost && asked && (
                        <Form
                            {...CancelUpdateController.form({
                                update: update.id,
                            })}
                        >
                            {({ processing }) => (
                                <Button
                                    type="submit"
                                    variant="ghost"
                                    data-test="update-cancel"
                                    disabled={processing}
                                >
                                    {__('Cancel')}
                                </Button>
                            )}
                        </Form>
                    )}
                </div>
            </ScrollArea>
        </main>,
        document.body,
    );
}
