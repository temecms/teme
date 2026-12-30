import { router } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import CheckNowController from '@/actions/App/Http/Admin/Tools/Updates/CheckNowController';
import { showToast } from '@/components/flash-toast';
import { __ } from '@/lib/i18n';
import type { UpdatesPage } from '@/types';

/** Between two looks at whether the scheduler has looked, and how long it is waited for. */
const EVERY = 3_000;
const PATIENCE = 150_000;

/**
 * Check now (issue 1920): asks for a look at Teme's releases, waits for the
 * scheduler to make it, within the minute, and says what it found.
 */
export function useCheckNow({
    check,
    newest,
    waiting,
}: {
    check: UpdatesPage['check'];
    newest: string | null;
    /** Whether a newer release than this site's waits. */
    waiting: boolean;
}): { checkNow: () => void; checking: boolean } {
    const since = useRef<number | null>(null);
    const { asked, error } = check;

    useEffect(() => {
        if (asked) {
            since.current ??= Date.now();
            const timer = window.setInterval(() => {
                if (Date.now() - (since.current ?? 0) > PATIENCE) {
                    window.clearInterval(timer);
                    since.current = null;
                    showToast({
                        type: 'error',
                        message: __(
                            'Teme hasn’t looked yet. The scheduler on your server may have stopped.',
                        ),
                    });

                    return;
                }

                router.reload({
                    only: ['check', 'newer', 'newest', 'current', 'canUpdate'],
                });
            }, EVERY);

            return () => window.clearInterval(timer);
        }

        // Answered while this page waited for it.
        if (since.current !== null) {
            since.current = null;
            showToast(
                error !== null
                    ? { type: 'error', message: error }
                    : {
                          type: 'success',
                          message:
                              waiting && newest !== null
                                  ? __(
                                        'Checked just now. Teme :version is the newest.',
                                        { version: newest },
                                    )
                                  : __(
                                        'Checked just now. You have the newest version.',
                                    ),
                      },
            );
        }
    }, [asked, error, newest, waiting]);

    return {
        checkNow: () =>
            router.post(
                CheckNowController.url(),
                {},
                { preserveScroll: true, preserveState: true },
            ),
        checking: asked,
    };
}
